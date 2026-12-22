<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Propel\Runtime\ActiveQuery\Criteria as c;
use Noodlehaus\Config;
use Slim\Routing\RouteContext;

class SellerController
{
    private Logger $logger;
    private Config $config;
    private AuthService $auth;
    private MailService $mail;
    private InputValidationService $v;
    private SettingService $settings;

    public function __construct(Logger $logger, Config $config, AuthService $auth, MailService $mail, InputValidationService $v,
                                SettingService $settings)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->config = $config;
        $this->auth = $auth;
        $this->mail = $mail;
        $this->v = $v;
    }

    /**
     * @OA\Post(
     *     path="/backend/seller",
     *     tags={"seller"},
     *     security={},
     *     summary="register as seller: the password is sent by mail",
     *     description="A limit request above the setting seller_limit_auto_accept is sent to the admin by mail, up to it the limit is granted at once. Name, address and IBAN are entered by the seller afterwards (POST /backend/seller/profile).",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"mail", "limit", "contract"},
     *         @OA\Property(property="mail", type="string", format="email", description="must not be registered yet"),
     *         @OA\Property(property="limit", type="integer", description="requested number of items, 1 to the setting seller_limit_max_step"),
     *         @OA\Property(property="contract", type="boolean", description="contract accepted, must be true")
     *     )),
     *     @OA\Response(response="200", description="valid, saved and mailed; for each invalid field the field name with 'invalid' (mail: 'exists' if already registered)",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="saved", type="boolean"),
     *             @OA\Property(property="mailed", type="boolean", description="welcome mail with the password was sent"),
     *             @OA\Property(property="mail", type="string", enum={"invalid", "exists"}),
     *             @OA\Property(property="limit", type="string", enum={"invalid"}),
     *             @OA\Property(property="contract", type="string", enum={"invalid"})
     *         )
     *     )
     * )
     */
    public function create(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerController:create(...) ===');

        $out = array();
        $out['valid'] = true;
        $out['saved'] = false;
        $out['mailed'] = false;

        $in = $request->getParsedBody();

        $this->logger->debug('input', $in);

        if (!v::email()->length(1, 254)->validate($in['mail'])) {
            $out['mail'] = 'invalid';
            $out['valid'] = false;
        }

        $existingSeller = SellerQuery::create()->findOneByMail($in['mail']);
        if ($existingSeller != null) {
            $out['mail'] = 'exists';
            $out['valid'] = false;
        }

        $maxStep = $this->settings->sellerLimitMaxStep();
        if (!v::intVal()->positive()->between(1, $maxStep)->validate($in['limit'])) {
            $out['limit'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::boolVal()->trueVal()->validate($in['contract'])) {
            $out['contract'] = 'invalid';
            $out['valid'] = false;
        }

        if ($out['valid']) {
            $this->logger->debug('save seller');

            $autoAcceptLimit = $this->settings->sellerLimitAutoAccept();
            $initLimitTill = $this->settings->sellerLimitInitTill();

            $seller = new Seller();
            $seller->setMail($in['mail']);
            $seller->initLimit($in['limit'], $autoAcceptLimit, $initLimitTill);
            $seller->genPassword();
            $seller->genPathSecret();
            $seller->save();

            $out['saved'] = true;
            $this->logger->debug('seller saved');

            $out['mailed'] = $this->mail->sendWelcomeToSeller($seller);

            if ($seller->getLimitRequest() > $autoAcceptLimit) {
                $this->logger->info('send limit request');
                $this->mail->sendLimitRequestToAdmin($seller);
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
     * @OA\Get(
     *     path="/backend/seller/{id}",
     *     tags={"seller"},
     *     summary="one seller (admin only)",
     *     @OA\Parameter(name="id", in="path", required=true, description="seller id", @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="last_name", type="string", nullable=true, description="null until entered by the seller"),
     *             @OA\Property(property="first_name", type="string", nullable=true, description="null until entered by the seller"),
     *             @OA\Property(property="mail", type="string"),
     *             @OA\Property(property="limit", type="integer", description="granted number of items"),
     *             @OA\Property(property="limit_till", ref="#/components/schemas/PhpDateTime", nullable=true, description="the limit is reset to the number of items after this day"),
     *             @OA\Property(property="limit_request", type="integer", description="requested number of items, 0 = none"),
     *             @OA\Property(property="donation_enabled", type="boolean", description="the seller may mark items that accept a donation"),
     *             @OA\Property(property="multi_sale_enabled", type="boolean", description="the seller may mark items that can be sold more than once"),
     *             @OA\Property(property="listing_fee_percent", type="integer", description="listing fees of the seller in percent of the fee rules, 100 = normal"),
     *             @OA\Property(property="street", type="string", nullable=true),
     *             @OA\Property(property="house_number", type="string", nullable=true),
     *             @OA\Property(property="zip", type="string", nullable=true),
     *             @OA\Property(property="city", type="string", nullable=true),
     *             @OA\Property(property="iban", type="string", nullable=true, description="without spaces, upper case"),
     *             @OA\Property(property="account_holder", type="string", nullable=true, description="optional: holder of the account if not the seller"),
     *             @OA\Property(property="profile_complete", type="boolean", description="name, address and IBAN are entered")
     *         )
     *     ),
     *     @OA\Response(response="400", description="invalid seller id"),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function get(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerController:get(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $sellerId = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!v::intVal()->positive()->validate($sellerId)) {
            $this->logger->debug('id ' . $sellerId . ' is not valid');
            return $response->withStatus(400);
        }

        $out = array();

        $seller = SellerQuery::create()->requireOneById($sellerId);
        $out['id'] = $seller->getId();
        $out['last_name'] = $seller->getLastName();
        $out['first_name'] = $seller->getFirstName();
        $out['mail'] = $seller->getMail();
        $out['limit'] = $seller->getLimit();
        $out['limit_till'] = $seller->getLimitTill();
        $out['limit_request'] = $seller->getLimitRequest() ?: 0;
        $out['donation_enabled'] = $seller->getDonationEnabled();
        $out['multi_sale_enabled'] = $seller->getMultiSaleEnabled();
        $out['listing_fee_percent'] = $seller->getListingFeePercent();
        // name, address and IBAN entered by the seller (page "Daten"), e.g. for the payout
        $profile = $seller->toProfileArray();
        foreach (['street', 'house_number', 'zip', 'city', 'iban', 'account_holder'] as $field) {
            $out[$field] = $profile[$field];
        }
        $out['profile_complete'] = $profile['complete'];

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/seller/{id}",
     *     tags={"seller"},
     *     summary="change the limit of a seller (admin only): the seller is informed by mail if the limit changed",
     *     @OA\Parameter(name="id", in="path", required=true, description="seller id", @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"limitRequest", "limit", "limitTill"},
     *         @OA\Property(property="limitRequest", type="integer", minimum=0, description="requested number of items, 0 = none"),
     *         @OA\Property(property="limit", type="integer", minimum=0, description="granted number of items"),
     *         @OA\Property(property="limitTill", type="string", format="date", nullable=true, description="from tomorrow on, null = no end"),
     *         @OA\Property(property="donationEnabled", type="boolean", description="optional: the seller may mark items that accept a donation (the marks stay when disabled, but have no effect then)"),
     *         @OA\Property(property="multiSaleEnabled", type="boolean", description="optional: the seller may mark items that can be sold more than once (the marks stay when disabled, but have no effect then)"),
     *         @OA\Property(property="listingFeePercent", type="integer", minimum=0, maximum=500, description="optional: listing fees of the seller in percent of the fee rules, 100 = normal")
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="limit_changed", type="boolean"),
     *             @OA\Property(property="mailed", type="boolean", description="seller was informed about the changed limit"),
     *             @OA\Property(property="seller", type="object",
     *                 @OA\Property(property="limit_request", type="integer"),
     *                 @OA\Property(property="limit", type="integer"),
     *                 @OA\Property(property="limit_till", ref="#/components/schemas/PhpDateTime", nullable=true),
     *                 @OA\Property(property="donation_enabled", type="boolean"),
     *                 @OA\Property(property="multi_sale_enabled", type="boolean"),
     *                 @OA\Property(property="listing_fee_percent", type="integer")
     *             )
     *         )
     *     ),
     *     @OA\Response(response="400", description="invalid seller id or invalid input"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no seller with this id")
     * )
     */
    public function edit(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerController:edit(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        $messages = $this->v->invalidEditSeller($in);
        if ($messages) {
            // TODO : give messages to client
            return $response->withStatus(400);
        }

        $sellerId = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!v::intVal()->positive()->validate($sellerId)) {
            $this->logger->debug('id ' . $sellerId . ' is not valid');
            return $response->withStatus(400);
        }

        $seller = SellerQuery::create()->findOneById($sellerId);
        if ($seller == null) {
            $this->logger->error('seller (id:' . $sellerId . ') does not exist');
            return $response->withStatus(404);
        }

        $out = array();
        $out['limit_changed'] = $seller->getLimit() != $in['limit'];
        $out['mailed'] = false;

        $seller->setLimitRequest($in['limitRequest']);
        $seller->setLimit($in['limit']);
        $seller->setLimitTill($in['limitTill']);
        // the marks of the items stay when disabled, but have no effect then (see Item::acceptsDonation)
        if (array_key_exists('donationEnabled', $in)) {
            $seller->setDonationEnabled(filter_var($in['donationEnabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('multiSaleEnabled', $in)) {
            $seller->setMultiSaleEnabled(filter_var($in['multiSaleEnabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('listingFeePercent', $in)) {
            $seller->setListingFeePercent((int)$in['listingFeePercent']);
        }
        $seller->save();

        if ($out['limit_changed']) {
            $out['mailed'] = $this->mail->sendLimitInfoToSeller($seller);
        }

        $out['valid'] = true;
        $out['seller']['limit_request'] = $seller->getLimitRequest();
        $out['seller']['limit'] = $seller->getLimit();
        $out['seller']['limit_till'] = $seller->getLimitTill();
        $out['seller']['donation_enabled'] = $seller->getDonationEnabled();
        $out['seller']['multi_sale_enabled'] = $seller->getMultiSaleEnabled();
        $out['seller']['listing_fee_percent'] = $seller->getListingFeePercent();

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/sellers",
     *     tags={"seller"},
     *     summary="all sellers with their limits and the number of items per state, and the sums (admin only)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="details", type="object", description="sellers by id, newest first",
     *                 @OA\AdditionalProperties(
     *                     @OA\Property(property="last_name", type="string", nullable=true),
     *                     @OA\Property(property="first_name", type="string", nullable=true),
     *                     @OA\Property(property="mail", type="string"),
     *                     @OA\Property(property="limit", type="integer"),
     *                     @OA\Property(property="limit_till", ref="#/components/schemas/PhpDateTime", nullable=true),
     *                     @OA\Property(property="limit_request", type="integer", description="0 = none"),
     *                     @OA\Property(property="donation_enabled", type="boolean"),
     *                     @OA\Property(property="multi_sale_enabled", type="boolean"),
     *                     @OA\Property(property="listing_fee_percent", type="integer", description="100 = normal"),
     *                     @OA\Property(property="count_items", ref="#/components/schemas/ItemStateCounts")
     *                 )
     *             ),
     *             @OA\Property(property="sum", type="object",
     *                 @OA\Property(property="limits", type="object",
     *                     @OA\Property(property="actual", type="integer"),
     *                     @OA\Property(property="requested", type="integer")
     *                 ),
     *                 @OA\Property(property="items", ref="#/components/schemas/ItemStateCounts")
     *             )
     *         )
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function list(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerController:list(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $out = array();

        $out['details'] = array();
        $out['sum']['limits']['actual'] = 0;
        $out['sum']['limits']['requested'] = 0;
        $out['sum']['items']['created'] = 0;
        $out['sum']['items']['labeled'] = 0;
        $out['sum']['items']['transfered'] = 0;
        $out['sum']['items']['sold'] = 0;

        $sellers = SellerQuery::create()->orderById(c::DESC)->find();
        foreach ($sellers as $seller) {
            $box = array();
            $box['last_name'] = $seller->getLastName();
            $box['first_name'] = $seller->getFirstName();
            $box['mail'] = $seller->getMail();
            $box['limit'] = $seller->getLimit();
            $box['limit_till'] = $seller->getLimitTill();
            $box['limit_request'] = $seller->getLimitRequest() ?: 0;
            $box['donation_enabled'] = $seller->getDonationEnabled();
            $box['multi_sale_enabled'] = $seller->getMultiSaleEnabled();
            $box['listing_fee_percent'] = $seller->getListingFeePercent();

            $countBox = array();
            $countBox['created'] = ItemQuery::create()->filterBySeller($seller)->filterByLabeled(null, c::ISNULL)->count();
            $countBox['labeled'] = ItemQuery::create()->filterBySeller($seller)->filterByLabeled(null, c::ISNOTNULL)->filterByTransfered(null, c::ISNULL)->count();
            $countBox['transfered'] = ItemQuery::create()->filterBySeller($seller)->filterByTransfered(null, c::ISNOTNULL)->filterBySold(null, c::ISNULL)->count();
            $countBox['sold'] = ItemQuery::create()->filterBySeller($seller)->filterBySold(null, c::ISNOTNULL)->count();
            $box['count_items'] = $countBox;

            $out['sum']['limits']['actual'] += $box['limit'];
            $out['sum']['limits']['requested'] += $box['limit_request'];
            $out['sum']['items']['created'] += $countBox['created'];
            $out['sum']['items']['labeled'] += $countBox['labeled'];
            $out['sum']['items']['transfered'] += $countBox['transfered'];
            $out['sum']['items']['sold'] += $countBox['sold'];

            $out['details'][$seller->getId()] = $box;
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
