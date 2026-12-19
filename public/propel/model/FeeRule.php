<?php

use Base\FeeRule as BaseFeeRule;

/**
 * Fee rule for items: applies to prices over price_from (exclusive) up to price_to (inclusive, null = no limit)
 * and adds a fixed fee (cent) and / or a fee in percent of the price.
 * Type listing: fee for every item of a seller (Einstellgebühr), type sale: only for sold items (Verkaufsgebühr).
 */
class FeeRule extends BaseFeeRule
{
    public const TYPE_LISTING = 'listing';
    public const TYPE_SALE = 'sale';
    public const TYPES = [self::TYPE_LISTING, self::TYPE_SALE];

    /**
     * does this rule apply to an item with this price (in cent)?
     */
    public function appliesTo(int $price): bool
    {
        $priceTo = $this->getPriceTo();
        return $price > $this->getPriceFrom() && ($priceTo === null || $price <= $priceTo);
    }

    /**
     * fee of this rule for a price (in cent), not rounded
     */
    public function feeFor(int $price): float
    {
        return $this->getFixedFee() + $price * (float)$this->getPercentFee() / 100;
    }

    public function toFlatArray(): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['type'] = $this->getType();
        $array['price_from'] = $this->getPriceFrom();
        $array['price_to'] = $this->getPriceTo();
        $array['fixed_fee'] = $this->getFixedFee();
        $array['percent_fee'] = (float)$this->getPercentFee();
        return $array;
    }
}
