<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingServiceTest extends TestCase
{
    private const VALID = [
        'online' => true,
        'test_mode_until' => '2027-01-15',
        'registration_enabled' => true,
        'start_title' => 'Flohmarkt 2027',
        'start_text' => '<p>Text mit <strong>fett</strong></p>',
        'many_items_message' => false,
        'many_items_text' => '<p>viele</p>',
        'too_much_items_message' => false,
        'too_much_items_text' => '<p>keine</p>',
        'seller_limit_max_step' => 300,
        'seller_limit_auto_accept' => 10,
        'seller_limit_init_till' => '2027-02-14',
        'seller_limit_secret' => 'a1b2c3d4e5f6a7b8c9d0',
        'sepa_debtor_name' => 'Spieleverein Bremen e. V.',
        'sepa_debtor_iban' => 'DE89370400440532013000',
        'sepa_debtor_bic' => 'COBADEFFXXX',
        'sepa_remittance' => 'Erlös Flohmarkt',
        'settlement_organizer' => 'Volkshochschule · Hauptstraße 1, 28195 Bremen',
        'settlement_title' => 'Abrechnung Spieleflohmarkt',
        'settlement_notice' => 'Die VHS hat die Spiele in Ihrem Namen verkauft.',
        'settlement_vat_percent' => 19,
        'settlement_transfer_until' => '2027-03-01',
        'item_price_min' => 100,
        'item_price_max' => 10000,
        'sumup_api_key' => 'sup_sk_test',
        'sumup_merchant_code' => 'M1234567',
        'sumup_affiliate_app_id' => 'org.example.sellhive',
        'sumup_affiliate_key' => 'affiliate-key',
    ];

    private const DEFAULTS = [
        'online' => true,
        'test_mode_until' => null,
        'registration_enabled' => false,
        'start_title' => '15. Bremer Spiele-Tage – Flohmarkt',
        'start_text' => SettingService::START_TEXT,
        'many_items_message' => false,
        'many_items_text' => SettingService::MANY_ITEMS_TEXT,
        'too_much_items_message' => false,
        'too_much_items_text' => SettingService::TOO_MUCH_ITEMS_TEXT,
        'seller_limit_max_step' => 300,
        'seller_limit_auto_accept' => 10,
        'seller_limit_init_till' => null,
        'seller_limit_secret' => null,
        'sepa_debtor_name' => '',
        'sepa_debtor_iban' => null,
        'sepa_debtor_bic' => null,
        'sepa_remittance' => 'Erlös Flohmarkt',
        'settlement_organizer' => 'Bremer Volkshochschule · Faulenstraße 69, 28195 Bremen',
        'settlement_title' => 'Abrechnung Spieleflohmarkt 16. Bremer Spiele-Tage',
        'settlement_notice' => 'Die VHS hat die Spiele in Ihrem Namen und für Ihre Rechnung verkauft.',
        'settlement_vat_percent' => 19,
        'settlement_transfer_until' => null,
        'item_price_min' => null, // no limit
        'item_price_max' => null,
        'sumup_api_key' => '', // no card payments
        'sumup_merchant_code' => '',
        'sumup_affiliate_app_id' => '',
        'sumup_affiliate_key' => '',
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
            'start_title' => ' Flohmarkt ',
            'start_text' => '<p onclick="x()">Hallo<script>alert(1)</script></p>',
            'many_items_message' => '1',
            'many_items_text' => '<p></p>',
            'too_much_items_message' => 0,
            'too_much_items_text' => '<div>Sorry</div>',
            'seller_limit_max_step' => '50',
            'seller_limit_auto_accept' => ' 0 ',
            'seller_limit_init_till' => null,
            'seller_limit_secret' => 'A.b~c-d_e',
            'sepa_debtor_name' => '  Verein  ',
            'sepa_debtor_iban' => 'de89 3704 0044 0532 0130 00',
            'sepa_debtor_bic' => '',
            'sepa_remittance' => ' Erlös ',
            'settlement_organizer' => '',
            'settlement_title' => ' Abrechnung ',
            'settlement_notice' => '',
            'settlement_vat_percent' => '7',
            'settlement_transfer_until' => '',
            'item_price_min' => ' 150 ',
            'item_price_max' => '',
            'sumup_api_key' => ' sup_sk_1 ',
            'sumup_merchant_code' => '',
            'sumup_affiliate_app_id' => 'app',
            'sumup_affiliate_key' => 'key',
        ]);
        $this->assertSame([], $result['invalid']);
        $this->assertSame([
            'online' => false,
            'test_mode_until' => null, // no test mode
            'registration_enabled' => true,
            'start_title' => 'Flohmarkt',
            'start_text' => '<p>Hallo</p>', // cleaned
            'many_items_message' => true,
            'many_items_text' => '', // empty editor
            'too_much_items_message' => false,
            'too_much_items_text' => 'Sorry',
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 0, // every request goes to the admin
            'seller_limit_init_till' => null, // no reset
            'seller_limit_secret' => 'A.b~c-d_e',
            'sepa_debtor_name' => 'Verein',
            'sepa_debtor_iban' => 'DE89370400440532013000', // without spaces, upper case
            'sepa_debtor_bic' => null, // IBAN only
            'sepa_remittance' => 'Erlös',
            'settlement_organizer' => '', // empty: line left out
            'settlement_title' => 'Abrechnung',
            'settlement_notice' => '',
            'settlement_vat_percent' => 7, // as integer
            'settlement_transfer_until' => null, // no date in the sentence of the transfer
            'item_price_min' => 150,
            'item_price_max' => null, // empty: no limit
            'sumup_api_key' => 'sup_sk_1', // trimmed
            'sumup_merchant_code' => '',
            'sumup_affiliate_app_id' => 'app',
            'sumup_affiliate_key' => 'key',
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
            'secret too short' => ['seller_limit_secret', 'kurz123'],
            'secret too long' => ['seller_limit_secret', str_repeat('a', 129)],
            'secret with slash' => ['seller_limit_secret', 'abc/defgh'],
            'secret with space' => ['seller_limit_secret', 'abc defgh'],
            'secret with umlaut' => ['seller_limit_secret', 'geheimnisä'],
            'secret empty' => ['seller_limit_secret', ''],
            'secret null' => ['seller_limit_secret', null],
            'secret number' => ['seller_limit_secret', 123456789],
            'debtor name too long' => ['sepa_debtor_name', str_repeat('a', 71)],
            'debtor name with line break' => ['sepa_debtor_name', "Verein\nBremen"],
            'debtor name null' => ['sepa_debtor_name', null],
            'debtor IBAN check digits' => ['sepa_debtor_iban', 'DE88370400440532013000'],
            'debtor IBAN text' => ['sepa_debtor_iban', 'keine'],
            'BIC too short' => ['sepa_debtor_bic', 'COBADE'],
            'BIC 9 characters' => ['sepa_debtor_bic', 'COBADEFFX'],
            'remittance empty' => ['sepa_remittance', ''],
            'remittance too long' => ['sepa_remittance', str_repeat('a', 101)],
            'organizer too long' => ['settlement_organizer', str_repeat('a', 151)],
            'notice too long' => ['settlement_notice', str_repeat('a', 251)],
            'transfer date' => ['settlement_transfer_until', '01.03.2027'],
            'minimum price not in steps of 50 cent' => ['item_price_min', 120],
            'minimum price below 50 cent' => ['item_price_min', 0],
            'maximum price too high' => ['item_price_max', 32800],
            'maximum price as euro' => ['item_price_max', '12,50'],
            'VAT rate over 100' => ['settlement_vat_percent', 101],
            'VAT rate negative' => ['settlement_vat_percent', -1],
            'VAT rate decimal' => ['settlement_vat_percent', '7.5'],
            'start title empty' => ['start_title', ' '],
            'start title too long' => ['start_title', str_repeat('a', 151)],
            'start text no string' => ['start_text', ['<p>x</p>']],
            'start text null' => ['start_text', null],
            'start text too long' => ['start_text', '<p>' . str_repeat('a', 15001) . '</p>'],
            'many items text too long' => ['many_items_text', '<p>' . str_repeat('a', 2001) . '</p>'],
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
            'seller.limit.secret' => 'kurz', // unreadable: generated again
            'WRITE_PROTECTION_TIME' => 'other entry of the table',
        ]);
        $this->assertSame([
            'online' => false,
            'test_mode_until' => '2027-01-15',
            'registration_enabled' => true,
            'start_title' => '15. Bremer Spiele-Tage – Flohmarkt',
            'start_text' => SettingService::START_TEXT,
            'many_items_message' => false,
            'many_items_text' => SettingService::MANY_ITEMS_TEXT,
            'too_much_items_message' => false,
            'too_much_items_text' => SettingService::TOO_MUCH_ITEMS_TEXT,
            'seller_limit_max_step' => 50,
            'seller_limit_auto_accept' => 5,
            'seller_limit_init_till' => '2027-02-14',
            'seller_limit_secret' => null,
            'sepa_debtor_name' => '',
            'sepa_debtor_iban' => null,
            'sepa_debtor_bic' => null,
            'sepa_remittance' => 'Erlös Flohmarkt',
            'settlement_organizer' => 'Bremer Volkshochschule · Faulenstraße 69, 28195 Bremen',
            'settlement_title' => 'Abrechnung Spieleflohmarkt 16. Bremer Spiele-Tage',
            'settlement_notice' => 'Die VHS hat die Spiele in Ihrem Namen und für Ihre Rechnung verkauft.',
            'settlement_vat_percent' => 19,
            'settlement_transfer_until' => null,
            'item_price_min' => null,
            'item_price_max' => null,
            'sumup_api_key' => '',
            'sumup_merchant_code' => '',
            'sumup_affiliate_app_id' => '',
            'sumup_affiliate_key' => '',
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
    public function testSecrets(): void
    {
        $this->assertTrue(SettingService::secretMatches('kasse-2027_geheim', 'kasse-2027_geheim'));
        $this->assertFalse(SettingService::secretMatches('kasse-2027_geheim', 'kasse-2027_geheiM'));
        $this->assertFalse(SettingService::secretMatches('kasse-2027_geheim', null));
        $this->assertFalse(SettingService::secretMatches('', ''), 'never with an empty secret');

        $generated = SettingService::generateSecret();
        $this->assertMatchesRegularExpression(SettingService::SECRET_PATTERN, $generated);
        $this->assertNotSame($generated, SettingService::generateSecret());
    }

    public function testSecretsAreMaskedForTheLog(): void
    {
        $masked = SettingService::masked(self::VALID);
        $this->assertSame('***', $masked['seller_limit_secret']);
        $this->assertSame('DE...3000', $masked['sepa_debtor_iban']);
        $this->assertSame(300, $masked['seller_limit_max_step']);
        $this->assertSame(['online' => 'x'], SettingService::masked(['online' => 'x']));
    }

    public function testTheFrontendGetsNoSecrets(): void
    {
        $context = json_encode(SettingService::toContext(self::VALID, '2027-01-14'));
        $this->assertStringNotContainsString('kasse-2027_geheim', $context);
        $this->assertStringNotContainsString('a1b2c3d4e5f6a7b8c9d0', $context);
    }


    public function testContextForTheFrontend(): void
    {
        $this->assertSame([
            'online' => true,
            'testModeUntil' => null,
            'enableRegistration' => false,
            'startTitle' => '15. Bremer Spiele-Tage – Flohmarkt',
            'startText' => str_replace('{sofortfreigabe}', '10', SettingService::START_TEXT),
            'manyItemsMessage' => false,
            'manyItemsText' => SettingService::MANY_ITEMS_TEXT,
            'tooMuchItemsMessage' => false,
            'tooMuchItemsText' => SettingService::TOO_MUCH_ITEMS_TEXT,
            'sellerLimitMaxStep' => 300,
            'sellerLimitAutoAccept' => 10,
            'itemPriceMin' => null,
            'itemPriceMax' => null,
        ], SettingService::toContext(self::DEFAULTS, '2027-01-14'));
    }

    public function testPlaceholderOfTheLimitGrantedAtOnce(): void
    {
        $settings = ['start_text' => '<p>sofort {sofortfreigabe} Spiele</p>', 'many_items_text' => '<p>{sofortfreigabe}</p>',
                'seller_limit_auto_accept' => 7] + self::DEFAULTS;
        $context = SettingService::toContext($settings, '2027-01-14');
        $this->assertSame('<p>sofort 7 Spiele</p>', $context['startText']);
        $this->assertSame('<p>7</p>', $context['manyItemsText']);
        $this->assertStringContainsString('ein Kontingent von 10 Spielen', SettingService::toContext(self::DEFAULTS, '2027-01-14')['startText']);
    }

    public function testDefaultTextsAreCleanHtml(): void
    {
        foreach ([SettingService::START_TEXT, SettingService::MANY_ITEMS_TEXT, SettingService::TOO_MUCH_ITEMS_TEXT] as $html) {
            $this->assertSame($html, HtmlSanitizer::sanitize($html));
        }
    }

    public function testMinimumPriceNotAboveMaximumPrice(): void
    {
        $result = SettingService::validate(['item_price_min' => 2000, 'item_price_max' => 1000] + self::VALID);
        $this->assertSame(['item_price_max'], $result['invalid']);

        $result = SettingService::validate(['item_price_min' => 1000, 'item_price_max' => 1000] + self::VALID);
        $this->assertSame([], $result['invalid']);
        $result = SettingService::validate(['item_price_min' => 2000, 'item_price_max' => null] + self::VALID);
        $this->assertSame([], $result['invalid']);
    }

    public static function prices(): array
    {
        return [
            'no limits, technical minimum' => [50, null, null, true],
            'no limits, below the technical minimum' => [0, null, null, false],
            'no limits, technical maximum' => [32750, null, null, true],
            'no limits, above the technical maximum' => [32800, null, null, false],
            'not in steps of 50 cent' => [1220, null, null, false],
            'at the minimum' => [100, 100, 10000, true],
            'below the minimum' => [50, 100, 10000, false],
            'at the maximum' => [10000, 100, 10000, true],
            'above the maximum' => [10050, 100, 10000, false],
            'only a maximum' => [50, null, 2000, true],
            'only a minimum' => [5000, 1000, null, true],
            'digits as string' => ['1250', 100, 10000, true],
            'euro text' => ['12,50', null, null, false],
            'float' => [12.5, null, null, false],
            'null' => [null, null, null, false],
        ];
    }

    #[DataProvider('prices')]
    public function testItemPrice(mixed $price, ?int $min, ?int $max, bool $valid): void
    {
        $this->assertSame($valid, SettingService::isValidPrice($price, $min, $max));
    }
}
