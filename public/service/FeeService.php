<?php

use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Calculates the fee of items from the fee rules (table fee_rule): the fee of an item is the sum of all rules
 * whose price range contains the price of the item, rounded to full cent.
 */
class FeeService
{
    /** @var FeeRule[]|null rules, loaded once per request */
    private ?array $rules = null;

    /**
     * @return FeeRule[] all rules, ordered by price range
     */
    public function getRules(): array
    {
        if ($this->rules === null) {
            $this->rules = FeeRuleQuery::create()
                ->orderByPriceFrom()
                ->orderByPriceTo(Criteria::ASC)
                ->orderById()
                ->find()
                ->getData();
        }
        return $this->rules;
    }

    /**
     * fee for an item with this price (in cent), using the rules of the database
     */
    public function feeFor(int $price): int
    {
        return self::calculate($price, $this->getRules());
    }

    /**
     * @param FeeRule[] $rules
     * @return int fee in cent: sum of all rules that apply to the price, rounded to full cent (half up)
     */
    public static function calculate(int $price, array $rules): int
    {
        $fee = 0.0;
        foreach (self::applyingRules($price, $rules) as $rule) {
            $fee += $rule->feeFor($price);
        }
        return (int)round($fee);
    }

    /**
     * @param FeeRule[] $rules
     * @return FeeRule[] the rules that apply to the price
     */
    public static function applyingRules(int $price, array $rules): array
    {
        return array_values(array_filter($rules, fn(FeeRule $rule) => $rule->appliesTo($price)));
    }
}
