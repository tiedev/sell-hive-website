<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettlementPdfTest extends TestCase
{
    private const TEXTS = [
        'organizer' => 'Bremer Volkshochschule · Faulenstraße 69, 28195 Bremen',
        'title' => 'Abrechnung Spieleflohmarkt',
        'notice' => 'Die VHS hat die Spiele in Ihrem Namen und für Ihre Rechnung verkauft.',
        'transfer_until' => '2027-03-01',
        'vat_percent' => 19,
    ];

    private static function item(string $name, int $price, string $status, int $revenue, int $listingFee, int $saleFee,
                                 int $donation = 0): array
    {
        return ['name' => $name, 'publisher' => '', 'price' => $price, 'status' => $status, 'sales' => 0,
            'revenue' => $revenue, 'donation' => $donation, 'listing_fee' => $listingFee, 'sale_fee' => $saleFee,
            'fee' => $listingFee + $saleFee];
    }

    private static function settlements(): array
    {
        return [
            SettlementReportService::summarize(
                ['seller_id' => 47, 'name' => 'Jörg Müller', 'first_name' => 'Jörg', 'last_name' => 'Müller', 'payee' => 'Jörg Müller',
                    'mail' => 'j@example.org', 'iban' => 'DE89370400440532013000',
                    'street' => 'Faulenstraße', 'house_number' => '69a', 'zip' => '28195', 'city' => 'Bremen'],
                [
                    self::item('Spiel A', 800, 'verkauft', 800, 24, 80),
                    self::item('Spiel D', 2200, 'zurückgegeben', 0, 66, 0),
                    self::item('Spiel E', 3000, 'verkauft', 3000, 90, 300, 200),
                ]),
            SettlementReportService::summarize(
                ['seller_id' => 5, 'name' => 'Anna Ohne-IBAN', 'first_name' => 'Anna', 'last_name' => 'Ohne-IBAN',
                    'payee' => 'Anna Ohne-IBAN', 'mail' => 'a@example.org', 'iban' => null],
                [self::item('Spiel F', 1000, 'verkauft', 1000, 30, 100)]),
        ];
    }

    /** number of pages (FPDF writes the MediaBox only for pages in the other orientation) */
    private static function pages(string $pdf): int
    {
        return preg_match_all('#/Type /Page\b(?!s)#', $pdf);
    }

    public function testSummarize(): void
    {
        $settlement = self::settlements()[0];
        $this->assertSame(3800, $settlement['revenue']);
        $this->assertSame(200, $settlement['donation']);
        $this->assertSame(180, $settlement['listing_fee']);
        $this->assertSame(380, $settlement['sale_fee']);
        $this->assertSame(560, $settlement['fee']);
        $this->assertSame(3800 + 200 - 560, $settlement['amount']);
        $this->assertCount(3, $settlement['items']);

        $empty = SettlementReportService::summarize(['seller_id' => 1, 'name' => '', 'mail' => 'x', 'iban' => null], []);
        $this->assertSame(0, $empty['amount']);
        $this->assertSame([], $empty['items']);
    }

    public static function states(): array
    {
        return [
            'sold once' => ['transfered', 1, 'verkauft'],
            'sold, no sale reported' => ['sold', 0, 'verkauft'],
            'sold three times' => ['sold', 3, 'verkauft (3×)'],
            'returned' => ['transfered', 0, 'zurückgegeben'],
            'labeled only' => ['labeled', 0, 'nicht abgegeben'],
            'created' => ['created', 0, 'nicht abgegeben'],
        ];
    }

    #[DataProvider('states')]
    public function testStatus(string $state, int $sales, string $expected): void
    {
        $this->assertSame($expected, SettlementReportService::status($state, $sales));
    }

    public function testFormats(): void
    {
        $this->assertSame('8,00 €', SettlementPdf::money(800));
        $this->assertSame('–2,04 €', SettlementPdf::money(-204));
        $this->assertSame('1.234,50 €', SettlementPdf::money(123450));
        $this->assertSame('0,00 €', SettlementPdf::money(0));
        $this->assertSame('047', SettlementPdf::sellerNumber(47));
        $this->assertSame('1234', SettlementPdf::sellerNumber(1234));
        $this->assertSame('DE89 3704 0044 0532 0130 00', SettlementPdf::iban('de89 370400440532013000'));
        $this->assertSame('', SettlementPdf::iban(null));
        $this->assertSame('01.03.2027', SettlementPdf::date('2027-03-01'));
        $this->assertSame(89, SettlementPdf::vat(560, 19)); // 89.41
        $this->assertSame(19, SettlementPdf::vat(119, 19));
        $this->assertSame(0, SettlementPdf::vat(560, 0));
        $this->assertSame('inkl. 19 % MwSt.', SettlementPdf::inclVat(19));
        $this->assertSame('', SettlementPdf::inclVat(0));
        $this->assertSame(37, SettlementPdf::vat(560, 7)); // 36.64
    }

    public function testClosingSentence(): void
    {
        $seller = ['name' => 'Jörg', 'iban' => 'DE89370400440532013000'];
        $this->assertSame('Wir überweisen den Betrag bis 01.03.2027 auf Ihr Konto IBAN DE89 3704 0044 0532 0130 00.',
            SettlementPdf::closingSentence($seller, null, '2027-03-01'));
        $this->assertSame('Wir überweisen den Betrag auf Ihr Konto IBAN DE89 3704 0044 0532 0130 00.',
            SettlementPdf::closingSentence($seller, null, null));
        $this->assertSame('Es ergibt sich kein Auszahlungsbetrag.',
            SettlementPdf::closingSentence($seller, SepaService::SKIP_NO_BALANCE, null));
        $this->assertSame('Für die Überweisung benötigen wir noch Ihre IBAN. Bitte teilen Sie uns diese mit.',
            SettlementPdf::closingSentence(['name' => 'Jörg', 'iban' => 'DE00'], SepaService::SKIP_NO_IBAN, null));
        $this->assertSame('Für die Überweisung benötigen wir noch Ihren Namen und Ihre IBAN. Bitte teilen Sie uns diese mit.',
            SettlementPdf::closingSentence(['name' => '', 'iban' => null], SepaService::SKIP_NO_NAME, null));
    }

    public function testAddress(): void
    {
        $this->assertSame(['Jörg Müller', 'Faulenstraße 69a', '28195 Bremen'], SettlementPdf::address(self::settlements()[0]));
        // without profile: the mail
        $this->assertSame(['a@example.org'], SettlementPdf::address(['name' => '', 'mail' => 'a@example.org']));
        $this->assertSame(['Anna', '28195 Bremen'],
            SettlementPdf::address(['name' => 'Anna', 'mail' => 'a', 'street' => '', 'house_number' => '', 'zip' => '28195', 'city' => 'Bremen']));
    }

    public function testReasonText(): void
    {
        $this->assertSame('', SettlementPdf::reasonText(null));
        $this->assertSame('', SettlementPdf::reasonText(SepaService::SKIP_NO_BALANCE)); // only the dash instead of the amount
        $this->assertStringContainsString('IBAN fehlt', SettlementPdf::reasonText(SepaService::SKIP_NO_IBAN));
        $this->assertStringContainsString('Name fehlt', SettlementPdf::reasonText(SepaService::SKIP_NO_NAME));
    }

    public function testReasonsAsInSepaExport(): void
    {
        $this->assertSame([5 => SepaService::SKIP_NO_IBAN], SettlementPdfController::reasons(self::settlements()));
    }

    public function testPdf(): void
    {
        $settlements = self::settlements();
        $reasons = SettlementPdfController::reasons($settlements);
        $pdf = new SettlementPdf(self::TEXTS, '2027-02-20', false);
        $pdf->addOverview($settlements, $reasons);
        foreach ($settlements as $settlement) {
            $pdf->addSeller($settlement, $reasons[$settlement['seller_id']] ?? null);
        }
        $out = $pdf->output();

        $this->assertStringStartsWith('%PDF-', $out);
        // overview landscape, then one portrait page per seller
        $this->assertSame(1, substr_count($out, '/MediaBox [0 0 841.89 595.28]'));
        $this->assertSame(3, self::pages($out));

        $text = mb_convert_encoding($out, 'UTF-8', 'Windows-1252');
        // parentheses are escaped in the PDF
        foreach ([
                     'Abrechnung – Übersicht aller Verkäufer', 'Summe \\(2 Verkäufer\\)', 'DE89 3704 0044 0532 0130 00',
                     'Hinweis: IBAN fehlt oder ist ungültig', 'Anbieter/in Nr. 047 · Datum: 20.02.2027',
                     'Faulenstraße 69a', '28195 Bremen', 'MwSt. 19 %', '\\(inkl. 19 % MwSt.\\)', '0,89 €', '0,21 €', '1,10 €', 'Spiel D', 'zurückgegeben',
                     'zuzüglich Spenden', 'abzüglich Einstellgebühren \\(inkl. 19 % MwSt.\\)', 'abzüglich Verkaufsprovision \\(inkl. 19 % MwSt.\\)', '–3,80 €', 'Auszahlungsbetrag',
                     '34,40 €', 'bis 01.03.2027 auf Ihr Konto', 'Bremer Volkshochschule · Faulenstraße 69, 28195 Bremen',
                     'benötigen wir noch Ihre IBAN',
                 ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('kein Guthaben', $text);
        $this->assertStringNotContainsString('(Hinweis) Tj', $text);
    }

    public function testWithoutVat(): void
    {
        $pdf = new SettlementPdf(['vat_percent' => 0] + self::TEXTS, '2027-02-20', false);
        $pdf->addOverview(self::settlements(), []);
        $pdf->addSeller(self::settlements()[0], null);
        $out = $pdf->output();
        $this->assertStringNotContainsString('MwSt.', $out);
        $this->assertStringContainsString('(abzüglich Verkaufsprovision)', mb_convert_encoding($out, 'UTF-8', 'Windows-1252'));
        $this->assertStringContainsString('(Einstellgeb', $out);
    }

    public function testLongNamesAreCut(): void
    {
        $settlement = SettlementReportService::summarize(
            ['seller_id' => 1, 'name' => 'N', 'mail' => 'x', 'iban' => null],
            [self::item(str_repeat('Sehr langer Spielname ', 10), 100, 'verkauft', 100, 0, 0)]);
        $pdf = new SettlementPdf(self::TEXTS, '2027-02-20', false);
        $pdf->addSeller($settlement, SepaService::SKIP_NO_IBAN);
        $out = $pdf->output();
        $this->assertStringContainsString(chr(133), $out); // ellipsis
        $this->assertStringNotContainsString(rtrim(str_repeat('Sehr langer Spielname ', 10)), $out);
    }

    public function testManyItemsContinueOnNextPage(): void
    {
        $items = array();
        for ($i = 1; $i <= 60; $i++) {
            $items[] = self::item('Spiel ' . $i, 100, 'verkauft', 100, 0, 0);
        }
        $settlement = SettlementReportService::summarize(['seller_id' => 1, 'name' => 'N', 'mail' => 'x', 'iban' => null], $items);
        $pdf = new SettlementPdf(self::TEXTS, '2027-02-20', false);
        $pdf->addSeller($settlement, SepaService::SKIP_NO_IBAN);
        $out = $pdf->output();
        $this->assertGreaterThanOrEqual(2, self::pages($out));
        $this->assertStringNotContainsString('/MediaBox [0 0 841.89 595.28]', $out);
        $this->assertStringContainsString('Spiel 60', $out);
        $this->assertStringContainsString('60,00', $out);
    }
}
