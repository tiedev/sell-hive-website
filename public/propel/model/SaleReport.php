<?php

use Base\SaleReport as BaseSaleReport;

/**
 * Sales log: one call of the cashpoint reporting sold items (confirm/sold).
 */
class SaleReport extends BaseSaleReport
{
    public function toFlatArray(): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['reported_at'] = $this->getReportedAt('c');
        $array['client_ip'] = $this->getClientIp();
        $array['items'] = array();
        foreach ($this->getSaleReportItems() as $item) {
            $array['items'][] = $item->toFlatArray();
        }
        return $array;
    }
}
