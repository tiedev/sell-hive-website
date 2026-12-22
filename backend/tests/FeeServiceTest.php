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

    public function testSettleUnsoldItem(): void
    {
        $rules = array_merge(self::exampleRules(), [self::rule(0, null, 0, 10, self::SALE)]);
        $settled = FeeService::settleItem(400, [], $rules, true);
        // listing fee only: 3 % of 4 € = 12 ct
        $this->assertEquals(['sales' => 0, 'listing_fee' => 12, 'sale_fee' => 0, 'fee' => 12, 'revenue' => 0, 'donation' => 0], $settled);
    }

    public function testSaleFeeIsChargedOnPricePlusDonation(): void
    {
        $rules = [self::rule(0, null, 0, 10, self::SALE)];
        // 10 € + 1,50 € donation: 10 % of 11,50 €
        $settled = FeeService::settleItem(1000, [[1000, 150]], $rules, true);
        $this->assertEquals(115, $settled['sale_fee']);
        $this->assertEquals(1000, $settled['revenue']);
        $this->assertEquals(150, $settled['donation']);
    }

    public function testDonationCanReachAnotherPriceRange(): void
    {
        // sale fee of 1 € only above 5 €: 5 € without donation is not above, 5 € + 1 € donation is
        $rules = [self::rule(500, null, 100, 0, self::SALE)];
        $this->assertEquals(0, FeeService::settleItem(500, [[500, 0]], $rules, true)['sale_fee']);
        $this->assertEquals(100, FeeService::settleItem(500, [[500, 100]], $rules, true)['sale_fee']);
    }

    public function testMultiSaleChargesListingFeeOnceAndSaleFeePerSale(): void
    {
        $rules = array_merge(self::exampleRules(), [self::rule(0, null, 0, 10, self::SALE)]);
        // 2 € item sold three times with 0,50 €, no and 0,25 € donation; rounded per sale: 25 + 20 + 22,5 -> 23
        $settled = FeeService::settleItem(200, [[200, 50], [200, 0], [200, 25]], $rules, true);
        $this->assertEquals(3, $settled['sales']);
        $this->assertEquals(6, $settled['listing_fee']);
        $this->assertEquals(68, $settled['sale_fee']);
        $this->assertEquals(74, $settled['fee']);
        $this->assertEquals(600, $settled['revenue']);
        $this->assertEquals(75, $settled['donation']);
    }

    public function testRevenueUsesThePriceAtTheTimeOfTheSale(): void
    {
        // price changed to 3 € after a sale for 2 €: listing fee on the current price, revenue of the sale
        $rules = array_merge(self::exampleRules(), [self::rule(0, null, 0, 10, self::SALE)]);
        $settled = FeeService::settleItem(300, [[200, 0]], $rules, true);
        $this->assertEquals(9, $settled['listing_fee']);
        $this->assertEquals(20, $settled['sale_fee']);
        $this->assertEquals(200, $settled['revenue']);
    }

    public function testListingFeeOnlyForAcceptedItems(): void
    {
        $rules = array_merge(self::exampleRules(), [self::rule(0, null, 0, 10, self::SALE)]);
        // not handed over (or deselected at the acceptance): no fee at all
        $this->assertEquals(['sales' => 0, 'listing_fee' => 0, 'sale_fee' => 0, 'fee' => 0, 'revenue' => 0, 'donation' => 0],
            FeeService::settleItem(400, [], $rules, false));
        // sold without acceptance at the cashpoint: it was there, so the listing fee is due
        $settled = FeeService::settleItem(400, [[400, 0]], $rules, false);
        $this->assertEquals(12, $settled['listing_fee']);
        $this->assertEquals(40, $settled['sale_fee']);
    }

    public function testListingFeeInPercentOfTheSeller(): void
    {
        // 20 € -> 50 ct by the rules; 50 % -> 25 ct, 0 % -> nothing, 150 % -> 75 ct
        $this->assertEquals(25, FeeService::calculate(2000, self::exampleRules(), self::LISTING, 50));
        $this->assertEquals(0, FeeService::calculate(2000, self::exampleRules(), self::LISTING, 0));
        $this->assertEquals(75, FeeService::calculate(2000, self::exampleRules(), self::LISTING, 150));
        // rounded once, after the percent: 3 % of 4,50 € = 13,5 ct, 50 % = 6,75 -> 7 ct (not 14 / 2)
        $this->assertEquals(7, FeeService::calculate(450, self::exampleRules(), self::LISTING, 50));
    }

    public function testPercentOfTheSellerChangesOnlyTheListingFee(): void
    {
        $rules = array_merge(self::exampleRules(), [self::rule(0, null, 0, 10, self::SALE)]);
        // 20 € sold: listing fee 50 ct -> 25 ct at 50 %, sale fee 2 € unchanged
        $settled = FeeService::settleItem(2000, [[2000, 0]], $rules, true, 50);
        $this->assertEquals(25, $settled['listing_fee']);
        $this->assertEquals(200, $settled['sale_fee']);
        $this->assertEquals(225, $settled['fee']);
        // default: as the rules say
        $this->assertEquals(50, FeeService::settleItem(2000, [], $rules, true)['listing_fee']);
    }
}
