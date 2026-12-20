<?php /** @noinspection PhpUnused */

use Noodlehaus\Config;
use Propel\Runtime\ActiveQuery\Criteria;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Slim\Routing\RouteContext;

class ItemController
{
    /** fields of an item changed by the seller (not the label) */
    private const CONTENT_FIELDS = ['name', 'publisher', 'price', 'boxed_as_new', 'donation', 'multi_sale'];

    private Logger $logger;
    private Config $config;
    private AuthService $auth;
    private SettingService $settings;

    public function __construct(Logger $logger, Config $config, AuthService $auth, SettingService $settings)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->config = $config;
        $this->auth = $auth;
    }

    /**
     * @OA\Get(
     *     path="/backend/item/count",
     *     tags={"item"},
     *     summary="count items for active user",
     *     @OA\Response(
     *         response="200",
     *         description="successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/SellerItemStatistic")
     *     ),
     *     @OA\Response(
     *         response="403",
     *         description="no user session"
     *     )
     * )
     */
    public function getCount(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:getCount(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $this->logger->debug('count items (user id : ' . $_SESSION['user'] . ')');

        $statistic = new Entity\SellerItemStatistic();

        $statistic->all = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->count();
        $statistic->boxed_as_new = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->filterByBoxedAsNew(true)->count();
        $statistic->labeled = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->filterByLabeled(null, Criteria::ISNOTNULL)->count();
        $statistic->transfered = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->filterByTransfered(null, Criteria::ISNOTNULL)->count();
        $statistic->sold = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->filterBySold(null, Criteria::ISNOTNULL)->count();

        $this->logger->debug('SellerItemStatistic', (array)$statistic);

        $response->getBody()->write(json_encode($statistic, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/item",
     *     tags={"item"},
     *     summary="list items for active user",
     *     @OA\Response(
     *         response="200",
     *         description="successful operation",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(ref="#/components/schemas/Item")
     *         )
     *     ),
     *     @OA\Response(
     *         response="403",
     *         description="no user session"
     *     )
     * )
     */
    public function listUserItems(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:listUserItems(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $this->logger->debug('load items (user id : ' . $_SESSION['user'] . ')');

        $out = array();

        $items = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->find();

        $this->logger->debug('found ' . count($items) . ' items');

        foreach ($items as $item) {
            $out[] = new Entity\Item($item);
        }

        $this->logger->debug('output', $out);

        $out_json = json_encode($out, JSON_PRETTY_PRINT);

        $this->logger->debug('output (json)', array($out_json));

        $response->getBody()->write($out_json);

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/items",
     *     tags={"item"},
     *     summary="list all items",
     *     @OA\Response(
     *         response="200",
     *         description="successful operation",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(ref="#/components/schemas/Item")
     *         )
     *     ),
     *     @OA\Response(
     *         response="403",
     *         description="no admin session"
     *     )
     * )
     */
    public function listAllItems(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:listAllItems(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $out = array();

        $items = ItemQuery::create()->find();

        foreach ($items as $item) {
            $out[] = new Entity\Item($item);
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/item/{id}",
     *     tags={"item"},
     *     summary="one item of the logged in seller",
     *     @OA\Parameter(name="id", in="path", required=true, description="item id", @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/Item")),
     *     @OA\Response(response="400", description="invalid item id"),
     *     @OA\Response(response="403", description="no user session or no item with this id for the logged in seller")
     * )
     */
    public function getItem(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:getItem(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $itemId = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!v::intVal()->positive()->validate($itemId)) {
            $this->logger->debug('id ' . $itemId . ' is not valid');
            return $response->withStatus(400);
        }

        $this->logger->debug('load item (user id : ' . $_SESSION['user'] . ', item id : ' . $itemId . ')');

        $out = array();

        $item = ItemQuery::create()->filterByFkSellerId($_SESSION['user'])->findOneById($itemId);
        if (isset($item)) {
            $out = $item->toFlatArray();
        } else {
            return $response->withStatus(403);
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/item",
     *     tags={"item"},
     *     summary="add an item for the logged in seller",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name", "price", "boxed_as_new"},
     *         @OA\Property(property="name", type="string", description="1 to 30 letters, digits and the characters of validation.additionalAllowedChars"),
     *         @OA\Property(property="publisher", type="string", nullable=true, description="publisher or author, optional, 1 to 20 letters, digits and the characters of validation.additionalAllowedChars"),
     *         @OA\Property(property="price", type="integer", minimum=50, maximum=32750, multipleOf=50, description="cent, between the minimum and maximum price of the settings (item_price_min / item_price_max) if set"),
     *         @OA\Property(property="boxed_as_new", type="boolean"),
     *         @OA\Property(property="donation", type="boolean", default=false, description="the cashpoint may report a donation with a sale, true only if enabled for the seller (donation_enabled)"),
     *         @OA\Property(property="multi_sale", type="boolean", default=false, description="the item can be sold more than once, true only if enabled for the seller (multi_sale_enabled)")
     *     )),
     *     @OA\Response(response="200", description="valid and the saved item, or for each invalid field the field name with 'invalid' (limit: the seller has reached their limit)",
     *         @OA\JsonContent(ref="#/components/schemas/ItemSaveResult")
     *     ),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function createItem(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:createItem(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = array();
        $out['valid'] = true;

        $in = $request->getParsedBody();

        $this->logger->debug('input', $in);

        if (!v::alnum($this->config->get('validation.additionalAllowedChars'))->length(1, 30)->validate($in['name'])) {
            $out['name'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::optional(v::alnum($this->config->get('validation.additionalAllowedChars'))->length(1, 20))->validate($in['publisher'])) {
            $out['publisher'] = 'invalid';
            $out['valid'] = false;
        }

        [$minPrice, $maxPrice] = $this->settings->itemPriceRange();
        if (!SettingService::isValidPrice($in['price'] ?? null, $minPrice, $maxPrice)) {
            $out['price'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::boolVal()->validate($in['boxed_as_new'])) {
            $out['boxed_as_new'] = 'invalid';
            $out['valid'] = false;
        }

        $seller = SellerQuery::create()->findOneById($_SESSION['user']);
        if ($seller->countItems() >= $seller->getLimit()) {
            $out['limit'] = 'invalid';
            $out['valid'] = false;
        }

        // optional, true only if enabled for the seller by the admin
        foreach (self::flagFields($seller) as $field => $enabled) {
            if (array_key_exists($field, $in) && !self::validFlag($in[$field], $enabled)) {
                $out[$field] = 'invalid';
                $out['valid'] = false;
            }
        }

        // TODO check if adding is closed

        if ($out['valid']) {
            $this->logger->debug('save item');

            $item = new Item();
            $item->setFkSellerId($_SESSION['user']);
            $item->setName($in['name']);
            $item->setPublisher($in['publisher']);
            $item->setPrice($in['price']);
            $item->setBoxedAsNew($in['boxed_as_new']);
            $item->setDonation(filter_var($in['donation'] ?? false, FILTER_VALIDATE_BOOLEAN));
            $item->setMultiSale(filter_var($in['multi_sale'] ?? false, FILTER_VALIDATE_BOOLEAN));
            $item->save();

            $out['item'] = $item->toFlatArray();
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
     * @OA\Post(
     *     path="/backend/item/{id}",
     *     tags={"item"},
     *     summary="change an item of the logged in seller: only the given fields are changed",
     *     description="Only items not yet labeled (state created) can be changed; of a labeled item only the label can be removed (unlabel), handed over or sold items can not be changed anymore. A price outside the limits of the settings (saved before they were set) is answered with price invalid when any other field of the item is changed, until the price is changed too.",
     *     @OA\Parameter(name="id", in="path", required=true, description="item id", @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="name", type="string", description="1 to 128 letters, digits and the characters of validation.additionalAllowedChars"),
     *         @OA\Property(property="publisher", type="string", nullable=true, description="1 to 128 letters, digits and the characters of validation.additionalAllowedChars"),
     *         @OA\Property(property="price", type="integer", minimum=50, maximum=32750, multipleOf=50, description="cent, between the minimum and maximum price of the settings (item_price_min / item_price_max) if set"),
     *         @OA\Property(property="boxed_as_new", type="boolean"),
     *         @OA\Property(property="donation", type="boolean", default=false, description="the cashpoint may report a donation with a sale, true only if enabled for the seller (donation_enabled)"),
     *         @OA\Property(property="multi_sale", type="boolean", default=false, description="the item can be sold more than once, true only if enabled for the seller (multi_sale_enabled)"),
     *         @OA\Property(property="unlabel", type="boolean", description="true: remove the label, e.g. to print it again")
     *     )),
     *     @OA\Response(response="200", description="valid and the saved item, or for each invalid field the field name with 'invalid' (nothing is saved then)",
     *         @OA\JsonContent(ref="#/components/schemas/ItemSaveResult")
     *     ),
     *     @OA\Response(response="400", description="invalid item id or no JSON object"),
     *     @OA\Response(response="403", description="no user session or no item with this id for the logged in seller"),
     *     @OA\Response(response="409", description="the item can not be changed in its state (see description)")
     * )
     */
    public function editItem(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:editItem(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $userId = $_SESSION['user'];

        $out = array();
        $out['valid'] = true;

        $in = $request->getParsedBody();

        if (is_array($in)) {
            $this->logger->debug('input', $in);
        } else {
            $this->logger->debug('parsed body is no array');
            return $response->withStatus(400);
        }

        $itemId = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!v::intVal()->positive()->validate($itemId)) {
            $this->logger->debug('id ' . $itemId . ' is not valid');
            return $response->withStatus(400);
        }

        $item = ItemQuery::create()->filterByFkSellerId($userId)->findPK($itemId);
        if (!isset($item)) {
            $this->logger->debug('found no item with id ' . $itemId . ' for user ' . $userId);
            return $response->withStatus(403);
        } else {
            $this->logger->debug('loaded item with id ' . $itemId);
        }

        // labeled items only get a new label, handed over or sold items do not change anymore (also checked by the
        // frontend, but not only there)
        if (!Item::isChangeAllowed($item->getState(), array_keys($in))) {
            $this->logger->info('item ' . $itemId . ' can not be changed in state ' . $item->getState());
            return $response->withStatus(409);
        }

        if (array_key_exists('name', $in)) {
            if (v::alnum($this->config->get('validation.additionalAllowedChars'))->length(1, 128)->validate($in['name'])) {
                $item->setName($in['name']);
            } else {
                $out['name'] = 'invalid';
                $out['valid'] = false;
            }
        }

        if (array_key_exists('publisher', $in)) {
            if (v::optional(v::alnum($this->config->get('validation.additionalAllowedChars'))->length(1, 128))->validate($in['publisher'])) {
                $item->setPublisher($in['publisher']);
            } else {
                $out['publisher'] = 'invalid';
                $out['valid'] = false;
            }
        }

        // the price within the limits of the settings; a price saved before the limits were set stays until the item is
        // changed: then it has to be adjusted, also if only another field is changed
        [$minPrice, $maxPrice] = $this->settings->itemPriceRange();
        if (array_key_exists('price', $in)) {
            if (SettingService::isValidPrice($in['price'], $minPrice, $maxPrice)) {
                $item->setPrice($in['price']);
            } else {
                $out['price'] = 'invalid';
                $out['valid'] = false;
            }
        } elseif (array_intersect(array_keys($in), self::CONTENT_FIELDS)
            && !SettingService::isValidPrice($item->getPrice(), $minPrice, $maxPrice)) {
            $this->logger->debug('price of item ' . $itemId . ' is out of the limits, it has to be changed too');
            $out['price'] = 'invalid';
            $out['valid'] = false;
        }

        if (array_key_exists('boxed_as_new', $in)) {
            if (v::boolVal()->validate($in['boxed_as_new'])) {
                $item->setBoxedAsNew($in['boxed_as_new']);
            } else {
                $out['boxed_as_new'] = 'invalid';
                $out['valid'] = false;
            }
        }

        foreach (self::flagFields($item->getSeller()) as $field => $enabled) {
            if (array_key_exists($field, $in)) {
                if (self::validFlag($in[$field], $enabled)) {
                    $value = filter_var($in[$field], FILTER_VALIDATE_BOOLEAN);
                    $field === 'donation' ? $item->setDonation($value) : $item->setMultiSale($value);
                } else {
                    $out[$field] = 'invalid';
                    $out['valid'] = false;
                }
            }
        }

        if (array_key_exists('unlabel', $in)) {
            if (v::boolVal()->validate($in['unlabel'])) {
                if ($in['unlabel']) {
                    $item->setLabeledToNull();
                }
            } else {
                $out['unlabel'] = 'invalid';
                $out['valid'] = false;
            }
        }

        if ($out['valid']) {
            $this->logger->debug('save item');
            $item->save();
            $out['item'] = $item->toFlatArray();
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
     * @OA\Delete(
     *     path="/backend/item/{id}",
     *     tags={"item"},
     *     summary="delete item for active user",
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="item id",
     *         required=true,
     *         @OA\Schema(
     *             type="integer"
     *         )
     *   ),
     *     @OA\Response(
     *         response="200",
     *         description="successful operation"
     *     ),
     *     @OA\Response(
     *         response="400",
     *         description="invalid item id"
     *     ),
     *     @OA\Response(
     *         response="403",
     *         description="no user session or no item with this id for active user"
     *     ),
     *     @OA\Response(
     *         response="409",
     *         description="item is not in state 'created' (already labeled, transferred or sold)"
     *     )
     * )
     */
    public function deleteItem(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ItemController:deleteItem(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $userId = $_SESSION['user'];

        $itemId = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        if (!v::intVal()->positive()->validate($itemId)) {
            $this->logger->debug('id ' . $itemId . ' is not valid');
            return $response->withStatus(400);
        }

        // only items of the active user can be deleted
        $item = ItemQuery::create()->filterByFkSellerId($userId)->findPK($itemId);
        if (!isset($item)) {
            $this->logger->debug('found no item with id ' . $itemId . ' for user ' . $userId);
            return $response->withStatus(403);
        }

        // labeled, transferred or sold items must not be deleted anymore
        if ($item->getState() !== 'created') {
            $this->logger->debug('item ' . $itemId . ' can not be deleted in state ' . $item->getState());
            return $response->withStatus(409);
        }

        $this->logger->debug('delete item (user id : ' . $userId . ', item id : ' . $itemId . ')');

        $item->delete();

        $this->logger->debug('item deleted');

        return $response->withStatus(200);
    }

    /**
     * marks of an item that the admin has to enable for the seller: field => enabled for the seller
     */
    private static function flagFields(Seller $seller): array
    {
        return ['donation' => $seller->getDonationEnabled(), 'multi_sale' => $seller->getMultiSaleEnabled()];
    }

    /**
     * a boolean, true only if enabled for the seller
     */
    private static function validFlag($value, bool $enabled): bool
    {
        return v::boolVal()->validate($value) && ($enabled || !filter_var($value, FILTER_VALIDATE_BOOLEAN));
    }
}
