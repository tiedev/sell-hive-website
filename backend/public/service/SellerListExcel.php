<?php

/**
 * Excel list of the sellers for the payout (page "Verkaufslog"): one row per seller with items, with address, bank
 * account, numbers of items and the amounts of the settlement (as on the page "Abrechnung", in the settlement PDF and
 * in the SEPA export).
 */
class SellerListExcel
{
    /** header, width and style of the columns, in the order of the cells of rows() */
    public const COLUMNS = [
        ['title' => 'Verkäufer-Nr.', 'width' => 13, 'style' => XlsxWriter::STYLE_INTEGER],
        ['title' => 'Vorname', 'width' => 16],
        ['title' => 'Nachname', 'width' => 16],
        ['title' => 'Adresse', 'width' => 40],
        ['title' => 'E-Mail', 'width' => 32],
        ['title' => 'Kontoinhaber', 'width' => 26],
        ['title' => 'IBAN', 'width' => 29],
        ['title' => 'Anzahl abgegebener Spiele', 'width' => 12, 'style' => XlsxWriter::STYLE_INTEGER],
        ['title' => 'Anzahl verkaufter Spiele', 'width' => 12, 'style' => XlsxWriter::STYLE_INTEGER],
        ['title' => 'Verkaufserlös (brutto)', 'width' => 15, 'style' => XlsxWriter::STYLE_EURO],
        ['title' => 'Verkaufsprovision', 'width' => 15, 'style' => XlsxWriter::STYLE_EURO],
        ['title' => 'Einstellgebühr', 'width' => 15, 'style' => XlsxWriter::STYLE_EURO],
        ['title' => 'Auszahlungsbetrag', 'width' => 15, 'style' => XlsxWriter::STYLE_EURO],
        ['title' => 'Verwendungszweck', 'width' => 40],
    ];

    /**
     * @param array $settlements from SettlementReportService::settlements()
     * @param string $remittance text of the remittance information (setting sepa_remittance), as in the SEPA export
     * @return string the xlsx file
     */
    public static function build(array $settlements, string $remittance): string
    {
        return XlsxWriter::build('Verkäufer', self::COLUMNS, self::rows($settlements, $remittance));
    }

    /**
     * Cells per seller, amounts in euro. The gross revenue contains the donations, so that revenue - sale fees -
     * listing fees = payout (negative if the fees are higher).
     */
    public static function rows(array $settlements, string $remittance): array
    {
        $rows = [];
        foreach ($settlements as $settlement) {
            $items = $settlement['items'];
            $rows[] = [
                $settlement['seller_id'],
                $settlement['first_name'],
                $settlement['last_name'],
                self::address($settlement),
                $settlement['mail'],
                $settlement['payee'],
                self::iban($settlement['iban']),
                count(array_filter($items, fn($item) => $item['accepted'])),
                array_sum(array_column($items, 'sales')),
                self::euro($settlement['revenue'] + $settlement['donation']),
                self::euro($settlement['sale_fee']),
                self::euro($settlement['listing_fee']),
                self::euro($settlement['amount']),
                SepaService::remittance($remittance, $settlement['seller_id']),
            ];
        }
        return $rows;
    }

    /** "Am Wall 12, 28195 Bremen", without the empty parts */
    public static function address(array $seller): string
    {
        $lines = [
            trim($seller['street'] . ' ' . $seller['house_number']),
            trim($seller['zip'] . ' ' . $seller['city']),
        ];
        return implode(', ', array_filter($lines, fn($line) => $line !== ''));
    }

    /** IBAN in groups of four, as printed on bank cards */
    public static function iban(?string $iban): string
    {
        return trim(chunk_split(strtoupper(preg_replace('/\s+/', '', (string)$iban)), 4, ' '));
    }

    private static function euro(int $cent): float
    {
        return $cent / 100;
    }
}
