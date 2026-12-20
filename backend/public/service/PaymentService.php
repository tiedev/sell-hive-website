<?php

use Propel\Runtime\Propel;
use Psr\Log\LoggerInterface as Logger;

/**
 * Card payments of the cashpoints at their SumUp Solo (optional, see SumUpClient):
 *
 * 1. start(): the cashpoint sends the items; if all of them can be sold, they are reserved in a pending payment and
 *    the amount (prices and donations) goes to the Solo of the cashpoint.
 * 2. refresh(): the result comes from SumUp, by the webhook (return_url, only over HTTPS) or by asking SumUp when
 *    the cashpoint asks for the status; the webhook is not trusted, the transaction is always looked up at SumUp.
 * 3. successful: the items are sold (sales log with the cashpoint); failed: the reservation ends.
 */
class PaymentService
{
    /** a payment SumUp does not know after this time (seconds) was never started at the Solo (60 seconds to start) */
    public const EXPIRE_SECONDS = 120;
    /** SumUp is asked at most every this many seconds per payment */
    public const CHECK_INTERVAL_SECONDS = 2;

    private Logger $logger;
    private SumUpClient $sumUp;
    private SaleBookingService $booking;

    public function __construct(Logger $logger, SumUpClient $sumUp, SaleBookingService $booking)
    {
        $this->logger = $logger;
        $this->sumUp = $sumUp;
        $this->booking = $booking;
    }

    /**
     * Starts a card payment of the items ([{"id", "donation"?}, ...]) at the Solo of the cashpoint.
     *
     * @return array{status: int, body: array} HTTP status and answer for the cashpoint
     */
    public function start(Cashpoint $cashpoint, array $items, ?string $returnUrl): array
    {
        if (!$this->sumUp->isConfigured()) {
            return ['status' => 409, 'body' => ['sumup' => 'not_configured']];
        }
        $readerId = $cashpoint->getSumupReaderId();
        if ($readerId === null || $readerId === '') {
            return ['status' => 409, 'body' => ['sumup' => 'no_reader']];
        }
        $entries = SaleBookingService::entriesOf($items);
        if (count($entries) === 0) {
            return ['status' => 400, 'body' => ['items' => 'empty']];
        }

        // check and reserve together, so two cashpoints never reserve the same item
        $payment = $this->booking->locked(function () use ($cashpoint, $readerId, $entries) {
            $checked = $this->booking->check($entries);
            $refused = array_filter($checked, fn($c) => $c['result'] !== SaleReportItem::RESULT_SOLD);
            if (count($refused) > 0) {
                return array_map(fn($c) => ['id' => $c['entry']['reported'], 'result' => $c['result']], $checked);
            }

            $payment = new Payment();
            $payment->setFkCashpointId($cashpoint->getId());
            $payment->setSumupReaderId($readerId);
            $payment->setStatus(Payment::STATUS_PENDING);
            $amount = 0;
            $donation = 0;
            foreach ($checked as $c) {
                $paymentItem = new PaymentItem();
                $paymentItem->setFkItemId($c['item']->getId());
                $paymentItem->setDonation((int)$c['entry']['donation']);
                $payment->addPaymentItem($paymentItem);
                $amount += $c['item']->getPrice() + (int)$c['entry']['donation'];
                $donation += (int)$c['entry']['donation'];
            }
            $payment->setAmount($amount);
            $payment->setDonation($donation);
            $payment->save();
            return $payment;
        });
        if (is_array($payment)) {
            $this->logger->info('card payment of cashpoint ' . $cashpoint->getId() . ' refused: ' . json_encode($payment));
            return ['status' => 409, 'body' => ['items' => $payment]];
        }

        $count = count($entries);
        $description = 'Flohmarkt: ' . $count . ($count === 1 ? ' Spiel' : ' Spiele') . ' (' . $cashpoint->getName() . ')';
        try {
            $clientTransactionId = $this->sumUp->checkout($readerId, $payment->getAmount(), $description,
                'sellhive-payment-' . $payment->getId(), $returnUrl);
        } catch (SumUpException $e) {
            $payment->setStatus(Payment::STATUS_ERROR);
            $payment->setFailureReason(mb_substr($e->getErrorCode() . ': ' . $e->getMessage(), 0, 255));
            $payment->save();
            $this->logger->warning('card payment ' . $payment->getId() . ' not accepted by SumUp: ' . $e->getErrorCode());
            return ['status' => 502, 'body' => [
                'sumup' => strtolower($e->getErrorCode()),
                'detail' => $e->getMessage(),
                'payment' => $payment->toFlatArray(),
            ]];
        }
        $payment->setClientTransactionId($clientTransactionId);
        $payment->save();
        $this->logger->info('card payment ' . $payment->getId() . ' of cashpoint ' . $cashpoint->getId()
            . ' started: ' . $payment->getAmount() . ' cent');

        return ['status' => 201, 'body' => $payment->toFlatArray()];
    }

