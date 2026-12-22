<?php

use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Calculates the fees of items from the fee rules (table fee_rule), separately for each type of fee:
 * the listing fee (Einstellgebühr) is due for every item accepted at the handover (transfered, or sold), the sale
 * fee (Verkaufsgebühr) only for sold items.
 * The fee of a type is the sum of all rules of this type whose price range contains the price of the item,
 * rounded to full cent.
 * The listing fee of a seller can be changed in percent (seller.listing_fee_percent, page "Verkäufer" of the admin).
 */
class FeeService
{
    /** @var FeeRule[]|null rules, loaded once per request */
    private ?array $rules = null;

    /**
     * @return FeeRule[] all rules, ordered by type (listing first) and price range
     */
    public function getRules(): array
    {
        if ($this->rules === null) {
            $this->rules = FeeRuleQuery::create()
                ->orderByType()
                ->orderByPriceFrom()
                ->orderByPriceTo(Criteria::ASC)
                ->orderById()
                ->find()
                ->getData();
        }
        return $this->rules;
    }

    /**
     * fee of a type (FeeRule::TYPE_*) for an item with this price (in cent), using the rules of the database
     */
    public function feeFor(int $price, string $type, int $percent = 100): int
    {
        return self::calculate($price, $this->getRules(), $type, $percent);
    }

    /**
     * @param FeeRule[] $rules
     * @return int fee in cent: sum of the rules of the type that apply to the price, rounded to full cent (half up)
     */
    /**
     * fees and revenue of one item: the listing fee once for the item (sold or not) if it was accepted at the
     * handover, the sale fee for each sale on the price plus the donation of this sale (rounded per sale)
     *
     * @param int $price current price of the item in cent
     * @param array $sales every sale of the item: [price, donation] in cent (price at the time of the sale)
     * @param FeeRule[] $rules
     * @param bool $transfered the item was accepted at the handover (page "Annahme" of the cashpoint app); a sold item
     *                         counts as accepted anyway (it was there), so a forgotten acceptance costs nothing
     * @param int $listingFeePercent listing fee of the seller in percent of the rules (seller.listing_fee_percent)
     * @return array{sales: int, listing_fee: int, sale_fee: int, fee: int, revenue: int, donation: int}
     */
    public static function settleItem(int $price, array $sales, array $rules, bool $transfered, int $listingFeePercent = 100): array
    {
        $accepted = $transfered || count($sales) > 0;
        $listingFee = $accepted ? self::calculate($price, $rules, FeeRule::TYPE_LISTING, $listingFeePercent) : 0;
        $saleFee = 0;
        $revenue = 0;
        $donation = 0;
        foreach ($sales as [$salePrice, $saleDonation]) {
            $saleFee += self::calculate($salePrice + $saleDonation, $rules, FeeRule::TYPE_SALE);
            $revenue += $salePrice;
            $donation += $saleDonation;
        }
        return [
            'sales' => count($sales),
            'listing_fee' => $listingFee,
            'sale_fee' => $saleFee,
            'fee' => $listingFee + $saleFee,
            'revenue' => $revenue,
            'donation' => $donation,
        ];
    }

    /**
     * @param int $percent the fee in percent of the rules (100 = as the rules say), applied before rounding
     */
    public static function calculate(int $price, array $rules, string $type, int $percent = 100): int
    {
        $fee = 0.0;
        foreach (self::applyingRules($price, $rules, $type) as $rule) {
            $fee += $rule->feeFor($price);
        }
        return (int)round($fee * $percent / 100);
    }

    /**
     * @param FeeRule[] $rules
     * @param string|null $type only rules of this type (FeeRule::TYPE_*), null = all types
     * @return FeeRule[] the rules that apply to the price
     */
    public static function applyingRules(int $price, array $rules, ?string $type = null): array
    {
        return array_values(array_filter($rules,
            fn(FeeRule $rule) => ($type === null || $rule->getType() === $type) && $rule->appliesTo($price)));
    }
}
