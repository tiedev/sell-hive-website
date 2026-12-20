<?php

use Base\Payment as BasePayment;

/**
 * Card payment of a cashpoint at its SumUp Solo (see PaymentService).
 */
class Payment extends BasePayment
{
    /** waiting for the result of SumUp, the items are reserved */
    public const STATUS_PENDING = 'pending';
    /** paid, the items are sold (fk_sale_report_id) */
    public const STATUS_SUCCESSFUL = 'successful';
    /** declined, cancelled or timed out at SumUp */
    public const STATUS_FAILED = 'failed';
    /** SumUp did not accept the checkout (e.g. reader offline or busy) */
    public const STATUS_ERROR = 'error';

    public function isPending(): bool
    {
        return $this->getStatus() === self::STATUS_PENDING;
    }

    /** for the cashpoint and the admin; sale: counters of the booking when successful */
    public function toFlatArray(?array $sale = null): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['status'] = $this->getStatus();
        $array['amount'] = $this->getAmount();
        $array['donation'] = $this->getDonation();
        $array['failure_reason'] = $this->getFailureReason();
        $array['transaction_code'] = $this->getTransactionCode();
        $array['created_at'] = $this->getCreatedAt('c');
        $array['items'] = array();
        foreach ($this->getPaymentItems() as $item) {
            $array['items'][] = ['id' => $item->getFkItemId(), 'donation' => $item->getDonation()];
        }
        if ($sale !== null) {
            $array['sale'] = $sale;
        }
        return $array;
    }
}
