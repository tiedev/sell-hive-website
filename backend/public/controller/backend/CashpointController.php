<?php /** @noinspection PhpUnused */

use Propel\Runtime\Propel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Slim\Routing\RouteContext;

class CashpointController
{
    private Logger $logger;
    private SettingService $settings;

    public function __construct(Logger $logger, SettingService $settings)
    {
        $this->logger = $logger;
        $this->settings = $settings;
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/export/sellers/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="all sellers (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of the cashpoint (page Einstellungen)",
     *         @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="barcode_id", type="string", description="id with the configured prefix, as printed in the barcode"),
     *             @OA\Property(property="name", type="string")
     *         ))
     *     ),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function exportSellers(Request $request, Response $response)
    {
        $this->logger->debug('=== CashpointController:exportSellers(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $out = array();

        $sellers = SellerQuery::create()->find();
        foreach ($sellers as $seller) {
            $out[] = $seller->toFlatArray();
        }

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/export/items/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="all items (cashpoint)",
     *     description="donation and multi_sale tell whether the cashpoint may report a donation with a sale of the item and whether it can be sold more than once (marked by the seller and enabled for the seller by the admin).",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of the cashpoint (page Einstellungen)",
     *         @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/Item"))
     *     ),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function exportItems(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:exportItems(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $out = array();

        $items = ItemQuery::create()->find();
        foreach ($items as $item) {
            $flat = $item->toFlatArray();
            // effective: marked by the seller and enabled for the seller
            $flat['donation'] = $item->acceptsDonation();
            $flat['multi_sale'] = $item->canBeSoldAgain();
            $out[] = $flat;
        }

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/cashpoint/confirm/transfer/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="report items as handed over to the flea market (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of the cashpoint (page Einstellungen)",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"item_ids"},
     *         @OA\Property(property="item_ids", type="array", @OA\Items(type="integer"), example={1, 2, 3}, description="ids of registered items, may be empty")
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="item_ids", type="object",
     *                 @OA\Property(property="transfered", type="integer", description="number of items set to transfered"),
     *                 @OA\Property(property="unknown", type="integer", description="number of ids without an item"),
     *                 @OA\Property(property="invalid", type="integer", description="number of ids that are no positive number")
     *             ),
     *             @OA\Property(property="timestamp", type="integer", description="time of the transfer, unix timestamp")
     *         )
     *     ),
     *     @OA\Response(response="400", description="no or no parsable body (answer body = missing), or item_ids missing or no list (answer item_ids = missing)"),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function confirmTransfer(Request $request, Response $response) : Response
    {
        $this->logger->debug('=== CashpointController:confirmTransfer(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        if ($in == null) {
            $this->logger->error('body is null');

            $response->getBody()->write(json_encode(['body' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        $this->logger->debug('input', $in);

        if ($this->itemIdsNotAvailable($in)) {
            $this->logger->error('item_ids are not available');

            $response->getBody()->write(json_encode(['item_ids' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        $transferTime = time();

        $out = ['item_ids' => ['transfered' => 0, 'unknown' => 0, 'invalid' => 0], 'timestamp' => $transferTime];

        foreach ($in['item_ids'] as $itemId) {
            if (v::intVal()->positive()->validate($itemId)) {
                $item = ItemQuery::create()->findOneById($itemId);
                if (isset($item)) {
                    $this->logger->info("item (id:$itemId) was transfered (time:$transferTime)");
                    $item->setTransfered($transferTime);
                    $item->save();
                    $out['item_ids']['transfered']++;
                } else {
                    $this->logger->error("item (id:$itemId) should be transfered (time:$transferTime) but was not found");
                    $out['item_ids']['unknown']++;
                }
            } else {
                $this->logger->error("submitted item id is not a positive number ($itemId)");
                $out['item_ids']['invalid']++;
            }
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/cashpoint/confirm/sold/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="report sold items (cashpoint), stored in the sales log",
     *     description="Sets the items to sold with the time of the report and stores every sale with price and donation. Every report is stored in the sales log (see /backend/sales/log) with each reported id, also unknown, invalid and repeated ids. An item that is already sold keeps the time of its first sale; it is sold again only if it is marked as multi_sale (see the items export), otherwise it is counted as already_sold. A donation is accepted only for items marked with donation; for other items the entry is not sold and counted as donation_denied, so the cashpoint can report it again without donation. The former field analog_items (items without registration) is not supported anymore and ignored.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of the cashpoint (page Einstellungen)",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, description="item_ids and / or items, at least one of them; an item id may occur more than once (multi_sale)", @OA\JsonContent(
     *         @OA\Property(property="item_ids", type="array", @OA\Items(type="integer"), example={1, 2, 3}, description="ids of sold items without donation, may be empty"),
     *         @OA\Property(property="items", type="array", description="sold items with donation, may be empty",
     *             @OA\Items(required={"id"},
     *                 @OA\Property(property="id", type="integer", example=4),
     *                 @OA\Property(property="donation", type="integer", minimum=0, default=0, example=150, description="cent, in addition to the price")
     *             )
     *         )
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="item_ids", type="object", description="number of entries per result (item_ids and items together)",
     *                 @OA\Property(property="sold", type="integer", description="number of sales (a multi_sale item can be sold more than once)"),
     *                 @OA\Property(property="already_sold", type="integer",
     *                     description="number of entries for items that were sold before and are not marked as multi_sale (not sold again)"),
     *                 @OA\Property(property="unknown", type="integer", description="number of ids without an item"),
     *                 @OA\Property(property="invalid", type="integer", description="number of entries with an id that is no positive number or a donation that is no number >= 0"),
     *                 @OA\Property(property="donation_denied", type="integer", description="number of entries with a donation for an item that accepts none (not sold)")
     *             ),
     *             @OA\Property(property="timestamp", type="integer", description="time of the sale, unix timestamp"),
     *             @OA\Property(property="donation", type="integer", description="cent, sum of the accepted donations")
     *         )
     *     ),
     *     @OA\Response(response="400", description="no or no parsable body (answer body = missing), or neither item_ids nor items given, or one of them no list (answer item_ids = missing)"),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function confirmSold(Request $request, Response $response) : Response
    {
        $this->logger->debug('=== CashpointController:confirmSold(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        if ($in == null) {
            $this->logger->error('body is null');

            $response->getBody()->write(json_encode(['body' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        $this->logger->debug('input', $in);

        if ($this->itemsNotAvailable($in)) {
            $this->logger->error('item_ids and items are not available');

            $response->getBody()->write(json_encode(['item_ids' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        if (isset($in['analog_items'])) {
            // former part of the interface (items without registration), not supported anymore
            $this->logger->warning('analog_items are not supported anymore and ignored');
        }

        // item_ids: ids without donation, items: objects with id and donation (both may be given)
        $entries = array();
        foreach ($in['item_ids'] ?? [] as $itemId) {
            $entries[] = ['reported' => $itemId, 'id' => $itemId, 'donation' => 0];
        }
        foreach ($in['items'] ?? [] as $entry) {
            $entries[] = is_array($entry)
                ? ['reported' => $entry['id'] ?? $entry, 'id' => $entry['id'] ?? null, 'donation' => $entry['donation'] ?? 0]
                : ['reported' => $entry, 'id' => null, 'donation' => 0];
        }

        // sales log: every report with every reported id, stored together with the items (all or nothing)
        $connection = Propel::getWriteConnection(Map\SaleReportTableMap::DATABASE_NAME);
        $connection->beginTransaction();
        try {
            $report = new SaleReport();
            $report->setClientIp($request->getServerParams()['REMOTE_ADDR'] ?? null);
            $report->save($connection);

            // time of the report (created_at, set by timestampable) is the sold time of the items
            $transferTime = $report->getCreatedAt()->getTimestamp();

            $out = [
                'item_ids' => ['sold' => 0, 'already_sold' => 0, 'unknown' => 0, 'invalid' => 0, 'donation_denied' => 0],
                'donation' => 0,
                'timestamp' => $transferTime,
            ];

            foreach ($entries as $entry) {
                $itemId = $entry['id'];
                $donation = $entry['donation'];

                $logEntry = new SaleReportItem();
                $reported = $entry['reported'];
                $logEntry->setReportedId(mb_substr(is_scalar($reported) ? (string)$reported : json_encode($reported), 0, 32));
                // added (and so linked to the report) before an item_sale referencing it may save it
                $report->addSaleReportItem($logEntry);

                if (!v::intVal()->positive()->validate($itemId) || !v::intVal()->min(0)->validate($donation)) {
                    $this->logger->error('submitted item id is not a positive number or donation is no number >= 0 (' . json_encode($reported) . ', donation: ' . json_encode($donation) . ')');
                    $logEntry->setResult(SaleReportItem::RESULT_INVALID);
                    $out['item_ids']['invalid']++;
                    continue;
                }

                $donation = (int)$donation;
                $logEntry->setDonation($donation);

                $item = ItemQuery::create()->findOneById($itemId);
                if (isset($item)) {
                    $logEntry->setItemId($item->getId());
                    $logEntry->setSellerId($item->getFkSellerId());
                    $logEntry->setItemName($item->getName());
                    $logEntry->setItemPrice($item->getPrice());
                }
                if (!isset($item)) {
                    $this->logger->error("item (id:$itemId) should be sold (time:$transferTime) but was not found");
                    $logEntry->setResult(SaleReportItem::RESULT_UNKNOWN);
                    $out['item_ids']['unknown']++;
                } elseif ($donation > 0 && !$item->acceptsDonation()) {
                    // not sold, so the cashpoint notices it and can report the sale again without donation
                    $this->logger->error("item (id:$itemId) accepts no donation, but $donation cent were reported (time:$transferTime)");
                    $logEntry->setResult(SaleReportItem::RESULT_DONATION_DENIED);
                    $out['item_ids']['donation_denied']++;
                } elseif ($item->isSold() && !$item->canBeSoldAgain()) {
                    // reported again (e.g. repeated request of the cashpoint): keep the time of the first report
                    $this->logger->warning("item (id:$itemId) was reported as sold again (time:$transferTime)");
                    $logEntry->setResult(SaleReportItem::RESULT_ALREADY_SOLD);
                    $out['item_ids']['already_sold']++;
                } else {
                    $this->logger->info("item (id:$itemId) was sold (time:$transferTime, donation: $donation)");
                    if (!$item->isSold()) {
                        // time of the first sale, every sale is an item_sale
                        $item->setSold($transferTime);
                    }
                    $sale = new ItemSale();
                    $sale->setPrice($item->getPrice());
                    $sale->setDonation($donation);
                    $logEntry->setResult(SaleReportItem::RESULT_SOLD);
                    $sale->setSaleReportItem($logEntry);
                    $item->addItemSale($sale);
                    $item->save($connection);
                    $out['item_ids']['sold']++;
                    $out['donation'] += $donation;
                }
            }

            $report->save($connection);
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    private function secretIsInvalid(Request $request): bool
    {
        // cashpoint.secret: a setting in the database (page "Einstellungen")
        $submittedSecret = RouteContext::fromRequest($request)->getRoute()->getArgument('secret');
        $valid = SettingService::secretMatches($this->settings->cashpointSecret(), $submittedSecret);

        if (!$valid) {
            $this->logger->warning('invalid secret');
        }

        return !$valid;
    }

    private function itemIdsNotAvailable($in): bool
    {
        return !v::key('item_ids', v::arrayType())->validate($in);
    }

    /** confirm sold: item_ids and / or items must be a list */
    private function itemsNotAvailable($in): bool
    {
        return !v::anyOf(v::key('item_ids', v::arrayType()), v::key('items', v::arrayType()))->validate($in)
            || (isset($in['item_ids']) && !is_array($in['item_ids']))
            || (isset($in['items']) && !is_array($in['items']));
    }
}
