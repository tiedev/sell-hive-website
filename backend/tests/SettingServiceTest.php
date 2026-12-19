<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingServiceTest extends TestCase
{
    private const VALID = [
        'online' => true,
        'test_mode_until' => '2027-01-15',
        'registration_enabled' => true,
        'many_items_message' => false,
        'too_much_items_message' => false,
        'seller_limit_max_step' => 300,
        'seller_limit_auto_accept' => 10,
        'seller_limit_init_till' => '2027-02-14',
    ];

    private const DEFAULTS = [
        'online' => true,
        'test_mode_until' => null,
        'registration_enabled' => false,
        'many_items_message' => false,
        'too_much_items_message' => false,
        'seller_limit_max_step' => 300,
        'seller_limit_auto_accept' => 10,
        'seller_limit_init_till' => null,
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
            'online' => 'false',
            'test_mode_until' => '',
            'registration_enabled' => 1,
            'many_items_message' => '1',
            'too_much_items_message' => 0,
            'seller_limit_max_step' => '50',
            'seller_limit_auto_accept' => ' 0 ',
            'seller_limit_init_till' => null,
        ]);
        $this->assertSame([], $result['invalid']);
        $this->assertSame([
            'online' => false,
            'test_mode_until' => null, // no test mode
            'registration_enabled' => true,
            'many_items_message' => true,
            'too_much_items_message' => false,
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 0, // every request goes to the admin
            'seller_limit_init_till' => null, // no reset
        ], $result['values']);
    }

    public static function invalidValues(): array
    {
        return [
            'online as text' => ['online', 'ja'],
            'online null' => ['online', null],
            'online 2' => ['online', 2],
            'online empty' => ['registration_enabled', ''],
            'test mode German date' => ['test_mode_until', '15.01.2027'],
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
        $this->assertSame(array_values(array_diff(array_keys(self::VALID), ['seller_limit_max_step'])), $result['invalid']);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $result = SettingService::validate(self::VALID + ['cashpoint_secret' => 'x', 'items_transferred' => true]);
        $this->assertSame(self::VALID, $result['values']);
    }

    public function testDefaultsWithoutStoredValues(): void
    {
        $this->assertSame(self::DEFAULTS, SettingService::fromStored([]));
    }

    public function testStoredValues(): void
    {
        $values = SettingService::fromStored([
            'context.online' => '0',
            'context.testModeUntil' => '2027-01-15',
            'context.enableRegistration' => '1',
            'seller.limit.maxStep' => '50',
            'seller.limit.autoAccept' => '5',
            'seller.limit.initTill' => '2027-02-14',
            'WRITE_PROTECTION_TIME' => 'other entry of the table',
        ]);
        $this->assertSame([
            'online' => false,
            'test_mode_until' => '2027-01-15',
            'registration_enabled' => true,
            'many_items_message' => false,
            'too_much_items_message' => false,
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 5,
            'seller_limit_init_till' => '2027-02-14',
        ], $values);
    }

    public function testStoredStringsRoundTrip(): void
    {
        $stored = [];
        foreach (self::VALID as $field => $value) {
            $stored[SettingService::FIELDS[$field][0]] = SettingService::toStored($value);
        }
        $this->assertSame(self::VALID, SettingService::fromStored($stored));
        $this->assertSame('', SettingService::toStored(null));
        $this->assertSame('0', SettingService::toStored(false));
    }

    public function testUnreadableStoredValuesGetTheDefault(): void
    {
        $this->assertSame(self::DEFAULTS, SettingService::fromStored([
            'context.online' => 'vielleicht',
            'seller.limit.maxStep' => 'abc',
            'seller.limit.autoAccept' => '-3',
            'seller.limit.initTill' => '', // stored "no date"
        ]));
    }

    public function testTestModeNoticeUpToAndIncludingTheDay(): void
    {
        $settings = ['test_mode_until' => '2027-01-15'] + self::DEFAULTS;
        $this->assertSame('2027-01-15', SettingService::toContext($settings, '2027-01-14')['testModeUntil']);
        $this->assertSame('2027-01-15', SettingService::toContext($settings, '2027-01-15')['testModeUntil'], 'on the day');
        $this->assertNull(SettingService::toContext($settings, '2027-01-16')['testModeUntil'], 'after the day');
        $this->assertNull(SettingService::toContext(self::DEFAULTS, '2027-01-14')['testModeUntil'], 'no test mode');
    }

    public function testContextForTheFrontend(): void
    {
        $this->assertSame([
            'online' => true,
            'testModeUntil' => null,
            'enableRegistration' => false,
            'manyItemsMessage' => false,
            'tooMuchItemsMessage' => false,
            'sellerLimitMaxStep' => 300,
            'sellerLimitAutoAccept' => 10,
        ], SettingService::toContext(self::DEFAULTS, '2027-01-14'));
    }
}
