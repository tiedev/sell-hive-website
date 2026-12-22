<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Slim\Routing\RouteContext;

/**
 * Fee rules (admin) and the settlement of the logged in seller: fees, revenue and profit of their items.
 */
class FeeController
{
    /** upper limit for prices and fees in cent (prices of items are at most 100 €) */
    private const MAX_CENT = 100000;

    private Logger $logger;
    private AuthService $auth;
    private FeeService $fees;

    public function __construct(Logger $logger, AuthService $auth, FeeService $fees)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->fees = $fees;
    }

    /**
     * @OA\Get(
     *     path="/backend/fee/rules",
     *     tags={"fee"},
     *     summary="list all fee rules (admin only)",
     *     @OA\Response(response="200", description="fee rules, ordered by price range",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="type", type="string", enum={"listing", "sale"},
     *                 description="listing: fee for every item, sale: fee for sold items"),
     *             @OA\Property(property="price_from", type="integer", description="cent, exclusive"),
     *             @OA\Property(property="price_to", type="integer", nullable=true, description="cent, inclusive, null = no limit"),
     *             @OA\Property(property="fixed_fee", type="integer", description="cent"),
     *             @OA\Property(property="percent_fee", type="number")
     *         ))
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function listRules(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:listRules(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $out = array_map(fn(FeeRule $rule) => $rule->toFlatArray(), $this->fees->getRules());

        return $this->json($response, $out);
    }

    /**
     * @OA\Post(
     *     path="/backend/fee/rules",
     *     tags={"fee"},
     *     summary="create a fee rule (admin only)",
     *     @OA\Response(response="200", description="{valid, rule} or {valid: false, <field>: 'invalid'}"),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function createRule(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:createRule(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        return $this->saveRule(new FeeRule(), $request, $response);
    }

    /**
     * @OA\Post(
     *     path="/backend/fee/rules/{id}",
     *     tags={"fee"},
     *     summary="change a fee rule (admin only)",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="{valid, rule} or {valid: false, <field>: 'invalid'}"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no fee rule with this id")
     * )
     */
    public function editRule(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:editRule(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $rule = FeeRuleQuery::create()->findPk($this->ruleId($request));
        if ($rule === null) {
            return $response->withStatus(404);
        }

        return $this->saveRule($rule, $request, $response);
    }

    /**
     * @OA\Delete(
     *     path="/backend/fee/rules/{id}",
     *     tags={"fee"},
     *     summary="delete a fee rule (admin only)",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="deleted"),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no fee rule with this id")
     * )
     */
    public function deleteRule(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:deleteRule(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $rule = FeeRuleQuery::create()->findPk($this->ruleId($request));
        if ($rule === null) {
            return $response->withStatus(404);
        }

        $rule->delete();
        $this->logger->info('fee rule ' . $rule->getId() . ' deleted');

        return $response->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/fee/preview",
     *     tags={"fee"},
     *     summary="fees for example prices with the current rules (admin only)",
     *     @OA\Response(response="200", description="[{price, listing_fee, sale_fee, rules: [ids of the applying rules]}]"),
     *     @OA\Response(response="400", description="'prices' is no list of prices in cent"),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function preview(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:preview(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        $prices = is_array($in) ? ($in['prices'] ?? null) : null;
        if (!is_array($prices) || count($prices) > 100
            || !v::each(v::intVal()->between(0, self::MAX_CENT))->validate($prices)) {
            return $response->withStatus(400);
        }

        $rules = $this->fees->getRules();
        $out = array();
        foreach ($prices as $price) {
            $out[] = [
                'price' => (int)$price,
                'listing_fee' => FeeService::calculate((int)$price, $rules, FeeRule::TYPE_LISTING),
                'sale_fee' => FeeService::calculate((int)$price, $rules, FeeRule::TYPE_SALE),
                'rules' => array_map(fn(FeeRule $rule) => $rule->getId(), FeeService::applyingRules((int)$price, $rules)),
            ];
        }

        return $this->json($response, $out);
    }

    /**
     * @OA\Get(
     *     path="/backend/settlement",
     *     tags={"fee"},
     *     summary="fees, revenue and profit of the items of the logged in seller",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="items", type="array", @OA\Items(
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="publisher", type="string"),
     *                 @OA\Property(property="price", type="integer", description="cent"),
     *                 @OA\Property(property="state", type="string"),
     *                 @OA\Property(property="multi_sale", type="boolean", description="marked as can be sold more than once"),
     *                 @OA\Property(property="donation_accepted", type="boolean", description="marked as accepts a donation"),
     *                 @OA\Property(property="sales", type="integer", description="number of sales (more than 1 only for multi_sale items)"),
     *                 @OA\Property(property="listing_fee", type="integer", description="cent, once for every item"),
     *                 @OA\Property(property="sale_fee", type="integer", description="cent, for every sale on its price plus donation, 0 if not sold"),
     *                 @OA\Property(property="fee", type="integer", description="cent, listing_fee + sale_fee"),
     *                 @OA\Property(property="revenue", type="integer", description="cent, sum of the prices of the sales (price at the time of the sale)"),
     *                 @OA\Property(property="donation", type="integer", description="cent, sum of the donations of the sales")
     *             )),
     *             @OA\Property(property="sum", type="object",
     *                 @OA\Property(property="items", type="integer"),
     *                 @OA\Property(property="sold", type="integer", description="number of items sold at least once"),
     *                 @OA\Property(property="sales", type="integer", description="number of sales"),
     *                 @OA\Property(property="price", type="integer", description="cent, all items"),
     *                 @OA\Property(property="listing_fee", type="integer", description="cent, all items"),
     *                 @OA\Property(property="sale_fee", type="integer", description="cent, all sales"),
     *                 @OA\Property(property="fee", type="integer", description="cent, listing_fee + sale_fee"),
     *                 @OA\Property(property="revenue", type="integer", description="cent, all sales"),
     *                 @OA\Property(property="donation", type="integer", description="cent, all sales"),
     *                 @OA\Property(property="profit", type="integer", description="cent, revenue + donation - fee")
     *             )
     *         )
     *     ),
     *     @OA\Response(response="403", description="no seller session")
     * )
     */
    public function settlement(Request $request, Response $response): Response
    {
        $this->logger->debug('=== FeeController:settlement(...) ===');

        if ($this->auth->isNoUser() || !$this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $out = array();
        $out['items'] = array();
        $sum = ['items' => 0, 'sold' => 0, 'sales' => 0, 'price' => 0, 'listing_fee' => 0, 'sale_fee' => 0, 'fee' => 0, 'revenue' => 0, 'donation' => 0];

        // every sale of the items of the seller: item id -> [[price, donation], ...]
        $salesByItem = array();
        $sales = ItemSaleQuery::create()
            ->useItemQuery()
                ->filterByFkSellerId($_SESSION['user'])
            ->endUse()
            ->orderById()
            ->find();
        foreach ($sales as $sale) {
            $salesByItem[$sale->getFkItemId()][] = [$sale->getPrice(), $sale->getDonation()];
        }

        // the listing fee is due for every item of the seller accepted at the handover (transfered or sold),
        // the sale fee for every sale, on the price plus the donation
        // listing fee of the seller in percent of the rules (set by the admin)
        $percent = SellerQuery::create()->findPk($_SESSION['user'])?->getListingFeePercent() ?? 100;
        $rules = $this->fees->getRules();
        $items = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->orderById()->find();
        foreach ($items as $item) {
            $settled = FeeService::settleItem($item->getPrice(), $salesByItem[$item->getId()] ?? [], $rules, $item->isTransfered(), $percent);

            $out['items'][] = [
                'id' => $item->getId(),
                'name' => $item->getName(),
                'publisher' => $item->getPublisher(),
                'price' => $item->getPrice(),
                'state' => $item->getState(),
                'multi_sale' => $item->getMultiSale(),
                'donation_accepted' => $item->getDonation(),
            ] + $settled;

            $sum['items']++;
            $sum['sold'] += $settled['sales'] > 0 ? 1 : 0;
            $sum['price'] += $item->getPrice();
            foreach (['sales', 'listing_fee', 'sale_fee', 'fee', 'revenue', 'donation'] as $key) {
                $sum[$key] += $settled[$key];
            }
        }
        $sum['profit'] = $sum['revenue'] + $sum['donation'] - $sum['fee'];
        $out['sum'] = $sum;

        return $this->json($response, $out);
    }

    private function saveRule(FeeRule $rule, Request $request, Response $response): Response
    {
        $in = $request->getParsedBody();
        if (!is_array($in)) {
            return $response->withStatus(400);
        }
        $this->logger->debug('input', $in);

        $out = $this->validateRule($in);

        if ($out['valid']) {
            $rule->setType($in['type']);
            $rule->setPriceFrom((int)$in['price_from']);
            $rule->setPriceTo(isset($in['price_to']) ? (int)$in['price_to'] : null);
            $rule->setFixedFee((int)$in['fixed_fee']);
            $rule->setPercentFee(round((float)$in['percent_fee'], 2));
            $rule->save();
            $this->logger->info('fee rule saved', $rule->toFlatArray());
            $out['rule'] = $rule->toFlatArray();
        }

        return $this->json($response, $out);
    }

    /**
     * @return array 'valid' and 'invalid' for each invalid field ('fee': neither fixed nor percent fee)
     */
    private function validateRule(array $in): array
    {
        $out = ['valid' => true];
        $cent = v::intVal()->between(0, self::MAX_CENT);

        if (!in_array($in['type'] ?? null, FeeRule::TYPES, true)) {
            $out['type'] = 'invalid';
        }

        $priceFrom = $in['price_from'] ?? null;
        if (!$cent->validate($priceFrom)) {
            $out['price_from'] = 'invalid';
        }

        $priceTo = $in['price_to'] ?? null;
        if ($priceTo !== null && (!$cent->validate($priceTo) || ($cent->validate($priceFrom) && $priceTo <= $priceFrom))) {
            $out['price_to'] = 'invalid';
        }

        $fixedFee = $in['fixed_fee'] ?? null;
        if (!$cent->validate($fixedFee)) {
            $out['fixed_fee'] = 'invalid';
        }

        $percentFee = $in['percent_fee'] ?? null;
        if (!v::number()->between(0, 100)->validate($percentFee) || round((float)$percentFee, 2) != (float)$percentFee) {
            $out['percent_fee'] = 'invalid';
        }

        if (!isset($out['fixed_fee']) && !isset($out['percent_fee']) && (int)$fixedFee === 0 && (float)$percentFee == 0) {
            $out['fee'] = 'invalid';
        }

        $out['valid'] = count($out) === 1;
        return $out;
    }

    private function ruleId(Request $request): int
    {
        return (int)RouteContext::fromRequest($request)->getRoute()->getArgument('id');
    }

    private function json(Response $response, $out): Response
    {
        $this->logger->debug('output', is_array($out) ? $out : [$out]);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
