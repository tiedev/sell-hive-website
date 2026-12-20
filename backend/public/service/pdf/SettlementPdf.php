<?php

/**
 * Settlement PDF of the admin: an overview of all sellers (landscape) and / or one settlement per seller (portrait,
 * each starting on a new page, so it can be handed out to the seller). Generated in memory, never stored.
 */
class SettlementPdf
{
    private const MARGIN = 15;
    private const HEAD_FILL = [31, 56, 100];
    private const SUM_FILL = [232, 238, 247];
    private const BORDER = [180, 198, 231];
    private const NOTE_COLOR = [176, 42, 55];

    private FPDF $pdf;
    private array $texts;
    private string $today;

    /**
     * @param array $texts organizer, title, notice, transfer_until (Y-m-d or null), vat_percent (int, 0: no
     *     VAT column), from the settings
     * @param string $today Y-m-d, date of the settlement
     * @param bool $compress false: uncompressed (readable text, for tests)
     */
    public function __construct(array $texts, string $today, bool $compress = true)
    {
        $this->texts = $texts;
        $this->today = $today;
        $this->pdf = new FPDF('P', 'mm', 'A4');
        $this->pdf->SetCompression($compress);
        $this->pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->SetLineWidth(0.2);
        $this->pdf->SetTitle($texts['title'] !== '' ? $texts['title'] : 'Abrechnung', true);
        $this->pdf->SetCreator('Sell-Hive', true);
    }

    /**
     * Table of all sellers (landscape), on as many pages as needed.
     *
     * @param array $settlements from SettlementReportService::settlements()
     * @param array $reasons seller id => reason without transfer (SepaService::SKIP_*), missing: transfer; a missing
     *     name or IBAN is shown in a line below the seller, no balance only by the dash instead of the transfer amount
     */
    public function addOverview(array $settlements, array $reasons): void
    {
        $withDonations = array_sum(array_column($settlements, 'donation')) > 0;
        $vatPercent = $this->texts['vat_percent'];
        $inclVat = $vatPercent > 0 ? "\n(" . self::inclVat($vatPercent) . ')' : '';
        $columns = [['Nr.', 14, 'R'], ['Name', 0, 'L'], ['IBAN', 50, 'L'], ['Umsatz', 25, 'R']];
        if ($withDonations) {
            $columns[] = ['Spenden', 23, 'R'];
        }
        array_push($columns, ['Einstellgebühren' . $inclVat, 32, 'R'], ['Verkaufsprovision' . $inclVat, 32, 'R']);
        if ($vatPercent > 0) {
            $columns[] = ['MwSt. ' . $vatPercent . ' %', 24, 'R'];
        }
        $columns[] = ['Überweisung', 26, 'R'];
        $width = 297 - 2 * self::MARGIN;
        $columns[1][1] = $width - array_sum(array_column($columns, 1));

        $this->pdf->AddPage('L');
        $this->pdf->SetFont('Arial', 'B', 14);
        $this->pdf->Cell(0, 8, self::enc('Abrechnung – Übersicht aller Verkäufer'), 0, 1);
        $this->pdf->SetFont('Arial', '', 10);
        $this->pdf->Cell(0, 5, self::enc(self::join([$this->texts['title'], 'Datum: ' . self::date($this->today)])), 0, 1);
        if ($this->texts['organizer'] !== '') {
            $this->pdf->Cell(0, 5, self::enc($this->texts['organizer']), 0, 1);
        }
        $this->pdf->Ln(4);
        $this->tableHead($columns, 9, 7);

        $sums = ['revenue' => 0, 'donation' => 0, 'listing_fee' => 0, 'sale_fee' => 0, 'vat' => 0, 'transfer' => 0];
        foreach ($settlements as $settlement) {
            if ($this->pdf->GetY() > 210 - self::MARGIN - 20) {
                $this->pdf->AddPage('L');
                $this->tableHead($columns, 9, 7);
            }
            $reason = $reasons[$settlement['seller_id']] ?? null;
            $transfer = $reason === null ? $settlement['amount'] : 0;
            $row = [
                self::sellerNumber($settlement['seller_id']),
                $settlement['name'] !== '' ? $settlement['name'] : $settlement['mail'],
                self::iban($settlement['iban']),
                self::money($settlement['revenue']),
            ];
            if ($withDonations) {
                $row[] = self::money($settlement['donation']);
            }
            $vat = self::vat($settlement['listing_fee'] + $settlement['sale_fee'], $vatPercent);
            array_push($row, self::money($settlement['listing_fee']), self::money($settlement['sale_fee']));
            if ($vatPercent > 0) {
                $row[] = self::money($vat);
            }
            $row[] = $reason === null ? self::money($transfer) : '–';
            $this->tableRow($columns, $row, 9, 7);

            $note = self::reasonText($reason);
            if ($note !== '') {
                $this->noteRow($columns, $note);
            }

            foreach (['revenue', 'donation', 'listing_fee', 'sale_fee'] as $key) {
                $sums[$key] += $settlement[$key];
            }
            $sums['vat'] += $vat;
            $sums['transfer'] += $transfer;
        }

        $row = ['', 'Summe (' . count($settlements) . ' Verkäufer)', '', self::money($sums['revenue'])];
        if ($withDonations) {
            $row[] = self::money($sums['donation']);
        }
        array_push($row, self::money($sums['listing_fee']), self::money($sums['sale_fee']));
        if ($vatPercent > 0) {
            $row[] = self::money($sums['vat']);
        }
        $row[] = self::money($sums['transfer']);
        $this->tableRow($columns, $row, 9, 7, true);
    }

