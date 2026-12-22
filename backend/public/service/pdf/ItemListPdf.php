<?php

class ItemListPdf extends UserPdf
{
    private $items;
    private FeeService $fees;

    public function __construct($logger, FeeService $fees)
    {
        parent::__construct($logger, 'liste');
        $this->fees = $fees;
    }

    public function initItems(): void
    {
        $this->logger->debug('load all items for seller');
        $this->items = $this->seller->getItems();
    }

    public function generate(): string
    {
        $pdf = $this->initPdf();

        $x = 1;
        $i = 1;

        $this->addHeader($pdf);

        // listing fee in cent, from the fee rules (see FeeService); the sale fee is only due for sold items
        $fee = 0;

        foreach ($this->items as $item) {
            if ($i % 2) {
                $pdf->Rect(0, 21 + $i * 6.5, 300, 6.5, 'F');
            }

            $fee += $this->fees->feeFor($item->getPrice(), FeeRule::TYPE_LISTING, $this->seller->getListingFeePercent());

            $pdf->SetXY(12, 20 + $i * 6.5);
            $pdf->SetFont('Arial', '', 12);
            $pdf->Cell(40, 10, $x);

            $pdf->SetXY(20, 20 + $i * 6.5);
            $pdf->Cell(40, 10, $item->getId());

            $pdf->SetXY(40, 20 + $i * 6.5);
            $pdf->Cell(40, 10, $item->getNameForPdf());

            $pdf->SetXY(160, 20 + $i * 6.5);
            $pdf->Cell(40, 10, $item->getPriceForPdf(), 0, 0, 'R');
            $x++;
            $i++;

            if ($i >= 39) {
                $i = 0;
                $pdf->AddPage();
                $this->addHeader($pdf);
            }
        }

        $pdf->SetXY(20, 280);
        $pdf->Cell(40, 10,
            mb_convert_encoding('Einstellgebühr bei Annahme aller Spiele: ' . number_format($fee / 100, 2, ',', '.'), 'ISO-8859-1', 'UTF-8')
            . ' ' . chr(128)
            . ($this->hasSaleFee() ? mb_convert_encoding(' (zzgl. Verkaufsgebühr für verkaufte Spiele)', 'ISO-8859-1', 'UTF-8') : ''));

        return $this->closePdf($pdf);
    }

    private function hasSaleFee(): bool
    {
        foreach ($this->fees->getRules() as $rule) {
            if ($rule->getType() === FeeRule::TYPE_SALE) {
                return true;
            }
        }
        return false;
    }

    private function addHeader($pdf): void
    {
        $pdf->SetXY(12, 10);
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'Spiele-Liste / Flohmarkt Bremer Spiele-Tage vom ' . date('d.m.Y'));
        $pdf->SetXY(12, 15);
        $pdf->Cell(40, 10, mb_convert_encoding('Verkäufer: ' . $this->seller->getId() . ' - ' . $this->seller->getDisplayName(), 'ISO-8859-1', 'UTF-8'));
    }
}
