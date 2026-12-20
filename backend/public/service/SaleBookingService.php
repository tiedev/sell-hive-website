<?php

use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;

/**
 * Sale of reported items, for cash (CashpointController::confirmSold) and card payments (PaymentService): every
 * report is stored in the sales log with every reported entry and its result.
 *
 * Results (in this order): invalid (id no positive number or donation no number >= 0), unknown (no item),
 * donation_denied (donation for an item that accepts none), already_sold (sold before, not multi_sale), reserved
 * (in a pending card payment of a cashpoint, not multi_sale), sold.
 *
 * A cashpoint can give each sale its own id (client_sale_id): a sale reported again with the same id (e.g. the
 * answer got lost and the cashpoint repeats the request) is not booked again, the answer is the one of the first
 * report (repeated = true).
 */
class SaleBookingService
{
    /** a pending card payment reserves its items at most this long (seconds), see PaymentService */
    public const RESERVATION_SECONDS = 300;

    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    /**
     * entries from the items of a request: [{"id": 4, "donation": 150}, ...]; an entry that is no object keeps
     * its value as reported id and is invalid
     *
     * @return list<array{reported: mixed, id: mixed, donation: mixed}>
     */
    public static function entriesOf(array $items): array
    {
        $entries = array();
        foreach ($items as $entry) {
            $entries[] = is_array($entry)
                ? ['reported' => $entry['id'] ?? $entry, 'id' => $entry['id'] ?? null, 'donation' => $entry['donation'] ?? 0]
                : ['reported' => $entry, 'id' => null, 'donation' => 0];
        }
        return $entries;
    }

    /**
     * The result each entry would have now, without selling (check before a card payment). An item reported more
     * than once in the entries counts as already sold from its second entry on, unless it is multi_sale.
     *
     * @param int|null $ownPayment items reserved by this payment are not reserved for it
     * @return list<array{entry: array, result: string, item: ?Item}>
     */
    public function check(array $entries, ?int $ownPayment = null): array
    {
        $out = array();
        $seen = array();
        foreach ($entries as $entry) {
            [$result, $item] = $this->resultOf($entry, $ownPayment);
            if ($result === SaleReportItem::RESULT_SOLD && !$item->canBeSoldAgain()) {
                if (isset($seen[$item->getId()])) {
                    $result = SaleReportItem::RESULT_ALREADY_SOLD;
                }
                $seen[$item->getId()] = true;
            }
            $out[] = ['entry' => $entry, 'result' => $result, 'item' => $item];
        }
        return $out;
    }

    /**
     * Sells the entries and stores the report in the sales log (all or nothing).
     *
     * @param int|null $ownPayment the card payment that is booked: its own reservations do not count
     * @param string|null $clientSaleId id of the sale given by the cashpoint: if the cashpoint reported it before,
     *                                  nothing is booked and out is the one of that report (repeated = true)
     * @param int|null $soldAt time of the sale at the cashpoint (unix timestamp), null: now
     * @return array{report: SaleReport, out: array} out: counters per result, result of each entry, sum of the
     *                                                accepted donations, time
     */
    public function book(array $entries, ?int $cashpointId, ?string $clientIp, ?int $ownPayment = null,
                         ?string $clientSaleId = null, ?int $soldAt = null): array
    {
        return $this->locked(function () use ($entries, $cashpointId, $clientIp, $ownPayment, $clientSaleId, $soldAt) {
            if ($clientSaleId !== null && $cashpointId !== null) {
                $former = SaleReportQuery::create()
                    ->filterByFkCashpointId($cashpointId)
                    ->filterByClientSaleId($clientSaleId)
                    ->findOne();
                if ($former !== null) {
                    $this->logger->warning("sale $clientSaleId of cashpoint $cashpointId was reported again: not booked again");
                    return ['report' => $former, 'out' => self::outOf($former) + ['repeated' => true]];
                }
            }
            $connection = Propel::getWriteConnection(Map\SaleReportTableMap::DATABASE_NAME);
            $connection->beginTransaction();
            try {
                $result = $this->bookIn($connection, $entries, $cashpointId, $clientIp, $ownPayment, $clientSaleId, $soldAt);
                $connection->commit();
                return $result;
            } catch (Throwable $exception) {
                $connection->rollBack();
                throw $exception;
            }
        });
    }

