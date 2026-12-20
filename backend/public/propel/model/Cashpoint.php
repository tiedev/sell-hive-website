<?php

use Base\Cashpoint as BaseCashpoint;

/**
 * Cashpoint (admin page "Kassen") with its own secret for the cashpoint endpoints and optionally a SumUp Solo.
 */
class Cashpoint extends BaseCashpoint
{
    public function toFlatArray(): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['name'] = $this->getName();
        $array['secret'] = $this->getSecret();
        $array['sumup_reader_id'] = $this->getSumupReaderId();
        return $array;
    }
}
