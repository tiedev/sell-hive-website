<?php /** @noinspection PhpUnused */

use Propel\Runtime\Exception\PropelException;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Propel\Runtime\ActiveQuery\Criteria as c;
use Noodlehaus\Config;
use Slim\Routing\RouteContext;

class SellerLimitController
{
    private Logger $logger;
    private Config $config;
    private AuthService $auth;
    private MailService $mail;
    private SettingService $settings;

    public function __construct(Logger $logger, Config $config, AuthService $auth, MailService $mail, SettingService $settings)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->config = $config;
        $this->auth = $auth;
        $this->mail = $mail;
    }

    /**
     * @OA\Get(
     *     path="/backend/seller/limit",
     *     tags={"seller"},
     *     summary="limit of the logged in seller",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="current", type="integer", description="granted number of items"),
     *             @OA\Property(property="requested", type="integer", nullable=true, description="requested number of items")
     *         )
     *     ),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function get(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerLimitController:get(...) ===');

        if ($this->auth->isNoUser()) {
            return $response->withStatus(403);
        }

        $out = array();

        $seller = SellerQuery::create()->requireOneById($_SESSION['user']);
        $out['current'] = $seller->getLimit();
        $out['requested'] = $seller->getLimitRequest();

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @throws PropelException
     *
     * @OA\Post(
     *     path="/backend/seller/limitRequest",
     *     tags={"seller"},
     *     summary="request another limit for the logged in seller: a higher limit is sent to the admin by mail",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"limit"},
     *         @OA\Property(property="limit", type="integer", description="from the current number of items up to the setting seller_limit_max_step more")
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="saved", type="boolean"),
     *             @OA\Property(property="mailed", type="boolean", description="request was sent to the admin (only if higher than the current limit)")
     *         )
     *     ),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function openRequest(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerLimitController:openRequest(...) ===');

        if ($this->auth->isNoUser()) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();

        $this->logger->debug('input', $in);

        $out = array();
        $out['valid'] = true;
        $out['saved'] = false;
        $out['mailed'] = false;

        $maxStep = $this->settings->sellerLimitMaxStep();
        $seller = SellerQuery::create()->requireOneById($_SESSION['user']);
        $itemCount = $seller->countItems();

        if (!v::intVal()->positive()->between($itemCount, $itemCount + $maxStep)->validate($in['limit'])) {
            $out['valid'] = false;
        }

        if ($out['valid']) {
            $this->logger->debug('open limit request');

            $limitBefore = $seller->getLimit();

            $seller->setLimitRequest($in['limit']);
            $seller->save();

            $out['saved'] = true;
            $this->logger->debug('seller saved');

            if ($in['limit'] > $limitBefore) {
                $out['mailed'] = $this->mail->sendLimitRequestToAdmin($seller);
            } else {
                $this->logger->debug('requested limit is not higher');
            }

        } else {
            $this->logger->debug('data invalid');
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @throws PropelException
     *
     * @OA\Delete(
     *     path="/backend/seller/limit/{secret}",
     *     tags={"jobs"},
     *     security={},
     *     summary="reset expired limits (scheduled job)",
     *     description="For every seller whose limit_till is over, the limit is set to the number of their items and limit_till is removed.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="seller.limit.secret of the configuration", @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="limits reset"),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function resetLimits(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerLimitController:resetLimits(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $today = new DateTime('today');
        $sellers = SellerQuery::create()->filterByLimitTill(null, c::NOT_EQUAL)->find();
        foreach ($sellers as $seller) {
            $sellerName = $seller->getDisplayName();
            $sellerId = $seller->getId();
            $limitTill = $seller->getLimitTill();

            if ($limitTill < $today) {
                $limit = $seller->getLimit();
                $itemCount = ItemQuery::create()->filterBySeller($seller)->count();
                $seller->setLimit($itemCount);
                $seller->setLimitTill(null);
                $seller->save();

                $this->logger->info("Limit für $sellerName ($sellerId) von $limit auf $itemCount zurückgesetzt.");
            } else {
                $this->logger->debug("Limit für $sellerName ($sellerId) bis " . date_format($limitTill, 'Y-m-d') . " beibehalten.");
            }
        }

        return $response->withStatus(200);
    }

    private function secretIsInvalid(Request $request): bool
    {
        $validSecret = $this->config->get('seller.limit.secret');
        $submittedSecret = RouteContext::fromRequest($request)->getRoute()->getArgument('secret', 'null');
        $valid = v::equals($validSecret)->validate($submittedSecret);

        if (!$valid) {
            $this->logger->warning('invalid secret "' . $submittedSecret . '"');
        }

        return !$valid;
    }
}
