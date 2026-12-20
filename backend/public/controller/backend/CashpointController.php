<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Slim\Routing\RouteContext;

class CashpointController
{
    /** id of a sale given by the cashpoint (client_sale_id), e.g. a UUID */
    public const CLIENT_SALE_ID_PATTERN = '/^[A-Za-z0-9_-]{8,64}\z/';
    /** sold_at, transfered_at: a sale / acceptance while offline may be reported this late (seconds) */
    public const TIME_MAX_AGE = 30 * 24 * 3600;
    /** sold_at, transfered_at: tolerance for a clock of the cashpoint that is ahead (seconds) */
    public const TIME_MAX_AHEAD = 600;

    /** a time reported by the cashpoint (sold_at, transfered_at): unix timestamp, not too old, not ahead */
    public static function isTimeOfTheCashpoint(mixed $time, ?int $now = null): bool
    {
        $now ??= time();
        return is_int($time) && $time >= $now - self::TIME_MAX_AGE && $time <= $now + self::TIME_MAX_AHEAD;
    }

    private Logger $logger;
    private SaleBookingService $booking;
    private PaymentService $payments;
    /** cashpoint of the secret of the request (see secretIsInvalid) */
    private Cashpoint $cashpoint;

    public function __construct(Logger $logger, SaleBookingService $booking, PaymentService $payments, private SumUpClient $sumUp)
    {
        $this->booking = $booking;
        $this->payments = $payments;
        $this->logger = $logger;
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/export/sellers/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="all sellers (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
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
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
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
     *     description="Sets the items to transfered (handed over by the seller at the acceptance). An item that is already transfered keeps the time of its first report, so reporting it again is harmless (e.g. the answer got lost, or the cashpoint sends its acceptances made while offline).",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"item_ids"},
     *         @OA\Property(property="item_ids", type="array", @OA\Items(type="integer"), example={1, 2, 3}, description="ids of registered items, may be empty"),
     *         @OA\Property(property="transfered_at", type="integer", example=1797793236,
     *             description="optional: time of the acceptance at the cashpoint (unix timestamp), for acceptances made while offline; at most 30 days ago and 10 minutes ahead")
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="item_ids", type="object",
     *                 @OA\Property(property="transfered", type="integer", description="number of items set to transfered"),
     *                 @OA\Property(property="already_transfered", type="integer", description="number of items that were transfered before (time unchanged)"),
     *                 @OA\Property(property="unknown", type="integer", description="number of ids without an item"),
     *                 @OA\Property(property="invalid", type="integer", description="number of ids that are no positive number")
     *             ),
     *             @OA\Property(property="results", type="array", description="result of each id, in the order of the request",
     *                 @OA\Items(
     *                     @OA\Property(property="id", description="id as reported", example=4),
     *                     @OA\Property(property="result", type="string", enum={"transfered", "already_transfered", "unknown", "invalid"})
     *                 )
     *             ),
     *             @OA\Property(property="timestamp", type="integer", description="time of the transfer, unix timestamp")
     *         )
     *     ),
     *     @OA\Response(response="400", description="no or no parsable body (answer body = missing), or item_ids missing or no list (answer item_ids = missing), transfered_at invalid (answer transfered_at = invalid)"),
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

        $transferedAt = $in['transfered_at'] ?? null;
        if ($transferedAt !== null && !self::isTimeOfTheCashpoint($transferedAt)) {
            $this->logger->error('transfered_at is invalid: ' . json_encode($transferedAt));
            return $this->json($response, ['transfered_at' => 'invalid'], 400);
        }

        $transferTime = $transferedAt ?? time();
        $out = [
            'item_ids' => ['transfered' => 0, 'already_transfered' => 0, 'unknown' => 0, 'invalid' => 0],
            'results' => [],
            'timestamp' => $transferTime,
        ];
        foreach ($in['item_ids'] as $itemId) {
            if (!v::intVal()->positive()->validate($itemId)) {
                $this->logger->error('submitted item id is not a positive number (' . json_encode($itemId) . ')');
                $result = 'invalid';
            } else {
                $item = ItemQuery::create()->findOneById($itemId);
                if ($item === null) {
                    $this->logger->error("item (id:$itemId) should be transfered (time:$transferTime) but was not found");
                    $result = 'unknown';
                } elseif ($item->isTransfered()) {
                    // reported again: keeps the time of the first report
                    $this->logger->info("item (id:$itemId) was already transfered");
                    $result = 'already_transfered';
                } else {
                    $this->logger->info("item (id:$itemId) was transfered (time:$transferTime)");
                    $item->setTransfered($transferTime);
                    $item->save();
                    $result = 'transfered';
                }
            }
            $out['item_ids'][$result]++;
            $out['results'][] = ['id' => $itemId, 'result' => $result];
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
     *     description="Sets the items to sold with the time of the report and stores every sale with price and donation. Every report is stored in the sales log (see /backend/sales/log) with each reported id, also unknown, invalid and repeated ids. The cashpoint is stored with the report. An item that is already sold keeps the time of its first sale; it is sold again only if it is marked as multi_sale (see the items export), otherwise it is counted as already_sold. A donation is accepted only for items marked with donation; for other items the entry is not sold and counted as donation_denied, so the cashpoint can report it again without donation.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, description="an item id may occur more than once (multi_sale)", @OA\JsonContent(required={"items"},
     *         @OA\Property(property="items", type="array", description="sold items, each with its id and an optional donation; may be empty",
     *             @OA\Items(required={"id"},
     *                 @OA\Property(property="id", type="integer", example=4),
     *                 @OA\Property(property="donation", type="integer", minimum=0, default=0, example=150, description="cent, in addition to the price; optional, default 0 (no donation)")
     *             )
     *         ),
     *         @OA\Property(property="client_sale_id", type="string", pattern="^[A-Za-z0-9_-]{8,64}$", example="3f2c9a6e-1b7d-4e0a-9c55-8d2f61a0b4e7",
     *             description="optional: id of the sale given by the cashpoint (e.g. a UUID). A sale reported again with the same id is not booked again, the answer is the one of the first report with repeated = true (e.g. the answer got lost and the cashpoint repeats the request, or it sends its sales made while offline)"),
     *         @OA\Property(property="sold_at", type="integer", example=1797793236,
     *             description="optional: time of the sale at the cashpoint (unix timestamp), for sales made while offline; at most 30 days ago and 10 minutes ahead. Stored as sold time of the items, the sales log shows it besides the time of the report")
     *     )),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="items", type="object", description="number of entries per result",
     *                 @OA\Property(property="sold", type="integer", description="number of sales (a multi_sale item can be sold more than once)"),
     *                 @OA\Property(property="already_sold", type="integer",
     *                     description="number of entries for items that were sold before and are not marked as multi_sale (not sold again)"),
     *                 @OA\Property(property="reserved", type="integer", description="number of entries for items in a pending card payment of a cashpoint, not marked as multi_sale (not sold)"),
     *                 @OA\Property(property="unknown", type="integer", description="number of ids without an item"),
     *                 @OA\Property(property="invalid", type="integer", description="number of entries with an id that is no positive number or a donation that is no number >= 0"),
     *                 @OA\Property(property="donation_denied", type="integer", description="number of entries with a donation for an item that accepts none (not sold)")
     *             ),
     *             @OA\Property(property="results", type="array", description="result of each entry, in the order of the request",
     *                 @OA\Items(
     *                     @OA\Property(property="id", description="id as reported (as text if repeated)", example=4),
     *                     @OA\Property(property="item_id", type="integer", nullable=true, description="the item, null if invalid or unknown"),
     *                     @OA\Property(property="result", type="string", enum={"sold", "already_sold", "reserved", "unknown", "invalid", "donation_denied"})
     *                 )
     *             ),
     *             @OA\Property(property="timestamp", type="integer", description="time of the sale, unix timestamp"),
     *             @OA\Property(property="donation", type="integer", description="cent, sum of the accepted donations"),
     *             @OA\Property(property="repeated", type="boolean", description="only present (true) if the sale was reported before with the same client_sale_id: nothing was booked now, the answer is the one of the first report")
     *         )
     *     ),
     *     @OA\Response(response="400", description="no or no parsable body (answer body = missing), items missing or no list (answer items = missing), client_sale_id or sold_at invalid (answer client_sale_id / sold_at = invalid)"),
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

        if (!v::key('items', v::arrayType())->validate($in)) {
            $this->logger->error('items are not available');

            $response->getBody()->write(json_encode(['items' => 'missing'], JSON_PRETTY_PRINT));

            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(400);
        }

        $clientSaleId = $in['client_sale_id'] ?? null;
        if ($clientSaleId !== null && !(is_string($clientSaleId) && preg_match(self::CLIENT_SALE_ID_PATTERN, $clientSaleId))) {
            $this->logger->error('client_sale_id is invalid');
            return $this->json($response, ['client_sale_id' => 'invalid'], 400);
        }
        $soldAt = $in['sold_at'] ?? null;
        if ($soldAt !== null && !self::isTimeOfTheCashpoint($soldAt)) {
            $this->logger->error('sold_at is invalid: ' . json_encode($soldAt));
            return $this->json($response, ['sold_at' => 'invalid'], 400);
        }

        // sales log: every report with every reported entry and the cashpoint
        $out = $this->booking->book(SaleBookingService::entriesOf($in['items']), $this->cashpoint->getId(),
            $request->getServerParams()['REMOTE_ADDR'] ?? null, null, $clientSaleId, $soldAt)['out'];

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/self/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="the cashpoint of the secret and whether it can take card payments (cashpoint)",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
     *         @OA\Schema(type="string")),
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="cashpoint", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="name", type="string")
     *             ),
     *             @OA\Property(property="card_payment", type="boolean", description="SumUp is set up (page Einstellungen) and a SumUp Solo is assigned to the cashpoint (page Kassen)")
     *         )
     *     ),
     *     @OA\Response(response="403", description="invalid secret")
     * )
     */
    public function self(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:self(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $out = [
            'cashpoint' => ['id' => $this->cashpoint->getId(), 'name' => $this->cashpoint->getName()],
            'card_payment' => (string)$this->cashpoint->getSumupReaderId() !== '' && $this->sumUp->isConfigured(),
        ];

        return $this->json($response, $out, 200);
    }

    /**
     * @OA\Post(
     *     path="/backend/cashpoint/payment/{secret}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="start a card payment at the SumUp Solo of the cashpoint (cashpoint)",
     *     description="Checks the items like a sale (see confirm/sold): only if every item can be sold, they are reserved for this payment (other cashpoints get result reserved for them, except multi_sale items) and the amount (prices and donations) is sent to the SumUp Solo assigned to the cashpoint on the page Kassen. The answer comes at once; the cashpoint asks for the result with GET /backend/cashpoint/payment/{secret}/{id} (about every 2 seconds) until the status is no longer pending. When SumUp reports the payment as successful, the items are sold (sales log with the cashpoint). A payment SumUp does not know after 2 minutes (not started at the Solo) fails; a reservation ends after 5 minutes at the latest.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)",
     *         @OA\Schema(type="string")),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"items"},
     *         @OA\Property(property="items", type="array", description="items to pay, each with its id and an optional donation; an item id may occur more than once (multi_sale)",
     *             @OA\Items(required={"id"},
     *                 @OA\Property(property="id", type="integer", example=4),
     *                 @OA\Property(property="donation", type="integer", minimum=0, default=0, example=150, description="cent, in addition to the price; optional")
     *             )
     *         )
     *     )),
     *     @OA\Response(response="201", description="started, waiting for the card at the Solo", @OA\JsonContent(ref="#/components/schemas/Payment")),
     *     @OA\Response(response="400", description="no or no parsable body (body = missing), items missing or no list (items = missing) or empty (items = empty)"),
     *     @OA\Response(response="403", description="invalid secret"),
     *     @OA\Response(response="409", description="not every item can be sold: items = list of {id, result} with result sold for the sellable ones (results as in confirm/sold); or no card payment possible: sumup = not_configured (page Einstellungen) or no_reader (no Solo assigned on the page Kassen)",
     *         @OA\JsonContent(
     *             @OA\Property(property="items", type="array", @OA\Items(
     *                 @OA\Property(property="id", description="id as sent"),
     *                 @OA\Property(property="result", type="string", enum={"sold", "already_sold", "reserved", "unknown", "invalid", "donation_denied"})
     *             )),
     *             @OA\Property(property="sumup", type="string", enum={"not_configured", "no_reader"})
     *         )
     *     ),
     *     @OA\Response(response="502", description="SumUp did not accept the payment (the reservation ends): sumup = error code of SumUp in lower case, e.g. reader_offline, reader_busy (a payment was started at the Solo within the last minute), unreachable; detail = text of SumUp",
     *         @OA\JsonContent(
     *             @OA\Property(property="sumup", type="string", example="reader_offline"),
     *             @OA\Property(property="detail", type="string"),
     *             @OA\Property(property="payment", ref="#/components/schemas/Payment")
     *         )
     *     )
     * )
     */
    public function startPayment(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:startPayment(...) ===');

        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        if (!is_array($in)) {
            return $this->json($response, ['body' => 'missing'], 400);
        }
        $this->logger->debug('input', $in);
        if (!v::key('items', v::arrayType())->validate($in)) {
            return $this->json($response, ['items' => 'missing'], 400);
        }

        $result = $this->payments->start($this->cashpoint, $in['items'], $this->webhookUrl($request));

        return $this->json($response, $result['body'], $result['status']);
    }

    /**
     * @OA\Get(
     *     path="/backend/cashpoint/payment/{secret}/{id}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="status of a card payment of the cashpoint (cashpoint)",
     *     description="While the payment is pending, the backend asks SumUp for the result (at most every 2 seconds). Status successful: the items are sold, sale has the counters of the booking (all sold, unless the reservation had expired).",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/Payment")),
     *     @OA\Response(response="403", description="invalid secret"),
     *     @OA\Response(response="404", description="no payment of this cashpoint with this id")
     * )
     */
    public function paymentStatus(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:paymentStatus(...) ===');

        $payment = $this->paymentOfRequest($request, $response);
        if ($payment instanceof Response) {
            return $payment;
        }
        $payment = $this->payments->refresh($payment);

        return $this->json($response, $payment->toFlatArray(PaymentService::saleOf($payment)), 200);
    }

    /**
     * @OA\Delete(
     *     path="/backend/cashpoint/payment/{secret}/{id}",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="cancel a pending card payment at the SumUp Solo (cashpoint)",
     *     description="Possible only while the Solo waits for the card or the PIN. SumUp does not confirm the cancellation: the payment becomes failed when SumUp reports it, the cashpoint keeps asking for the status as usual.",
     *     @OA\Parameter(name="secret", in="path", required=true, description="secret of a cashpoint (page Kassen)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response="202", description="cancellation sent to the Solo (or payment no longer pending)", @OA\JsonContent(ref="#/components/schemas/Payment")),
     *     @OA\Response(response="403", description="invalid secret"),
     *     @OA\Response(response="404", description="no payment of this cashpoint with this id"),
     *     @OA\Response(response="502", description="SumUp did not accept the cancellation, e.g. sumup = reader_offline")
     * )
     */
    public function cancelPayment(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:cancelPayment(...) ===');

        $payment = $this->paymentOfRequest($request, $response);
        if ($payment instanceof Response) {
            return $payment;
        }
        try {
            $payment = $this->payments->cancel($payment);
        } catch (SumUpException $e) {
            return $this->json($response, ['sumup' => strtolower($e->getErrorCode()), 'detail' => $e->getMessage()], 502);
        }

        return $this->json($response, $payment->toFlatArray(PaymentService::saleOf($payment)), 202);
    }

    /**
     * @OA\Post(
     *     path="/backend/sumup/webhook",
     *     tags={"cashpoint"},
     *     security={},
     *     summary="result of a card payment from SumUp (return_url of the checkout, only over HTTPS)",
     *     description="Body solo.transaction.updated of the SumUp Cloud API. Only a hint: the result is looked up at SumUp with the client_transaction_id.",
     *     @OA\Response(response="200", description="received")
     * )
     */
    public function sumUpWebhook(Request $request, Response $response): Response
    {
        $this->logger->debug('=== CashpointController:sumUpWebhook(...) ===');

        try {
            $this->payments->webhook($request->getParsedBody());
        } catch (SumUpException $e) {
            // SumUp may send it again; the cashpoint asks for the status anyway
            $this->logger->warning('SumUp webhook not processed: ' . $e->getErrorCode());
        }

        return $response->withStatus(200);
    }

    /** the payment of the path, if it belongs to the cashpoint of the secret; otherwise the answer (403 / 404) */
    private function paymentOfRequest(Request $request, Response $response): Payment|Response
    {
        if ($this->secretIsInvalid($request)) {
            return $response->withStatus(403);
        }
        $id = RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        $payment = PaymentQuery::create()->filterByFkCashpointId($this->cashpoint->getId())->findPk((int)$id);
        return $payment ?? $response->withStatus(404);
    }

    /** URL of the webhook for SumUp: only if the request came over HTTPS (SumUp calls only public HTTPS URLs) */
    private function webhookUrl(Request $request): ?string
    {
        if (!LoginTokenService::isHttps($request->getServerParams())) {
            return null;
        }
        $host = $request->getUri()->getHost();
        $port = $request->getUri()->getPort();
        return 'https://' . $host . ($port !== null && $port !== 443 ? ':' . $port : '')
            . RouteContext::fromRequest($request)->getBasePath() . '/backend/sumup/webhook';
    }

    private function json(Response $response, array $out, int $status): Response
    {
        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    /** the secret of the path is the secret of a cashpoint (page "Kassen"), then it is $this->cashpoint */
    private function secretIsInvalid(Request $request): bool
    {
        $submittedSecret = RouteContext::fromRequest($request)->getRoute()->getArgument('secret');
        $cashpoint = is_string($submittedSecret) && preg_match(SettingService::SECRET_PATTERN, $submittedSecret)
            ? CashpointQuery::create()->findOneBySecret($submittedSecret) : null;
        if ($cashpoint !== null && SettingService::secretMatches($cashpoint->getSecret(), $submittedSecret)) {
            $this->cashpoint = $cashpoint;
            return false;
        }

        $this->logger->warning('invalid secret');
        return true;
    }

    private function itemIdsNotAvailable($in): bool
    {
        return !v::key('item_ids', v::arrayType())->validate($in);
    }

}
