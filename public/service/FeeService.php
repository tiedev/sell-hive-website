<?php

use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Calculates the fees of items from the fee rules (table fee_rule), separately for each type of fee:
 * the listing fee (Einstellgebühr) is due for every item, the sale fee (Verkaufsgebühr) only for sold items.
 * The fee of a type is the sum of all rules of this type whose price range contains the price of the item,
 * rounded to full cent.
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
    public function feeFor(int $price, string $type): int
    {
        return self::calculate($price, $this->getRules(), $type);
    }

    /**
     * @param FeeRule[] $rules
     * @return int fee in cent: sum of the rules of the type that apply to the price, rounded to full cent (half up)
     */
    public static function calculate(int $price, array $rules, string $type): int
    {
        $fee = 0.0;
        foreach (self::applyingRules($price, $rules, $type) as $rule) {
            $fee += $rule->feeFor($price);
        }
        return (int)round($fee);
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