    /**
     * runs $work while holding the lock of the sales (database lock of the connection): sales and reservations of
     * parallel requests (cashpoints, webhook) never see each other half done; nested calls are allowed
     */
    public function locked(callable $work): mixed
    {
        $connection = Propel::getWriteConnection(Map\SaleReportTableMap::DATABASE_NAME);
        $acquired = $connection->query("SELECT GET_LOCK('sellhive_sale', 10)")->fetchColumn();
        if ((int)$acquired !== 1) {
            throw new RuntimeException('lock of the sales not acquired within 10 seconds');
        }
        try {
            return $work();
        } finally {
            $connection->query("SELECT RELEASE_LOCK('sellhive_sale')");
        }
    }

    /** book() within a transaction of the caller */
    public function bookIn(ConnectionInterface $connection, array $entries, ?int $cashpointId, ?string $clientIp,
                           ?int $ownPayment = null, ?string $clientSaleId = null, ?int $soldAt = null): array
    {
        $report = new SaleReport();
        $report->setClientIp($clientIp);
        $report->setFkCashpointId($cashpointId);
        $report->setClientSaleId($clientSaleId);
        $report->setSoldAt($soldAt);
        $report->save($connection);

        // time of the sale at the cashpoint, otherwise of the report (created_at, set by timestampable), is the sold
        // time of the items
        $transferTime = $soldAt ?? $report->getCreatedAt()->getTimestamp();

        $out = self::emptyOut($transferTime);

        foreach ($entries as $entry) {
            $logEntry = new SaleReportItem();
            $reported = $entry['reported'];
            $logEntry->setReportedId(mb_substr(is_scalar($reported) ? (string)$reported : json_encode($reported), 0, 32));
            // added (and so linked to the report) before an item_sale referencing it may save it
            $report->addSaleReportItem($logEntry);

            [$result, $item] = $this->resultOf($entry, $ownPayment, $connection);
            if ($result !== SaleReportItem::RESULT_INVALID) {
                $logEntry->setDonation((int)$entry['donation']);
            }
            if ($item !== null) {
                $logEntry->setItemId($item->getId());
                $logEntry->setSellerId($item->getFkSellerId());
                $logEntry->setItemName($item->getName());
                $logEntry->setItemPrice($item->getPrice());
            }
            $logEntry->setResult($result);
            $out['items'][$result]++;
            $out['results'][] = ['id' => $reported, 'item_id' => $item?->getId(), 'result' => $result];

            $itemId = $item?->getId();
            $donation = (int)$entry['donation'];
            switch ($result) {
                case SaleReportItem::RESULT_INVALID:
                    $this->logger->error('submitted item id is not a positive number or donation is no number >= 0 ('
                        . json_encode($reported) . ', donation: ' . json_encode($entry['donation']) . ')');
                    break;
                case SaleReportItem::RESULT_UNKNOWN:
                    $this->logger->error('item (id:' . json_encode($entry['id']) . ") should be sold (time:$transferTime) but was not found");
                    break;
                case SaleReportItem::RESULT_DONATION_DENIED:
                    // not sold, so the cashpoint notices it and can report the sale again without donation
                    $this->logger->error("item (id:$itemId) accepts no donation, but $donation cent were reported (time:$transferTime)");
                    break;
                case SaleReportItem::RESULT_ALREADY_SOLD:
                    // reported again (e.g. repeated request of the cashpoint): keep the time of the first report
                    $this->logger->warning("item (id:$itemId) was reported as sold again (time:$transferTime)");
                    break;
                case SaleReportItem::RESULT_RESERVED:
                    $this->logger->warning("item (id:$itemId) is reserved by a pending card payment (time:$transferTime)");
                    break;
                default:
                    $this->logger->info("item (id:$itemId) was sold (time:$transferTime, donation: $donation)");
                    if (!$item->isSold()) {
                        // time of the first sale, every sale is an item_sale
                        $item->setSold($transferTime);
                    }
                    $sale = new ItemSale();
                    $sale->setPrice($item->getPrice());
                    $sale->setDonation($donation);
                    $sale->setSaleReportItem($logEntry);
                    $item->addItemSale($sale);
                    $item->save($connection);
                    $out['donation'] += $donation;
            }
        }

        $report->save($connection);

        return ['report' => $report, 'out' => $out];
    }

