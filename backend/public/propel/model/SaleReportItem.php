<?php

use Base\SaleReportItem as BaseSaleReportItem;

/**
 * Sales log: an item id reported as sold by the cashpoint, with the result and a copy of the item at that time.
 */
class SaleReportItem extends BaseSaleReportItem
{
    /** item was set to sold */
    public const RESULT_SOLD = 'sold';
    /** item was already sold before: its sold time was not changed */
    public const RESULT_ALREADY_SOLD = 'already_sold';
    /** there is no item with this id */
    public const RESULT_UNKNOWN = 'unknown';
    /** reported id is no positive number */
    public const RESULT_INVALID = 'invalid';
    /** a donation was reported for an item that accepts none: the item was not sold */
    public const RESULT_DONATION_DENIED = 'donation_denied';
    /** the item is in a pending card payment of a cashpoint (SumUp) and not multi_sale: the item was not sold */
    public const RESULT_RESERVED = 'reserved';

    public function toFlatArray(): array
    {
        $array = array();
        $array['reported_id'] = $this->getReportedId();
        $array['result'] = $this->getResult();
        $array['item_id'] = $this->getItemId();
        $array['seller_id'] = $this->getSellerId();
        $array['item_name'] = $this->getItemName();
        $array['item_price'] = $this->getItemPrice();
        $array['donation'] = $this->getDonation();
        return $array;
    }
}
