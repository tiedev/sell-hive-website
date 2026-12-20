<?php /** @noinspection PhpUnused */

use Propel\Runtime\ActiveQuery\Criteria;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Slim\Routing\RouteContext;

/**
 * Admin page "Kassen": cashpoints with their own secret, the SumUp Solo terminals (pairing) and their assignment to
 * the cashpoints, the last card payments.
 */
class CashpointAdminController
{
    private const READER_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    private Logger $logger;
    private AuthService $auth;
    private SumUpClient $sumUp;

    public function __construct(Logger $logger, AuthService $auth, SumUpClient $sumUp)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->sumUp = $sumUp;
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoints",
     *     tags={"cashpoints"},
     *     summary="all cashpoints with their secret and SumUp Solo (admin only)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="sumup_configured", type="boolean", description="the SumUp settings are filled (page Einstellungen)"),
     *             @OA\Property(property="cashpoints", type="array", @OA\Items(ref="#/components/schemas/Cashpoint"))
     *         )
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function list(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:list(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $cashpoints = CashpointQuery::create()->orderByName()->orderById()->find();
        return $this->json($response, [
            'sumup_configured' => $this->sumUp->isConfigured(),
            'cashpoints' => array_map(fn(Cashpoint $c) => $c->toFlatArray(), iterator_to_array($cashpoints)),
        ]);
    }

    /**
     * @OA\Post(
     *     path="/backend/cashpoints",
     *     tags={"cashpoints"},
     *     summary="create a cashpoint with a generated secret (admin only)",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name"},
     *         @OA\Property(property="name", type="string", minLength=1, maxLength=64, example="Kasse 1")
     *     )),
     *     @OA\Response(response="200", description="{valid: true, cashpoint} or {valid: false, name: invalid}"),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function create(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:create(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $cashpoint = new Cashpoint();
        $cashpoint->setSecret(SettingService::generateSecret());
        return $this->save($cashpoint, $request->getParsedBody(), $response);
    }

    /**
     * @OA\Post(
     *     path="/backend/cashpoints/{id}",
     *     tags={"cashpoints"},
     *     summary="change a cashpoint: name, SumUp Solo, new secret (admin only)",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="name", type="string", minLength=1, maxLength=64),
     *         @OA\Property(property="sumup_reader_id", type="string", nullable=true, description="id of a paired SumUp Solo (GET /backend/sumup/readers), null: none; a Solo belongs to one cashpoint at most"),
     *         @OA\Property(property="new_secret", type="boolean", description="true: generate a new secret, the former one is invalid at once")
     *     )),
     *     @OA\Response(response="200", description="{valid: true, cashpoint} or {valid: false, <field>: invalid | in_use}"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no cashpoint with this id")
     * )
     */
    public function edit(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:edit(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $cashpoint = CashpointQuery::create()->findPk($this->idOf($request));
        if ($cashpoint === null) {
            return $response->withStatus(404);
        }
        return $this->save($cashpoint, $request->getParsedBody(), $response);
    }

    /**
     * @OA\Delete(
     *     path="/backend/cashpoints/{id}",
     *     tags={"cashpoints"},
     *     summary="delete a cashpoint, its secret is invalid at once (admin only); sales log and payments keep their entries without cashpoint",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="deleted"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no cashpoint with this id")
     * )
     */
    public function delete(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:delete(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $cashpoint = CashpointQuery::create()->findPk($this->idOf($request));
        if ($cashpoint === null) {
            return $response->withStatus(404);
        }
        $cashpoint->delete();
        $this->logger->info('cashpoint ' . $cashpoint->getId() . ' deleted');

        return $response->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoints/payments",
     *     tags={"cashpoints"},
     *     summary="the last 50 card payments, newest first (admin only)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(allOf={
     *             @OA\Schema(ref="#/components/schemas/Payment"),
     *             @OA\Schema(@OA\Property(property="cashpoint_name", type="string", nullable=true))
     *         }))
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function payments(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:payments(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $out = array();
        $payments = PaymentQuery::create()->orderById(Criteria::DESC)->limit(50)->find();
        foreach ($payments as $payment) {
            $flat = $payment->toFlatArray();
            $flat['cashpoint_name'] = $payment->getCashpoint()?->getName();
            $out[] = $flat;
        }
        return $this->json($response, $out);
    }

    /**
     * @OA\Get(
     *     path="/backend/sumup/readers",
     *     tags={"cashpoints"},
     *     summary="the SumUp Solo terminals of the SumUp account with their last known status (admin only)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="string", description="reader id of the SumUp Cloud API"),
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="status", type="string", description="pairing: unknown, processing, paired, expired"),
     *             @OA\Property(property="model", type="string", nullable=true, example="solo"),
     *             @OA\Property(property="identifier", type="string", nullable=true, description="serial number of the device"),
     *             @OA\Property(property="online", type="boolean", nullable=true, description="null: unknown"),
     *             @OA\Property(property="state", type="string", nullable=true, example="IDLE"),
     *             @OA\Property(property="battery_level", type="number", nullable=true)
     *         ))
     *     ),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="409", description="SumUp is not set up (sumup = not_configured)"),
     *     @OA\Response(response="502", description="SumUp error (sumup = code, detail)")
     * )
     */
    public function readers(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:readers(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        try {
            $out = array();
            foreach ($this->sumUp->listReaders() as $reader) {
                $status = null;
                if (($reader['status'] ?? null) === 'paired') {
                    try {
                        $status = $this->sumUp->readerStatus((string)$reader['id']);
                    } catch (SumUpException $e) {
                        // e.g. firmware without status: the list is still shown
                        $status = null;
                    }
                }
                $out[] = [
                    'id' => (string)($reader['id'] ?? ''),
                    'name' => (string)($reader['name'] ?? ''),
                    'status' => (string)($reader['status'] ?? 'unknown'),
                    'model' => $reader['device']['model'] ?? null,
                    'identifier' => $reader['device']['identifier'] ?? null,
                    'online' => isset($status['status']) ? $status['status'] === 'ONLINE' : null,
                    'state' => $status['state'] ?? null,
                    'battery_level' => $status['battery_level'] ?? null,
                ];
            }
        } catch (SumUpException $e) {
            return $this->sumUpError($response, $e);
        }
        return $this->json($response, $out);
    }

    /**
     * @OA\Post(
     *     path="/backend/sumup/readers",
     *     tags={"cashpoints"},
     *     summary="pair a SumUp Solo with the code it shows (admin only)",
     *     description="On the logged out Solo: Connections > API > Connect shows the code, valid for 5 minutes. The Solo confirms the pairing, then the status of the reader is paired.",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"pairing_code", "name"},
     *         @OA\Property(property="pairing_code", type="string", pattern="^[A-Za-z0-9]{8,9}$"),
     *         @OA\Property(property="name", type="string", minLength=1, maxLength=64, example="Solo Kasse 1")
     *     )),
     *     @OA\Response(response="200", description="{valid: true, reader: {id, name, status}} or {valid: false, <field>: invalid}"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="409", description="SumUp is not set up (sumup = not_configured)"),
     *     @OA\Response(response="502", description="SumUp error, e.g. unknown or expired code (sumup = code, detail)")
     * )
     */
    public function pairReader(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:pairReader(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        $code = is_array($in) && is_string($in['pairing_code'] ?? null) ? strtoupper(trim($in['pairing_code'])) : '';
        $name = is_array($in) && is_string($in['name'] ?? null) ? trim($in['name']) : '';
        $invalid = array();
        if (!preg_match('/^[A-Z0-9]{8,9}$/', $code)) {
            $invalid['pairing_code'] = 'invalid';
        }
        if (!self::isValidName($name)) {
            $invalid['name'] = 'invalid';
        }
        if ($invalid) {
            return $this->json($response, ['valid' => false] + $invalid);
        }

        try {
            $reader = $this->sumUp->createReader($code, $name);
        } catch (SumUpException $e) {
            return $this->sumUpError($response, $e);
        }
        $this->logger->info('SumUp reader ' . ($reader['id'] ?? '?') . ' paired');

        return $this->json($response, ['valid' => true, 'reader' => [
            'id' => (string)($reader['id'] ?? ''),
            'name' => (string)($reader['name'] ?? $name),
            'status' => (string)($reader['status'] ?? 'unknown'),
        ]]);
    }

    /**
     * @OA\Delete(
     *     path="/backend/sumup/readers/{id}",
     *     tags={"cashpoints"},
     *     summary="unpair a SumUp Solo (admin only); it is removed from its cashpoint, on the Solo: Connections > API > Disconnect",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="unpaired"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="409", description="SumUp is not set up (sumup = not_configured)"),
     *     @OA\Response(response="502", description="SumUp error (sumup = code, detail)")
     * )
     */
    public function unpairReader(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointAdminController:unpairReader(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $readerId = (string)RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!preg_match(self::READER_ID_PATTERN, $readerId)) {
            return $response->withStatus(404);
        }
        try {
            $this->sumUp->deleteReader($readerId);
        } catch (SumUpException $e) {
            if ($e->getStatus() !== 404) {
                return $this->sumUpError($response, $e);
            }
        }
        foreach (CashpointQuery::create()->filterBySumupReaderId($readerId)->find() as $cashpoint) {
            $cashpoint->setSumupReaderId(null);
            $cashpoint->save();
        }
        $this->logger->info("SumUp reader $readerId unpaired");

        return $response->withStatus(200);
    }

    public static function isValidName(mixed $name): bool
    {
        return is_string($name) && !preg_match('/[\x00-\x1F\x7F]/', $name) && mb_strlen($name) >= 1 && mb_strlen($name) <= 64;
    }

    private function save(Cashpoint $cashpoint, mixed $in, Response $response): Response
    {
        if (!is_array($in)) {
            return $response->withStatus(400);
        }
        $invalid = array();
        if ($cashpoint->isNew() || array_key_exists('name', $in)) {
            $name = is_string($in['name'] ?? null) ? trim($in['name']) : null;
            if (self::isValidName($name)) {
                $cashpoint->setName($name);
            } else {
                $invalid['name'] = 'invalid';
            }
        }
        if (array_key_exists('sumup_reader_id', $in)) {
            $readerId = $in['sumup_reader_id'] === '' ? null : $in['sumup_reader_id'];
            if ($readerId !== null && (!is_string($readerId) || !preg_match(self::READER_ID_PATTERN, $readerId))) {
                $invalid['sumup_reader_id'] = 'invalid';
            } elseif ($readerId !== null && CashpointQuery::create()->filterBySumupReaderId($readerId)
                    ->filterById($cashpoint->getId(), Criteria::NOT_EQUAL)->exists()) {
                $invalid['sumup_reader_id'] = 'in_use';
            } else {
                $cashpoint->setSumupReaderId($readerId);
            }
        }
        if ($invalid) {
            return $this->json($response, ['valid' => false] + $invalid);
        }
        if (($in['new_secret'] ?? false) === true) {
            $cashpoint->setSecret(SettingService::generateSecret());
            $this->logger->info('cashpoint ' . $cashpoint->getId() . ': new secret');
        }
        $cashpoint->save();
        $this->logger->info('cashpoint ' . $cashpoint->getId() . ' saved (' . $cashpoint->getName()
            . ', SumUp reader ' . ($cashpoint->getSumupReaderId() ?? 'none') . ')');

        return $this->json($response, ['valid' => true, 'cashpoint' => $cashpoint->toFlatArray()]);
    }

    private function sumUpError(Response $response, SumUpException $e): Response
    {
        return $this->json($response, ['sumup' => strtolower($e->getErrorCode()), 'detail' => $e->getMessage()],
            $e->getErrorCode() === 'not_configured' ? 409 : 502);
    }

    private function idOf(Request $request): int
    {
        return (int)RouteContext::fromRequest($request)->getRoute()->getArgument('id');
    }

    private function json(Response $response, array $out, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
