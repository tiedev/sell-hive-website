<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SepaServiceTest extends TestCase
{
    private const DEBTOR = [
        'name' => 'Spieleverein Bremen e. V.',
        'iban' => 'DE89370400440532013000',
        'bic' => 'COBADEFFXXX',
        'remittance' => 'Erlös Flohmarkt Spiele-Tage',
    ];

    private const TRANSFERS = [
        ['seller_id' => 7, 'name' => 'Jörg Müller-Lüdenscheidt', 'mail' => 'a@example.org', 'iban' => 'DE02120300000000202051', 'amount' => 1234],
        ['seller_id' => 12, 'name' => 'Anna Smith', 'mail' => 'b@example.org', 'iban' => 'AT611904300234573201', 'amount' => 5],
    ];

    private static function xml(array $transfers = self::TRANSFERS, array $debtor = self::DEBTOR): DOMDocument
    {
        $xml = SepaService::buildXml($transfers, $debtor, '2027-03-15',
            new DateTimeImmutable('2027-03-10 18:30:00'), 'SELLHIVE-20270310183000');
        $doc = new DOMDocument();
        $doc->loadXML($xml);
        return $doc;
    }

    private static function value(DOMDocument $doc, string $path): string
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('p', SepaService::NAMESPACE);
        return $xpath->evaluate('string(' . $path . ')');
    }

    private function assertValidPain001(DOMDocument $doc): void
    {
        libxml_use_internal_errors(true);
        $valid = $doc->schemaValidate(__DIR__ . '/fixtures/pain.001.001.09.xsd');
        $errors = array_map(fn($e) => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        $this->assertTrue($valid, implode("\n", $errors));
    }

    public function testXmlIsValidPain001(): void
    {
        $this->assertValidPain001(self::xml());
    }

    public function testXmlWithoutBicIsValid(): void
    {
        $doc = self::xml(self::TRANSFERS, ['bic' => null] + self::DEBTOR);
        $this->assertValidPain001($doc);
        $this->assertSame('NOTPROVIDED', self::value($doc, '//p:DbtrAgt/p:FinInstnId/p:Othr/p:Id'));
    }

    public function testXmlContent(): void
    {
        $doc = self::xml();
        $this->assertSame('2', self::value($doc, '//p:GrpHdr/p:NbOfTxs'));
        $this->assertSame('12.39', self::value($doc, '//p:GrpHdr/p:CtrlSum'));
        $this->assertSame('12.39', self::value($doc, '//p:PmtInf/p:CtrlSum'));
        $this->assertSame('true', self::value($doc, '//p:PmtInf/p:BtchBookg'));
        $this->assertSame('2027-03-15', self::value($doc, '//p:ReqdExctnDt/p:Dt'));
        $this->assertSame('2027-03-10T18:30:00', self::value($doc, '//p:GrpHdr/p:CreDtTm'));
        $this->assertSame('Spieleverein Bremen e. V.', self::value($doc, '//p:Dbtr/p:Nm'));
        $this->assertSame('DE89370400440532013000', self::value($doc, '//p:DbtrAcct/p:Id/p:IBAN'));
        $this->assertSame('COBADEFFXXX', self::value($doc, '//p:DbtrAgt/p:FinInstnId/p:BICFI'));

        $first = '//p:CdtTrfTxInf[1]';
        $this->assertSame('SELLHIVE-7', self::value($doc, "$first/p:PmtId/p:EndToEndId"));
        $this->assertSame('12.34', self::value($doc, "$first/p:Amt/p:InstdAmt"));
        $this->assertSame('EUR', self::value($doc, "$first/p:Amt/p:InstdAmt/@Ccy"));
        $this->assertSame('Joerg Mueller-Luedenscheidt', self::value($doc, "$first/p:Cdtr/p:Nm"));
        $this->assertSame('DE02120300000000202051', self::value($doc, "$first/p:CdtrAcct/p:Id/p:IBAN"));
        $this->assertSame('Erloes Flohmarkt Spiele-Tage Verkaeufer-Nr. 7', self::value($doc, "$first/p:RmtInf/p:Ustrd"));
        $this->assertSame('0.05', self::value($doc, '//p:CdtTrfTxInf[2]/p:Amt/p:InstdAmt'));
    }

    public function testUnsafeCharactersInNamesAreRemovedAndTheXmlStaysValid(): void
    {
        $transfers = [['name' => 'Ève <Script> & "Co" Øre ½', 'amount' => 100] + self::TRANSFERS[0]];
        $doc = self::xml($transfers, ['name' => str_repeat('Verein ', 20)] + self::DEBTOR);
        $this->assertValidPain001($doc);
        $this->assertSame('Eve Script + Co re', self::value($doc, '//p:Cdtr/p:Nm'));
        $this->assertSame(70, strlen(self::value($doc, '//p:Dbtr/p:Nm')) + 1, 'cut to 70 and trailing space removed');
    }

    public static function texts(): array
    {
        return [
            'umlauts' => ['Äpfel Öl Übung süß', 'Aepfel Oel Uebung suess'],
            'accents' => ['José Ñuñez Çelik', 'Jose Nunez Celik'],
            'ampersand' => ['Müller & Söhne', 'Mueller + Soehne'],
            'allowed specials' => ["a/b-c?d:e(f)g.h,i'j+k", "a/b-c?d:e(f)g.h,i'j+k"],
            'dropped' => ['a€b@c#d*e_f"g;h', 'abcdefgh'],
            'spaces' => ["  viel   Platz \t hier  ", 'viel Platz hier'],
        ];
    }

    #[DataProvider('texts')]
    public function testText(string $in, string $out): void
    {
        $this->assertSame($out, SepaService::text($in, 70));
    }

    public function testTextIsCut(): void
    {
        $this->assertSame('abc', SepaService::text('abc def', 4));
        $this->assertSame('Aeb', SepaService::text('Äbc', 3));
    }

    public function testRemittanceAlwaysKeepsTheSellerNumber(): void
    {
        $remittance = SepaService::remittance(str_repeat('x', 200), 123);
        $this->assertSame(140, strlen($remittance));
        $this->assertStringEndsWith(' Verkaeufer-Nr. 123', $remittance);
    }

    public function testAmount(): void
    {
        $this->assertSame('0.01', SepaService::amount(1));
        $this->assertSame('12.30', SepaService::amount(1230));
        $this->assertSame('1000.00', SepaService::amount(100000));
    }

    public function testClassify(): void
    {
        $seller = ['name' => 'Anna Smith', 'mail' => 'a@example.org', 'iban' => 'DE02 1203 0000 0000 2020 51'];
        $result = SepaService::classify([
            ['seller_id' => 5, 'amount' => 0] + $seller,
            ['seller_id' => 3, 'amount' => 500] + $seller,
            ['seller_id' => 4, 'amount' => -30] + $seller,
            ['seller_id' => 6, 'amount' => 500, 'name' => ''] + $seller,
            ['seller_id' => 7, 'amount' => 500, 'name' => '€€€'] + $seller,
            ['seller_id' => 8, 'amount' => 500, 'iban' => null] + $seller,
            ['seller_id' => 9, 'amount' => 500, 'iban' => 'DE02120300000000202052'] + $seller,
        ]);
        $this->assertSame([3], array_column($result['transfers'], 'seller_id'));
        $this->assertSame('DE02120300000000202051', $result['transfers'][0]['iban'], 'without spaces');
        $this->assertSame([
            4 => SepaService::SKIP_NO_BALANCE,
            5 => SepaService::SKIP_NO_BALANCE,
            6 => SepaService::SKIP_NO_NAME,
            7 => SepaService::SKIP_NO_NAME,
            8 => SepaService::SKIP_NO_IBAN,
            9 => SepaService::SKIP_NO_IBAN,
        ], array_column($result['skipped'], 'reason', 'seller_id'));
    }

    public function testPayeeIsTheNameOfTheTransfer(): void
    {
        $settlement = ['seller_id' => 3, 'name' => 'Anna Schmidt', 'payee' => 'Bernd Schmidt', 'mail' => 'a@example.org',
            'iban' => 'DE02120300000000202051', 'amount' => 700, 'items' => []];
        $this->assertSame(['name' => 'Bernd Schmidt', 'seller_id' => 3, 'mail' => 'a@example.org',
            'iban' => 'DE02120300000000202051', 'amount' => 700], SepaService::payee($settlement));
    }

    public function testExecutionDate(): void
    {
        $today = new DateTimeImmutable('2027-03-10');
        $this->assertTrue(SepaController::isValidExecutionDate('2027-03-10', $today), 'today');
        $this->assertTrue(SepaController::isValidExecutionDate('2028-03-10', $today), 'one year ahead');
        foreach (['2027-03-09', '2028-03-11', '2027-02-30', '10.03.2027', '2027-3-15', '', null, 20270315] as $invalid) {
            $this->assertFalse(SepaController::isValidExecutionDate($invalid, $today), var_export($invalid, true));
        }
    }

    public function testDebtorComplete(): void
    {
        $this->assertTrue(SepaService::isDebtorComplete(self::DEBTOR));
        $this->assertTrue(SepaService::isDebtorComplete(['bic' => null] + self::DEBTOR));
        $this->assertFalse(SepaService::isDebtorComplete(['name' => ''] + self::DEBTOR));
        $this->assertFalse(SepaService::isDebtorComplete(['iban' => null] + self::DEBTOR));
    }
}