    /** the payment with the result of SumUp, if it is still pending (at most every CHECK_INTERVAL_SECONDS unless forced) */
    public function refresh(Payment $payment, bool $force = false): Payment
    {
        if (!$payment->isPending() || $payment->getClientTransactionId() === null) {
            return $payment;
        }
        $checkedAt = $payment->getCheckedAt();
        if (!$force && $checkedAt !== null && time() - $checkedAt->getTimestamp() < self::CHECK_INTERVAL_SECONDS) {
            return $payment;
        }

        try {
            $transaction = $this->sumUp->findTransaction($payment->getClientTransactionId());
        } catch (SumUpException $e) {
            $this->logger->warning('status of card payment ' . $payment->getId() . ' unknown: ' . $e->getErrorCode());
            return $payment;
        }
        $payment->setCheckedAt(time());
        $payment->save();

        $status = is_array($transaction) ? strtoupper((string)($transaction['status'] ?? '')) : null;
        $age = time() - $payment->getCreatedAt()->getTimestamp();
        if ($status === 'SUCCESSFUL') {
            $this->complete($payment, $transaction);
        } elseif ($status === 'FAILED' || $status === 'CANCELLED') {
            $this->fail($payment, $status === 'CANCELLED' ? 'cancelled' : 'failed at SumUp');
        } elseif ($transaction === null && $age > self::EXPIRE_SECONDS) {
            $this->fail($payment, 'not started at the terminal');
        }
        return PaymentQuery::create()->findPk($payment->getId());
    }

    /** cancels the payment at the Solo; the result (failed) comes like every result from SumUp */
    public function cancel(Payment $payment): Payment
    {
        if ($payment->isPending()) {
            $this->sumUp->terminate($payment->getSumupReaderId());
            $this->logger->info('card payment ' . $payment->getId() . ' cancelled by the cashpoint');
        }
        return $this->refresh($payment, true);
    }

    /** webhook of SumUp (solo.transaction.updated): only a hint, the result is looked up at SumUp */
    public function webhook(mixed $body): void
    {
        $clientTransactionId = is_array($body) ? ($body['payload']['client_transaction_id'] ?? null) : null;
        if (!is_string($clientTransactionId) || $clientTransactionId === '') {
            $this->logger->warning('SumUp webhook without client_transaction_id');
            return;
        }
        $payment = PaymentQuery::create()->findOneByClientTransactionId($clientTransactionId);
        if ($payment === null) {
            $this->logger->warning('SumUp webhook for an unknown transaction');
            return;
        }
        $this->logger->info('SumUp webhook for card payment ' . $payment->getId());
        $this->refresh($payment, true);
    }

    /** counters of the booking of a successful payment (results of its sales log entries), null otherwise */
    public static function saleOf(Payment $payment): ?array
    {
        if ($payment->getFkSaleReportId() === null) {
            return null;
        }
        $counts = ['sold' => 0, 'already_sold' => 0, 'reserved' => 0, 'unknown' => 0, 'invalid' => 0, 'donation_denied' => 0];
        foreach (SaleReportItemQuery::create()->filterByFkSaleReportId($payment->getFkSaleReportId())->find() as $entry) {
            $counts[$entry->getResult()] = ($counts[$entry->getResult()] ?? 0) + 1;
        }
        return $counts;
    }

    /** paid: sells the items (once, also if the webhook and the cashpoint ask at the same time) */
    private function complete(Payment $payment, array $transaction): void
    {
        $this->booking->locked(function () use ($payment, $transaction) {
            $connection = Propel::getWriteConnection(Map\PaymentTableMap::DATABASE_NAME);
            $connection->beginTransaction();
            try {
                $current = PaymentQuery::create()->findPk($payment->getId(), $connection);
                $current->reload(false, $connection);
                if (!$current->isPending()) {
                    $connection->commit();
                    return;
                }
                $entries = array();
                foreach ($current->getPaymentItems(null, $connection) as $item) {
                    $entries[] = ['reported' => $item->getFkItemId(), 'id' => $item->getFkItemId(), 'donation' => $item->getDonation()];
                }
                $result = $this->booking->bookIn($connection, $entries, $current->getFkCashpointId(), null, $current->getId());
                $current->setStatus(Payment::STATUS_SUCCESSFUL);
                $current->setTransactionCode(mb_substr((string)($transaction['transaction_code'] ?? ''), 0, 32) ?: null);
                $current->setFkSaleReportId($result['report']->getId());
                $current->save($connection);
                $connection->commit();
                if ($result['out']['items']['sold'] !== count($entries)) {
                    // only if the reservation had expired: paid, but not every item could be sold
                    $this->logger->error('card payment ' . $current->getId() . ' paid, but not all items sold: '
                        . json_encode($result['out']['items']));
                } else {
                    $this->logger->info('card payment ' . $current->getId() . ' successful, items sold');
                }
            } catch (Throwable $e) {
                $connection->rollBack();
                throw $e;
            }
        });
    }

    private function fail(Payment $payment, string $reason): void
    {
        $this->booking->locked(function () use ($payment, $reason) {
            $current = PaymentQuery::create()->findPk($payment->getId());
            $current->reload();
            if (!$current->isPending()) {
                return;
            }
            $current->setStatus(Payment::STATUS_FAILED);
            $current->setFailureReason($reason);
            $current->save();
            $this->logger->info('card payment ' . $current->getId() . ' failed: ' . $reason);
        });
    }
}