    /** hint below the row of a seller, across all columns but the number */
    private function noteRow(array $columns, string $note): void
    {
        $this->pdf->SetFont('Arial', 'I', 8);
        $this->pdf->SetDrawColor(...self::BORDER);
        $this->pdf->SetTextColor(...self::NOTE_COLOR);
        $rest = array_sum(array_column($columns, 1)) - $columns[0][1];
        $this->pdf->Cell($columns[0][1], 5.5, '', 1);
        $this->pdf->Cell($rest, 5.5, $this->fit(self::enc($note), $rest - 2), 1, 1);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Settlement of one seller (portrait), starting on a new page.
     *
     * @param array $settlement from SettlementReportService::settlements()
     * @param string|null $reason why there is no transfer (SepaService::SKIP_*), null: transfer
     */
    public function addSeller(array $settlement, ?string $reason): void
    {
        $pdf = $this->pdf;
        $width = 210 - 2 * self::MARGIN;
        $pdf->AddPage('P');

        $pdf->SetFont('Arial', '', 11);
        if ($this->texts['organizer'] !== '') {
            $pdf->MultiCell($width, 6, self::enc($this->texts['organizer']), 0, 'L');
        }
        if ($this->texts['title'] !== '') {
            $pdf->SetFont('Arial', 'B', 11);
            $pdf->MultiCell($width, 6, self::enc($this->texts['title']), 0, 'L');
            $pdf->SetFont('Arial', '', 11);
        }
        $pdf->MultiCell($width, 6, self::enc(self::join(['Anbieter/in Nr. ' . self::sellerNumber($settlement['seller_id']),
            'Datum: ' . self::date($this->today)])), 0, 'L');

        // address of the seller (page "Meine Daten"), the mail if there is no name
        $pdf->Ln(4);
        foreach (self::address($settlement) as $line) {
            $pdf->MultiCell($width, 5.5, self::enc($line), 0, 'L');
        }
        $pdf->Ln(5);

        $columns = [['Spiel', 112, 'L'], ['Preis', 30, 'R'], ['Status', $width - 142, 'L']];
        $this->tableHead($columns, 11, 9);
        foreach ($settlement['items'] as $item) {
            if ($pdf->GetY() > 297 - self::MARGIN - 10) {
                $pdf->AddPage('P');
                $this->tableHead($columns, 11, 9);
            }
            $this->tableRow($columns, [$item['name'], self::money($item['price']), $item['status']], 11, 8);
        }
        if (!$settlement['items']) {
            $pdf->SetFont('Arial', 'I', 11);
            $pdf->Cell($width, 8, self::enc('Keine Spiele eingetragen.'), 1, 1);
        }

        // notice, sums and closing sentence stay together on one page
        if ($pdf->GetY() > 297 - self::MARGIN - 75) {
            $pdf->AddPage('P');
        }
        $pdf->Ln(3);
        $pdf->SetFont('Arial', '', 11);
        if ($this->texts['notice'] !== '') {
            $pdf->MultiCell($width, 6, self::enc($this->texts['notice']), 0, 'L');
            $pdf->Ln(3);
        }

        $columns = [['', $width - 40, 'L'], ['', 40, 'R']];
        $this->tableRow($columns, ['Verkaufserlöse', self::money($settlement['revenue'])], 11, 8);
        if ($settlement['donation'] > 0) {
            $this->tableRow($columns, ['zuzüglich Spenden', self::money($settlement['donation'])], 11, 8);
        }
        $inclVat = self::inclVat($this->texts['vat_percent']);
        $inclVat = $inclVat !== '' ? ' (' . $inclVat . ')' : '';
        $this->tableRow($columns, ['abzüglich Einstellgebühren' . $inclVat, self::money(-$settlement['listing_fee'])], 11, 8);
        $this->tableRow($columns, ['abzüglich Verkaufsprovision' . $inclVat, self::money(-$settlement['sale_fee'])], 11, 8);
        $this->tableRow($columns, [$settlement['amount'] > 0 ? 'Auszahlungsbetrag' : 'Saldo',
            self::money($settlement['amount'])], 11, 8, true);

        $pdf->Ln(3);
        $pdf->SetFont('Arial', '', 11);
        $pdf->MultiCell($width, 6, self::enc(self::closingSentence($settlement, $reason, $this->texts['transfer_until'])), 0, 'L');
    }

    /** the PDF as string */
    public function output(): string
    {
        return $this->pdf->Output('S');
    }

    /**
     * header row; a title with "\n" has more lines: the first bold, the others smaller, e.g. "(inkl. 19 % MwSt.)"
     */
    private function tableHead(array $columns, int $size, float $height): void
    {
        $lineHeight = $size * 0.45;
        $lines = max(array_map(fn($column) => substr_count($column[0], "\n") + 1, $columns));
        $rowHeight = $lines > 1 ? $lines * $lineHeight + 2 : $height;
        $this->pdf->SetFillColor(...self::HEAD_FILL);
        $this->pdf->SetDrawColor(...self::BORDER);
        $this->pdf->SetTextColor(255, 255, 255);
        $y = $this->pdf->GetY();
        foreach ($columns as [$title, $width]) {
            $x = $this->pdf->GetX();
            $this->pdf->Cell($width, $rowHeight, '', 1, 0, 'C', true);
            $parts = explode("\n", $title);
            $top = $y + ($rowHeight - count($parts) * $lineHeight) / 2;
            foreach ($parts as $i => $part) {
                $this->pdf->SetFont('Arial', $i === 0 ? 'B' : '', $i === 0 ? $size : $size - 1.5);
                $this->pdf->SetXY($x, $top + $i * $lineHeight);
                $this->pdf->Cell($width, $lineHeight, self::enc($part), 0, 0, 'C');
            }
            $this->pdf->SetXY($x + $width, $y);
        }
        $this->pdf->SetXY(self::MARGIN, $y + $rowHeight);
        $this->pdf->SetTextColor(0, 0, 0);
    }

    private function tableRow(array $columns, array $values, int $size, float $height, bool $sum = false): void
    {
        $this->pdf->SetFont('Arial', $sum ? 'B' : '', $size);
        $this->pdf->SetFillColor(...self::SUM_FILL);
        $this->pdf->SetDrawColor(...self::BORDER);
        foreach ($columns as $i => [, $width, $align]) {
            $text = $this->fit(self::enc($values[$i]), $width - 2);
            $this->pdf->Cell($width, $height, $text, 1, 0, $align, $sum);
        }
        $this->pdf->Ln();
    }

    /** text shortened with … to fit into the width (in the current font) */
    private function fit(string $text, float $width): string
    {
        if ($this->pdf->GetStringWidth($text) <= $width) {
            return $text;
        }
        $ellipsis = chr(133);
        while ($text !== '' && $this->pdf->GetStringWidth($text . $ellipsis) > $width) {
            $text = substr($text, 0, -1);
        }
        return rtrim($text) . $ellipsis;
    }

    /** UTF-8 to the encoding of the FPDF core fonts (Windows-1252) */
    public static function enc(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /** cent as German amount, negative with en dash: -204 -> "–2,04 €" */
    public static function money(int $cent): string
    {
        return ($cent < 0 ? '–' : '') . number_format(abs($cent) / 100, 2, ',', '.') . ' €';
    }

    /** Y-m-d -> d.m.Y */
    public static function date(string $date): string
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('d.m.Y');
    }

    /** "inkl. 19 % MwSt.", '' at 0 %: addition to the fees in the overview and the settlements */
    public static function inclVat(int $percent): string
    {
        return $percent > 0 ? 'inkl. ' . $percent . ' % MwSt.' : '';
    }

    /** VAT contained in a gross amount in cent, rounded: 119 at 19 % -> 19 */
    public static function vat(int $grossCent, int $percent): int
    {
        return $percent > 0 ? (int)round($grossCent * $percent / (100 + $percent)) : 0;
    }

    /** seller number with at least three digits: 47 -> "047" */
    public static function sellerNumber(int $id): string
    {
        return str_pad((string)$id, 3, '0', STR_PAD_LEFT);
    }

    /** IBAN in groups of four, '' if none */
    public static function iban(?string $iban): string
    {
        $iban = strtoupper(preg_replace('/\s+/', '', (string)$iban));
        return trim(chunk_split($iban, 4, ' '));
    }

    /** hint of the overview below a seller without transfer because of missing data, '' otherwise (also no balance) */
    public static function reasonText(?string $reason): string
    {
        return match ($reason) {
            SepaService::SKIP_NO_NAME => 'Hinweis: Name fehlt – keine Überweisung, bitte beim Verkäufer erfragen',
            SepaService::SKIP_NO_IBAN => 'Hinweis: IBAN fehlt oder ist ungültig – keine Überweisung, bitte beim Verkäufer erfragen',
            default => '',
        };
    }

    /** last sentence of the settlement of a seller: the transfer, or why there is none */
    public static function closingSentence(array $settlement, ?string $reason, ?string $transferUntil): string
    {
        if ($reason === null) {
            $until = $transferUntil !== null ? ' bis ' . self::date($transferUntil) : '';
            return 'Wir überweisen den Betrag' . $until . ' auf Ihr Konto IBAN ' . self::iban($settlement['iban']) . '.';
        }
        if ($reason === SepaService::SKIP_NO_BALANCE) {
            return 'Es ergibt sich kein Auszahlungsbetrag.';
        }
        $missing = array();
        if (SepaService::text($settlement['name'], 70) === '') {
            $missing[] = 'Ihren Namen';
        }
        if (!SellerProfileValidator::isValidIban(strtoupper(preg_replace('/\s+/', '', (string)$settlement['iban'])))) {
            $missing[] = 'Ihre IBAN';
        }
        return 'Für die Überweisung benötigen wir noch ' . implode(' und ', $missing ?: ['Ihre Kontodaten'])
            . '. Bitte teilen Sie uns diese mit.';
    }

    /** lines of the address: name (or mail), street with house number, zip with city; empty lines left out */
    public static function address(array $settlement): array
    {
        $lines = [
            $settlement['name'] !== '' ? $settlement['name'] : $settlement['mail'],
            trim(($settlement['street'] ?? '') . ' ' . ($settlement['house_number'] ?? '')),
            trim(($settlement['zip'] ?? '') . ' ' . ($settlement['city'] ?? '')),
        ];
        return array_values(array_filter($lines, fn($line) => $line !== ''));
    }

    /** the non-empty parts, separated by a middle dot */
    private static function join(array $parts): string
    {
        return implode(' · ', array_filter($parts, fn($part) => $part !== ''));
    }
}
