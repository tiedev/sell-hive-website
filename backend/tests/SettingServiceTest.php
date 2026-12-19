<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingServiceTest extends TestCase
{
    private const VALID = [
        'seller_limit_max_step' => 300,
        'seller_limit_auto_accept' => 10,
        'seller_limit_init_till' => '2027-02-14',
    ];

    public function testValidSettings(): void
    {
        $result = SettingService::validate(self::VALID);
        $this->assertSame([], $result['invalid']);
        $this->assertSame(self::VALID, $result['values']);
    }

    public function testValuesAreNormalized(): void
    {
        $result = SettingService::validate([
            'seller_limit_max_step' => '50',
            'seller_limit_auto_accept' => ' 0 ',
            'seller_limit_init_till' => '',
        ]);
        $this->assertSame([], $result['invalid']);
        $this->assertSame([
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 0, // every request goes to the admin
            'seller_limit_init_till' => null, // no reset
        ], $result['values']);

        $this->assertNull(SettingService::validate(['seller_limit_init_till' => null], ['seller_limit_init_till'])['values']['seller_limit_init_till']);
    }

    public static function invalidValues(): array
    {
        return [
            'max step 0' => ['seller_limit_max_step', 0],
            'max step negative' => ['seller_limit_max_step', -5],
            'max step too high' => ['seller_limit_max_step', 1001],
            'max step decimal' => ['seller_limit_max_step', 2.5],
            'max step decimal string' => ['seller_limit_max_step', '2.5'],
            'max step text' => ['seller_limit_max_step', 'viele'],
            'max step empty' => ['seller_limit_max_step', ''],
            'max step null' => ['seller_limit_max_step', null],
            'max step bool' => ['seller_limit_max_step', true],
            'auto accept negative' => ['seller_limit_auto_accept', -1],
            'auto accept too high' => ['seller_limit_auto_accept', 1001],
            'init till German format' => ['seller_limit_init_till', '14.02.2027'],
            'init till impossible day' => ['seller_limit_init_till', '2027-02-30'],
            'init till with time' => ['seller_limit_init_till', '2027-02-14 10:00'],
            'init till number' => ['seller_limit_init_till', 20270214],
        ];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValue(string $field, mixed $value): void
    {
        $result = SettingService::validate([$field => $value] + self::VALID);
        $this->assertSame([$field], $result['invalid']);
        $this->assertArrayNotHasKey($field, $result['values']);
    }

    public function testAllSettingsAreRequired(): void
    {
        $result = SettingService::validate(['seller_limit_max_step' => 300]);
        $this->assertSame(['seller_limit_auto_accept', 'seller_limit_init_till'], $result['invalid']);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $result = SettingService::validate(self::VALID + ['cashpoint_secret' => 'x']);
        $this->assertSame(self::VALID, $result['values']);
    }

    public function testDefaultsWithoutStoredValues(): void
    {
        $this->assertSame([
            'seller_limit_max_step' => 300,
            'seller_limit_auto_accept' => 10,
            'seller_limit_init_till' => null,
        ], SettingService::fromStored([]));
    }

    public function testStoredValues(): void
    {
        $this->assertSame([
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 5,
            'seller_limit_init_till' => '2027-02-14',
        ], SettingService::fromStored([
            'seller.limit.maxStep' => '50',
            'seller.limit.autoAccept' => '5',
            'seller.limit.initTill' => '2027-02-14',
            'WRITE_PROTECTION_TIME' => 'other entry of the table',
        ]));
    }

    public function testUnreadableStoredValuesGetTheDefault(): void
    {
        $this->assertSame([
            'seller_limit_max_step' => 300,
            'seller_limit_auto_accept' => 10,
            'seller_limit_init_till' => null,
        ], SettingService::fromStored([
            'seller.limit.maxStep' => 'abc',
            'seller.limit.autoAccept' => '-3',
            'seller.limit.initTill' => '', // stored "no date"
        ]));
    }
}
