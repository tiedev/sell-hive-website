<?php /** @noinspection PhpUnused */

use Noodlehaus\Config;
use Propel\Runtime\Propel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Slim\Routing\RouteContext;

class CashpointController
{
    private Logger $logger;
    private Config $config;

    public function __construct(Logger $logger, Config $config)
    {
        $this->logger = $logger;
        $this->config = $config;
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/export/sellers/{secret}",
     *     tags={"cashpoint"},
     *     summary="all sellers (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="cashpoint.secret of the configuration",
     *         @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="barcode_id", type="string"),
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
     *     summary="all items (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="cashpoint.secret of the configuration",
     *         @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="barcode_id", type="string"),
     *             @OA\Property(property="seller", type="integer", description="seller id"),
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="publisher", type="string"),
     *             @OA\Property(property="price", type="integer", description="cent"),
     *             @OA\Property(property="boxed_as_new", type="boolean"),
     *             @OA\Property(property="labeled", type="boolean"),
     *             @OA\Property(property="transfered", type="boolean"),
     *             @OA\Property(property="sold", type="boolean"),
     *             @OA\Property(property="state", type="string", enum={"created", "labeled", "transfered", "sold"})
     *         ))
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
            $id = $item->getId();
            $out[] = $item->toFlatArray();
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
     *     summary="report items as handed over to the flea market (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="cashpoint.secret of the configuration",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"item_ids"},
     *         @OA\Property(property="item_ids", type="array", @OA\Items(type="integer"), example={1, 2, 3})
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
     *     @OA\Response(response="400", description="no body or item_ids missing / no list"),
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
     *     summary="report sold items (cashpoint), stored in the sales log",
     *     description="Sets the items to sold with the time of the report. Every report is stored in the sales log (see /backend/sales/log) with each reported id, also unknown, invalid and repeated ids. An item that is already sold keeps the time of its first report.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="cashpoint.secret of the configuration",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"item_ids"},
     *         @OA\Property(property="item_ids", type="array", @OA\Items(type="integer"), example={1, 2, 3})
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="item_ids", type="object",
     *                 @OA\Property(property="sold", type="integer", description="number of items set to sold"),
     *                 @OA\Property(property="already_sold", type="integer",
     *                     description="number of items that were sold before (sold time unchanged)"),
     *                 @OA\Property(property="unknown", type="integer", description="number of ids without an item"),
     *                 @OA\Property(property="invalid", type="integer", description="number of ids that are no positive number")
     *             ),
     *             @OA\Property(property="timestamp", type="integer", description="time of the sale, unix timestamp")
     *         )
     *     ),
     *     @OA\Response(response="400", description="no body or item_ids missing / no list"),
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

        if ($this->itemIdsNotAvailable($in)) {
            $this->logger->error('item_ids are not available');

            $response->getBody()->write(json_encode(['item_ids' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        if (isset($in['analog_items'])) {
            // former part of the interface (items without registration), not supported anymore
            $this->logger->warning('analog_items are not supported anymore and ignored');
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

            $out = ['item_ids' => ['sold' => 0, 'already_sold' => 0, 'unknown' => 0, 'invalid' => 0], 'timestamp' => $transferTime];

            foreach ($in['item_ids'] as $itemId) {
                $logEntry = new SaleReportItem();
                $logEntry->setReportedId(mb_substr(is_scalar($itemId) ? (string)$itemId : json_encode($itemId), 0, 32));

                if (v::intVal()->positive()->validate($itemId)) {
                    $item = ItemQuery::create()->findOneById($itemId);
                    if (!isset($item)) {
                        $this->logger->error("item (id:$itemId) should be sold (time:$transferTime) but was not found");
                        $logEntry->setResult(SaleReportItem::RESULT_UNKNOWN);
                        $out['item_ids']['unknown']++;
                    } elseif ($item->isSold()) {
                        // reported again (e.g. repeated request of the cashpoint): keep the time of the first report
                        $this->logger->warning("item (id:$itemId) was reported as sold again (time:$transferTime)");
                        $logEntry->setResult(SaleReportItem::RESULT_ALREADY_SOLD);
                        $out['item_ids']['already_sold']++;
                    } else {
                        $this->logger->info("item (id:$itemId) was sold (time:$transferTime)");
                        $item->setSold($transferTime);
                        $item->save($connection);
                        $logEntry->setResult(SaleReportItem::RESULT_SOLD);
                        $out['item_ids']['sold']++;
                    }
                    if (isset($item)) {
                        $logEntry->setItemId($item->getId());
                        $logEntry->setSellerId($item->getFkSellerId());
                        $logEntry->setItemName($item->getName());
                        $logEntry->setItemPrice($item->getPrice());
                    }
                } else {
                    $this->logger->error('submitted item id is not a positive number (' . $logEntry->getReportedId() . ')');
                    $logEntry->setResult(SaleReportItem::RESULT_INVALID);
                    $out['item_ids']['invalid']++;
                }

                $report->addSaleReportItem($logEntry);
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
        $validSecret = $this->config->get('cashpoint.secret');
        $submittedSecret = RouteContext::fromRequest($request)->getRoute()->getArgument('secret', 'null');
        $valid = v::equals($validSecret)->validate($submittedSecret);

        if (!$valid) {
            $this->logger->warning('invalid secret "' . $submittedSecret . '"');
        }

        return !$valid;
    }

    private function itemIdsNotAvailable($in): bool
    {
        return !v::key('item_ids', v::arrayType())->validate($in);
    }
}