    /** answer of a sale without entries yet */
    private static function emptyOut(int $timestamp): array
    {
        return [
            'items' => ['sold' => 0, 'already_sold' => 0, 'reserved' => 0, 'unknown' => 0, 'invalid' => 0, 'donation_denied' => 0],
            'results' => [],
            'donation' => 0,
            'timestamp' => $timestamp,
        ];
    }

    /** the answer of a stored report, as book() gave it (the reported ids as stored, i.e. as text) */
    public static function outOf(SaleReport $report): array
    {
        return self::outOfEntries($report->getSaleReportItems(), self::timeOf($report));
    }

    /** sold time of the items of a report: time of the sale at the cashpoint if reported, otherwise of the report */
    public static function timeOf(SaleReport $report): int
    {
        return $report->getSoldAt() !== null ? $report->getSoldAt()->getTimestamp() : $report->getCreatedAt()->getTimestamp();
    }

    /** @param iterable<SaleReportItem> $entries */
    public static function outOfEntries(iterable $entries, int $timestamp): array
    {
        $out = self::emptyOut($timestamp);
        foreach ($entries as $entry) {
            $result = $entry->getResult();
            $out['items'][$result] = ($out['items'][$result] ?? 0) + 1;
            $out['results'][] = ['id' => $entry->getReportedId(), 'item_id' => $entry->getItemId(), 'result' => $result];
            if ($result === SaleReportItem::RESULT_SOLD) {
                $out['donation'] += $entry->getDonation();
            }
        }
        return $out;
    }

    /** @return array{0: string, 1: ?Item} result and item (null if invalid or unknown) */
    private function resultOf(array $entry, ?int $ownPayment, ?ConnectionInterface $connection = null): array
    {
        $itemId = $entry['id'];
        $donation = $entry['donation'];
        if (!v::intVal()->positive()->validate($itemId) || !v::intVal()->min(0)->validate($donation)) {
            return [SaleReportItem::RESULT_INVALID, null];
        }
        $item = ItemQuery::create()->findOneById($itemId, $connection);
        if ($item === null) {
            return [SaleReportItem::RESULT_UNKNOWN, null];
        }
        if ((int)$donation > 0 && !$item->acceptsDonation()) {
            return [SaleReportItem::RESULT_DONATION_DENIED, $item];
        }
        if ($item->isSold() && !$item->canBeSoldAgain()) {
            return [SaleReportItem::RESULT_ALREADY_SOLD, $item];
        }
        if (!$item->canBeSoldAgain() && $this->isReserved($item->getId(), $ownPayment, $connection)) {
            return [SaleReportItem::RESULT_RESERVED, $item];
        }
        return [SaleReportItem::RESULT_SOLD, $item];
    }

    /** the item is in a pending card payment (not older than RESERVATION_SECONDS) other than $ownPayment */
    public function isReserved(int $itemId, ?int $ownPayment, ?ConnectionInterface $connection = null): bool
    {
        $query = PaymentItemQuery::create()
            ->filterByFkItemId($itemId)
            ->usePaymentQuery()
                ->filterByStatus(Payment::STATUS_PENDING)
                ->filterByCreatedAt(time() - self::RESERVATION_SECONDS, Criteria::GREATER_EQUAL)
            ->endUse();
        if ($ownPayment !== null) {
            $query->filterByFkPaymentId($ownPayment, Criteria::NOT_EQUAL);
        }
        return $query->exists($connection);
    }
}
