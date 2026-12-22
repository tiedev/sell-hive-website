<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SellerProfileTest extends TestCase
{
    public function testValidIbans(): void
    {
        // examples of the banks / the ISO standard
        foreach (['DE89370400440532013000', 'GB82WEST12345698765432', 'NL91ABNA0417164300', 'AT611904300234573201'] as $iban) {
            $this->assertTrue(SellerProfileValidator::isValidIban($iban), $iban);
        }
    }

    public function testInvalidIbans(): void
    {
        $this->assertFalse(SellerProfileValidator::isValidIban('DE88370400440532013000'), 'wrong check digits');
        $this->assertFalse(SellerProfileValidator::isValidIban('DE89370400440532013001'), 'changed account number');
        $this->assertFalse(SellerProfileValidator::isValidIban('DE8937040044053201300'), 'too short for the check digits');
        $this->assertFalse(SellerProfileValidator::isValidIban('de89370400440532013000'), 'not normalized (lower case)');
        $this->assertFalse(SellerProfileValidator::isValidIban('DE89 3704 0044 0532 0130 00'), 'not normalized (spaces)');
        $this->assertFalse(SellerProfileValidator::isValidIban('DE89'), 'too short');
        $this->assertFalse(SellerProfileValidator::isValidIban(''), 'empty');
    }

    public function testNameFallsBackToMail(): void
    {
        $seller = new Seller();
        $seller->setMail('seller@example.org');
        $this->assertSame('', $seller->getName());
        $this->assertSame('seller@example.org', $seller->getDisplayName());

        $seller->setFirstName('Ada');
        $seller->setLastName('Lovelace');
        $this->assertSame('Ada Lovelace', $seller->getName());
        $this->assertSame('Ada Lovelace', $seller->getDisplayName());
    }

    public function testProfileIsCompleteOnlyWithAllFields(): void
    {
        $seller = new Seller();
        $seller->setFirstName('Ada');
        $seller->setLastName('Lovelace');
        $seller->setStreet('Am Wall');
        $seller->setHouseNumber('12a');
        $seller->setZip('28195');
        $seller->setCity('Bremen');
        $this->assertFalse($seller->isProfileComplete(), 'without IBAN');

        $seller->setIban('DE89370400440532013000');
        $this->assertTrue($seller->isProfileComplete());
    }

    // --- address fields --------------------------------------------------------------------------

    /** the characters of config.dist.yaml validation.sellerName */
    private static function validator(): SellerProfileValidator
    {
        return new SellerProfileValidator('ÄÖÜäöüß-');
    }

    /** whether the single field is accepted */
    private static function accepts(string $field, ?string $value): bool
    {
        return self::validator()->validate([$field => $value])['invalid'] === [];
    }

    public static function validFields(): array
    {
        return [
            'first name' => ['first_name', 'Ada'],
            'first name with umlaut and space' => ['first_name', 'Claude Jörg'],
            'first name with hyphen' => ['first_name', 'Hans-Peter'],
            'first name with accent' => ['first_name', 'José'],
            'first name with other alphabet letters' => ['first_name', 'Łukasz'],
            'name with cedilla' => ['last_name', 'Çelik'],
            'name with apostrophe' => ['last_name', "O'Brien"],
            'name with typographic apostrophe' => ['last_name', "D\u{2019}Angelo"],
            'name in Greek' => ['last_name', 'Παπαδόπουλος'],
            'name with hyphen and umlauts' => ['last_name', 'Prüfer-Müller'],
            'name with particle' => ['last_name', 'von der Heide'],
            'street' => ['street', 'Am Wall'],
            'street with ß and abbreviation' => ['street', 'Hauptstr.'],
            'street with number in the name' => ['street', 'Straße des 17. Juni'],
            'street with hyphen' => ['street', 'St.-Jürgen-Straße'],
            'street with apostrophe' => ['street', "Auf'm Hügel"],
            'street with slash' => ['street', 'Ecke Bahnhofstraße/Wall'],
            'quadrate (Mannheim)' => ['street', 'Q 7'],
            'house number' => ['house_number', '12'],
            'house number with letter' => ['house_number', '12a'],
            'house number with space and letter' => ['house_number', '12 a'],
            'house number range' => ['house_number', '12-14'],
            'house number with slash' => ['house_number', '7/1'],
            'zip Germany' => ['zip', '28195'],
            'zip Germany leading zero' => ['zip', '01067'],
            'zip Austria / Switzerland' => ['zip', '1010'],
            'zip Netherlands' => ['zip', '1234 AB'],
            'zip United Kingdom' => ['zip', 'SW1A 1AA'],
            'zip Poland' => ['zip', '00-950'],
            'city' => ['city', 'Bremen'],
            'city with umlaut and space' => ['city', 'Bad Zwischenahn'],
            'city with hyphen' => ['city', 'Garmisch-Partenkirchen'],
            'city with dot and parentheses' => ['city', 'Frankfurt (Oder)'],
            'city with slash' => ['city', 'Halle/Saale'],
            'city with abbreviation' => ['city', 'St. Gallen'],
            'city with accent' => ['city', 'Liège'],
            'street with accent and apostrophe' => ['street', "Rue de l'Église"],
            'IBAN Germany' => ['iban', 'DE89370400440532013000'],
            'IBAN with spaces and lower case' => ['iban', 'de89 3704 0044 0532 0130 00'],
            'longest name' => ['first_name', str_repeat('a', 64)],
            'longest street' => ['street', str_repeat('a', 128)],
            'longest house number' => ['house_number', str_repeat('1', 16)],
            'account holder' => ['account_holder', 'Bernd Schmidt'],
            'account holder of two persons' => ['account_holder', 'Anna & Bernd Schmidt'],
            'account holder with title' => ['account_holder', 'Dr. Anna Schmidt-Müller'],
            'longest account holder' => ['account_holder', str_repeat('a', 70)],
        ];
    }

    #[DataProvider('validFields')]
    public function testValidField(string $field, string $value): void
    {
        $this->assertTrue(self::accepts($field, $value), "$field: $value");
    }

    public static function invalidFields(): array
    {
        return [
            'first name with digit' => ['first_name', 'Ada2'],
            'first name with special character' => ['first_name', 'Ada!'],
            'first name with markup' => ['first_name', '<b>Ada</b>'],
            'name of hyphens only' => ['last_name', '---'],
            'name of apostrophes only' => ['last_name', "''"],
            'street of digits only' => ['street', '12'],
            'city of dots only' => ['city', '...'],
            'name with emoji' => ['first_name', 'Ada 🙂'],
            'name too long' => ['last_name', str_repeat('a', 65)],
            'name with at sign' => ['last_name', 'ada@example.org'],
            'street with special character' => ['street', 'Am Wall #12'],
            'street with markup' => ['street', '<script>'],
            'street too long' => ['street', str_repeat('a', 129)],
            'house number with special character' => ['house_number', '12+'],
            'house number with dot' => ['house_number', '12.'],
            'house number too long' => ['house_number', str_repeat('1', 17)],
            'zip too short' => ['zip', '12'],
            'zip too long' => ['zip', '12345678901'],
            'zip with special character' => ['zip', '28195!'],
            'zip starting with hyphen' => ['zip', '-28195'],
            'city with digit' => ['city', 'Bremen 1'],
            'city with special character' => ['city', 'Bremen;'],
            'city too long' => ['city', str_repeat('a', 65)],
            'IBAN with wrong check digits' => ['iban', 'DE88370400440532013000'],
            'IBAN with special character' => ['iban', 'DE89-3704-0044-0532-0130-00'],
            'account holder with digit' => ['account_holder', 'Konto 1'],
            'account holder with markup' => ['account_holder', '<b>Bernd</b>'],
            'account holder too long' => ['account_holder', str_repeat('a', 71)],
        ];
    }

    #[DataProvider('invalidFields')]
    public function testInvalidField(string $field, string $value): void
    {
        $this->assertFalse(self::accepts($field, $value), "$field: $value");
    }

    public function testValuesAreNormalized(): void
    {
        $result = self::validator()->validate([
            'first_name' => '  Ada ',
            'last_name' => '',
            'street' => '   ',
            'house_number' => null,
            'zip' => ' 28195 ',
            'iban' => ' de89 3704 0044 0532 0130 00 ',
        ]);
        $this->assertSame([], $result['invalid']);
        $this->assertSame([
            'first_name' => 'Ada',
            'last_name' => null, // empty: the field is cleared
            'street' => null,
            'house_number' => null,
            'zip' => '28195',
            'iban' => 'DE89370400440532013000',
        ], $result['values']);
    }

    public function testMissingAndUnknownFieldsAreIgnored(): void
    {
        $result = self::validator()->validate(['city' => 'Bremen', 'mail' => 'other@example.org', 'id' => 1]);
        $this->assertSame(['city' => 'Bremen'], $result['values'], 'mail can not be changed');
        $this->assertSame([], $result['invalid']);
    }

    public function testValueWithoutStringIsInvalid(): void
    {
        $result = self::validator()->validate(['zip' => 28195, 'first_name' => ['Ada'], 'city' => true]);
        $this->assertSame(['first_name', 'zip', 'city'], $result['invalid']);
        $this->assertSame([], $result['values']);
    }

    public function testAllInvalidFieldsAreReported(): void
    {
        $result = self::validator()->validate([
            'first_name' => 'Ada', 'street' => '#', 'zip' => '1', 'iban' => 'DE00',
        ]);
        $this->assertSame(['street', 'zip', 'iban'], $result['invalid']);
        $this->assertSame(['first_name' => 'Ada'], $result['values'], 'the caller stores nothing if a field is invalid');
    }

    // --- log -------------------------------------------------------------------------------------

    public function testPayeeIsTheAccountHolderElseTheName(): void
    {
        $seller = new Seller();
        $seller->setFirstName('Anna');
        $seller->setLastName('Schmidt');
        $this->assertSame('Anna Schmidt', $seller->getPayee());
        $seller->setAccountHolder('Bernd Schmidt');
        $this->assertSame('Bernd Schmidt', $seller->getPayee());
        // optional: the profile is complete without it
        $this->assertArrayNotHasKey('account_holder', Seller::PROFILE_FIELDS);
    }

    public function testIbanIsMaskedInTheLog(): void
    {
        $this->assertSame(
            ['iban' => 'DE...3000', 'city' => 'Bremen'],
            SellerProfileValidator::masked(['iban' => 'DE89 3704 0044 0532 0130 00', 'city' => 'Bremen'])
        );
        $this->assertSame(
            ['valid' => true, 'profile' => ['iban' => 'DE...3000']],
            SellerProfileValidator::masked(['valid' => true, 'profile' => ['iban' => 'DE89370400440532013000']]),
            'nested profile of the answer'
        );
        $this->assertSame(['iban' => 'invalid'], SellerProfileValidator::masked(['iban' => 'invalid']), 'answer');
        $this->assertSame(['iban' => null], SellerProfileValidator::masked(['iban' => null]), 'empty');
    }
}
