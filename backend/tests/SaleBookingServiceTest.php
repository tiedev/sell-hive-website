<?php

use PHPUnit\Framework\TestCase;

/** parts of the sale booking that need no database (the booking itself is tested against the dev database by hand) */
class SaleBookingServiceTest extends TestCase
{
    private static function entry(string $reported, ?int $itemId, string $result, int $donation = 0): SaleReportItem
    {
        $entry = new SaleReportItem();
        $entry->setReportedId($reported);
        $entry->setItemId($itemId);
        $entry->setResult($result);
        $entry->setDonation($donation);
        return $entry;
    }

    public function testAnswerOfAStoredReport(): void
    {
        $out = SaleBookingService::outOfEntries([
            self::entry('4', 4, SaleReportItem::RESULT_SOLD, 150),
            self::entry('9', 9, SaleReportItem::RESULT_ALREADY_SOLD, 200),
            self::entry('x', null, SaleReportItem::RESULT_INVALID),
            self::entry('4', 4, SaleReportItem::RESULT_SOLD, 50),
        ], 1797790000);

        $this->assertSame(['sold' => 2, 'already_sold' => 1, 'reserved' => 0, 'unknown' => 0, 'invalid' => 1, 'donation_denied' => 0], $out['items']);
        $this->assertSame([
            ['id' => '4', 'item_id' => 4, 'result' => 'sold'],
            ['id' => '9', 'item_id' => 9, 'result' => 'already_sold'],
            ['id' => 'x', 'item_id' => null, 'result' => 'invalid'],
            ['id' => '4', 'item_id' => 4, 'result' => 'sold'],
        ], $out['results']);
        // only the donations of sold entries
        $this->assertSame(200, $out['donation']);
        $this->assertSame(1797790000, $out['timestamp']);
    }

    public function testTimeOfAReport(): void
    {
        $report = new SaleReport();
        $report->setCreatedAt(1797790000);
        $this->assertSame(1797790000, SaleBookingService::timeOf($report));

        // sold while offline: the time of the sale at the cashpoint
        $report->setSoldAt(1797780000);
        $this->assertSame(1797780000, SaleBookingService::timeOf($report));
    }

    public function testTimesReportedByTheCashpoint(): void
    {
        $now = 1797790000;
        $this->assertTrue(CashpointController::isTimeOfTheCashpoint($now, $now));
        $this->assertTrue(CashpointController::isTimeOfTheCashpoint($now - 30 * 24 * 3600, $now));
        $this->assertTrue(CashpointController::isTimeOfTheCashpoint($now + 600, $now));
        $this->assertFalse(CashpointController::isTimeOfTheCashpoint($now - 30 * 24 * 3600 - 1, $now));
        $this->assertFalse(CashpointController::isTimeOfTheCashpoint($now + 601, $now));
        $this->assertFalse(CashpointController::isTimeOfTheCashpoint((string)$now, $now));
        $this->assertFalse(CashpointController::isTimeOfTheCashpoint(null, $now));
    }

    public function testClientSaleIds(): void
    {
        foreach (['3f2c9a6e-1b7d-4e0a-9c55-8d2f61a0b4e7', 'sale_0001', str_repeat('a', 64)] as $valid) {
            $this->assertSame(1, preg_match(CashpointController::CLIENT_SALE_ID_PATTERN, $valid), $valid);
        }
        foreach (['short', str_repeat('a', 65), 'with space', 'umlaut-ä-123', "newline-123\n"] as $invalid) {
            $this->assertSame(0, preg_match(CashpointController::CLIENT_SALE_ID_PATTERN, $invalid), $invalid);
        }
    }
}
