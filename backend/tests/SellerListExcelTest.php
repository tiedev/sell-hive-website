<?php

use PHPUnit\Framework\TestCase;

class SellerListExcelTest extends TestCase
{
    private static function item(bool $accepted, int $sales): array
    {
        return ['name' => 'Spiel', 'publisher' => '', 'price' => 1000, 'status' => '', 'accepted' => $accepted,
            'sales' => $sales, 'revenue' => 0, 'donation' => 0, 'listing_fee' => 0, 'sale_fee' => 0, 'fee' => 0];
    }

    private static function settlement(): array
    {
        return [
            'seller_id' => 47, 'name' => 'Anna Schmidt', 'first_name' => 'Anna', 'last_name' => 'Schmidt',
            'payee' => 'Bernd Schmidt', 'mail' => 'anna@example.org', 'iban' => 'DE89370400440532013000',
            'street' => 'Am Wall', 'house_number' => '12', 'zip' => '28195', 'city' => 'Bremen',
            // handed over and sold twice, handed over and sold, handed over and returned, not handed over
            'items' => [self::item(true, 2), self::item(true, 1), self::item(true, 0), self::item(false, 0)],
            'revenue' => 4000, 'donation' => 150, 'listing_fee' => 90, 'sale_fee' => 415, 'fee' => 505,
            'amount' => 4000 + 150 - 505,
        ];
    }

    public function testRow(): void
    {
        $this->assertSame([[
            47, 'Anna', 'Schmidt', 'Am Wall 12, 28195 Bremen', 'anna@example.org', 'Bernd Schmidt',
            'DE89 3704 0044 0532 0130 00',
            3, // handed over
            3, // sales
            41.5, // revenue with donations
            4.15, 0.9, 36.45,
            'Erloes Flohmarkt Verkaeufer-Nr. 47',
        ]], SellerListExcel::rows([self::settlement()], 'Erlös Flohmarkt'));
    }

    public function testColumnsMatchTheCells(): void
    {
        $this->assertCount(count(SellerListExcel::COLUMNS), SellerListExcel::rows([self::settlement()], 'x')[0]);
    }

    public function testAddressWithoutEmptyParts(): void
    {
        $empty = ['street' => '', 'house_number' => '', 'zip' => '', 'city' => ''];
        $this->assertSame('', SellerListExcel::address($empty));
        $this->assertSame('28195 Bremen', SellerListExcel::address(['zip' => '28195', 'city' => 'Bremen'] + $empty));
        $this->assertSame('Am Wall', SellerListExcel::address(['street' => 'Am Wall'] + $empty));
    }

    public function testIban(): void
    {
        $this->assertSame('AT61 1904 3002 3457 3201', SellerListExcel::iban('AT611904300234573201'));
        $this->assertSame('', SellerListExcel::iban(null));
    }

    public function testColumnNames(): void
    {
        $this->assertSame(['A', 'Z', 'AA', 'AZ', 'BA'], array_map([XlsxWriter::class, 'column'], [0, 25, 26, 51, 52]));
    }

    /** the parts of the xlsx file (with the ZIP extension of PHP, which the writer itself does not need) */
    private static function parts(string $xlsx): array
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $xlsx);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($file, ZipArchive::CHECKCONS));
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($file);
        return $parts;
    }

    public function testFileIsAZipWithWellFormedXml(): void
    {
        $parts = self::parts(SellerListExcel::build([self::settlement()], 'Erlös Flohmarkt'));
        $this->assertSame(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels',
            'xl/styles.xml', 'xl/worksheets/sheet1.xml'], array_keys($parts));
        foreach ($parts as $name => $xml) {
            $this->assertNotFalse(simplexml_load_string($xml), $name);
        }

        $sheet = simplexml_load_string($parts['xl/worksheets/sheet1.xml']);
        $this->assertCount(2, $sheet->sheetData->row);
        $this->assertSame('A1:N2', (string)$sheet->autoFilter['ref']);
        $header = $sheet->sheetData->row[0]->c;
        $this->assertSame('Verkäufer-Nr.', (string)$header[0]->is->t);
        $this->assertSame('Verwendungszweck', (string)$header[13]->is->t);
        $cells = $sheet->sheetData->row[1]->c;
        $this->assertSame('47', (string)$cells[0]->v);
        $this->assertSame('36.45', (string)$cells[12]->v);
        $this->assertSame((string)XlsxWriter::STYLE_EURO, (string)$cells[12]['s']);
        $this->assertSame("'Verkäufer'!\$A\$1:\$N\$2", (string)simplexml_load_string($parts['xl/workbook.xml'])->definedNames->definedName);
    }

    public function testTextIsEscapedAndNeverAFormula(): void
    {
        $columns = [['title' => 'Name', 'width' => 10], ['title' => 'Betrag', 'width' => 10, 'style' => XlsxWriter::STYLE_EURO]];
        $parts = self::parts(XlsxWriter::build('Liste', $columns, [['=HYPERLINK("x") <b> & "' . "\x07", -1.5], [null, 0]]));
        $sheet = simplexml_load_string($parts['xl/worksheets/sheet1.xml']);
        $cell = $sheet->sheetData->row[1]->c[0];
        $this->assertSame('inlineStr', (string)$cell['t']);
        $this->assertSame('=HYPERLINK("x") <b> & "', (string)$cell->is->t);
        $this->assertSame('-1.5', (string)$sheet->sheetData->row[1]->c[1]->v);
        // empty cells are left out, zero is a number
        $this->assertCount(1, $sheet->sheetData->row[2]->c);
        $this->assertSame('B3', (string)$sheet->sheetData->row[2]->c[0]['r']);
    }
}
