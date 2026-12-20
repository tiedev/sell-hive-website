<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

/**
 * SEPA credit transfer of the payouts to the sellers (admin, page "Verkaufslog"): preview and pain.001 XML export.
 */
class SepaController
{
    private Logger $logger;
    private AuthService $auth;
    private SepaService $sepa;

    public function __construct(Logger $logger, AuthService $auth, SepaService $sepa)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->sepa = $sepa;
    }

    /**
     * @OA\Get(
     *     path="/backend/sales/sepa",
     *     tags={"sales"},
     *     summary="preview of the SEPA credit transfer of the payouts (admin)",
     *     description="Every seller with items gets the profit of the settlement (revenue + donations - fees), if it is positive and the seller has entered name and IBAN. IBANs are shortened.",
     *     security={{"session": {}}},
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="debtor", type="object", description="account of the organizer (page Einstellungen)",
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="iban", type="string", nullable=true, description="shortened"),
     *                 @OA\Property(property="bic", type="string", nullable=true),
     *                 @OA\Property(property="remittance", type="string"),
     *                 @OA\Property(property="complete", type="boolean", description="name and IBAN are set, needed for the export")
     *             ),
     *             @OA\Property(property="transfers", type="array", @OA\Items(ref="#/components/schemas/SepaPayout")),
     *             @OA\Property(property="skipped", type="array", description="sellers without transfer", @OA\Items(
     *                 allOf={@OA\Schema(ref="#/components/schemas/SepaPayout")},
     *                 @OA\Property(property="reason", type="string", enum={"no_balance", "no_name", "no_iban"})
     *             )),
     *             @OA\Property(property="sum", type="integer", description="cent, all transfers")
     *         )
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     * @OA\Schema(
     *     schema="SepaPayout",
     *     @OA\Property(property="seller_id", type="integer"),
     *     @OA\Property(property="name", type="string", description="empty if not entered"),
     *     @OA\Property(property="mail", type="string"),
     *     @OA\Property(property="iban", type="string", nullable=true, description="shortened, e.g. DE...3000"),
     *     @OA\Property(property="amount", type="integer", description="cent, profit of the settlement")
     * )
     */
    public function preview(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SepaController:preview(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $payouts = $this->sepa->payouts();
        $debtor = $this->sepa->debtor();
        $out = [
            'debtor' => SellerProfileValidator::masked($debtor) + ['complete' => SepaService::isDebtorComplete($debtor)],
            'transfers' => array_map([SellerProfileValidator::class, 'masked'], $payouts['transfers']),
            'skipped' => array_map([SellerProfileValidator::class, 'masked'], $payouts['skipped']),
            'sum' => array_sum(array_column($payouts['transfers'], 'amount')),
        ];
        $this->logger->debug('transfers: ' . count($out['transfers']) . ', skipped: ' . count($out['skipped'])
            . ', sum: ' . $out['sum']);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/sales/sepa/xml",
     *     tags={"sales"},
     *     summary="SEPA credit transfer of the payouts as XML file (pain.001.001.09, batch booking) for the online banking (admin)",
     *     security={{"session": {}}},
     *     @OA\Parameter(name="execution_date", in="query", required=true, description="requested execution date, today or later (at most one year)",
     *         @OA\Schema(type="string", format="date", example="2027-03-15")),
     *     @OA\Response(response="200", description="the XML file (download)", @OA\MediaType(mediaType="application/xml")),
     *     @OA\Response(response="400", description="invalid execution date"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="409", description="nothing to export: account of the organizer incomplete or no transfers",
     *         @OA\JsonContent(@OA\Property(property="reason", type="string", enum={"debtor_incomplete", "no_transfers"}))
     *     )
     * )
     */
    public function xml(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SepaController:xml(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $date = $request->getQueryParams()['execution_date'] ?? null;
        if (!self::isValidExecutionDate($date, new DateTimeImmutable('today'))) {
            $this->logger->debug('invalid execution date');
            return $response->withStatus(400);
        }

        $debtor = $this->sepa->debtor();
        $transfers = $this->sepa->payouts()['transfers'];
        $reason = !SepaService::isDebtorComplete($debtor) ? 'debtor_incomplete' : ($transfers ? null : 'no_transfers');
        if ($reason !== null) {
            $response->getBody()->write(json_encode(['reason' => $reason]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
        }

        $now = new DateTimeImmutable();
        $xml = SepaService::buildXml($transfers, $debtor, $date, $now, 'SELLHIVE-' . $now->format('YmdHis'));
        // amounts and number only, the IBANs stay out of the log
        $this->logger->info('SEPA export: ' . count($transfers) . ' transfers, '
            . SepaService::amount(array_sum(array_column($transfers, 'amount'))) . ' EUR, execution ' . $date);

        $response->getBody()->write($xml);
        return $response
            ->withHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="sepa-auszahlungen-' . $date . '.xml"')
            ->withStatus(200);
    }

    /** Y-m-d, from today up to one year ahead */
    public static function isValidExecutionDate(mixed $date, DateTimeImmutable $today): bool
    {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date
            && $parsed >= $today && $parsed <= $today->modify('+1 year');
    }
}
