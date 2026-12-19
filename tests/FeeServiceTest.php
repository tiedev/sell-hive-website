<?php

use PHPUnit\Framework\TestCase;

class FeeServiceTest extends TestCase
{
    private const LISTING = FeeRule::TYPE_LISTING;
    private const SALE = FeeRule::TYPE_SALE;

    private static function rule(int $from, ?int $to, int $fixed, float $percent, string $type = self::LISTING): FeeRule
    {
        $rule = new FeeRule();
        $rule->setType($type);
        $rule->setPriceFrom($from);
        $rule->setPriceTo($to);
        $rule->setFixedFee($fixed);
        $rule->setPercentFee($percent);
        return $rule;
    }

    /** example of the requirements: 0-5 € 3 %, 5-100 € 0,50 €, 50-120 € 7 % */
    private static function exampleRules(string $type = self::LISTING): array
    {
        return [
            self::rule(0, 500, 0, 3, $type),
            self::rule(500, 10000, 50, 0, $type),
            self::rule(5000, 12000, 0, 7, $type),
        ];
    }

    public function testOnlyOneRuleApplies(): void
    {
        // 4 € -> 3 % = 12 ct
        $this->assertEquals(12, FeeService::calculate(400, self::exampleRules(), self::LISTING));
        // 20 € -> 50 ct
        $this->assertEquals(50, FeeService::calculate(2000, self::exampleRules(), self::LISTING));
    }

    public function testAllApplyingRulesAreAdded(): void
    {
        // 60 € -> 50 ct + 7 % (4,20 €) = 4,70 €
        $this->assertEquals(470, FeeService::calculate(6000, self::exampleRules(), self::LISTING));
        $this->assertCount(2, FeeService::applyingRules(6000, self::exampleRules()));
    }

    public function testLowerLimitIsExclusiveAndUpperLimitInclusive(): void
    {
        // exactly 5 €: only "0-5 €" (3 % = 15 ct), not "5-100 €"
        $this->assertEquals(15, FeeService::calculate(500, self::exampleRules(), self::LISTING));
        // exactly 100 €: "5-100 €" and "50-120 €" -> 50 ct + 7 €
        $this->assertEquals(750, FeeService::calculate(10000, self::exampleRules(), self::LISTING));
        // exactly 50 €: only "5-100 €"
        $this->assertEquals(50, FeeService::calculate(5000, self::exampleRules(), self::LISTING));
    }

    public function testOpenUpperLimit(): void
    {
        $rules = [self::rule(8000, null, 500, 0)];
        $this->assertEquals(0, FeeService::calculate(8000, $rules, self::LISTING));
        $this->assertEquals(500, FeeService::calculate(8050, $rules, self::LISTING));
        $this->assertEquals(500, FeeService::calculate(1000000, $rules, self::LISTING));
    }

    public function testNoRuleMeansNoFee(): void
    {
        $this->assertEquals(0, FeeService::calculate(1000, [], self::LISTING));
        $this->assertEquals(0, FeeService::calculate(20000, self::exampleRules(), self::LISTING));
    }

    public function testPercentFeeIsRoundedHalfUpPerItem(): void
    {
        // 1,50 € * 3 % = 4,5 ct -> 5 ct; 2,50 € * 3 % = 7,5 ct -> 8 ct
        $this->assertEquals(5, FeeService::calculate(150, self::exampleRules(), self::LISTING));
        $this->assertEquals(8, FeeService::calculate(250, self::exampleRules(), self::LISTING));
        // 1,00 € * 2,25 % = 2,25 ct -> 2 ct
        $this->assertEquals(2, FeeService::calculate(100, [self::rule(0, null, 0, 2.25)], self::LISTING));
    }

    public function testListingAndSaleFeesAreCalculatedSeparately(): void
    {
        $rules = [
            self::rule(0, null, 50, 0, self::LISTING),
            self::rule(0, 5000, 0, 10, self::SALE),
            self::rule(5000, null, 0, 5, self::SALE),
        ];
        // 20 €: listing 50 ct, sale 10 % = 2 €
        $this->assertEquals(50, FeeService::calculate(2000, $rules, self::LISTING));
        $this->assertEquals(200, FeeService::calculate(2000, $rules, self::SALE));
        // 80 €: listing 50 ct, sale 5 % = 4 €
        $this->assertEquals(50, FeeService::calculate(8000, $rules, self::LISTING));
        $this->assertEquals(400, FeeService::calculate(8000, $rules, self::SALE));
        // without type filter: all applying rules
        $this->assertCount(2, FeeService::applyingRules(8000, $rules));
        $this->assertCount(1, FeeService::applyingRules(8000, $rules, self::SALE));
    }

    public function testRoundingPerType(): void
    {
        // 1,50 € * 3 % = 4,5 ct for each type: rounded separately -> 5 ct + 5 ct
        $rules = [self::rule(0, null, 0, 3, self::LISTING), self::rule(0, null, 0, 3, self::SALE)];
        $this->assertEquals(5, FeeService::calculate(150, $rules, self::LISTING));
        $this->assertEquals(5, FeeService::calculate(150, $rules, self::SALE));
    }

    /** the fees that were hard coded in the item list pdf so far */
    public function testFormerFixedFeeScale(): void
    {
        $rules = [
            self::rule(0, 2000, 50, 0),
            self::rule(2000, 5000, 100, 0),
            self::rule(5000, 8000, 200, 0),
            self::rule(8000, null, 500, 0),
        ];
        $this->assertEquals(50, FeeService::calculate(100, $rules, self::LISTING));
        $this->assertEquals(50, FeeService::calculate(2000, $rules, self::LISTING));
        $this->assertEquals(100, FeeService::calculate(2050, $rules, self::LISTING));
        $this->assertEquals(200, FeeService::calculate(8000, $rules, self::LISTING));
        $this->assertEquals(500, FeeService::calculate(8050, $rules, self::LISTING));
        $this->assertEquals(0, FeeService::calculate(8050, $rules, self::SALE));
    }
}
