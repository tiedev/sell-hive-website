<?php

use Base\Item as BaseItem;
use Map\ItemTableMap;

/**
 * Skeleton subclass for representing a row from the 'item' table.
 *
 *
 *
 * You should add additional methods to this class to meet the
 * application requirements.  This class will only be generated as
 * long as it does not already exist in the output directory.
 *
 */
class Item extends BaseItem
{
    public function toFlatArray(): array
    {
        $array = array();
        $array['id'] = $this->getId();
        $array['barcode_id'] = $this->getBarcodeId();
        $array['seller'] = $this->getFkSellerId();
        $array['name'] = $this->getName();
        $array['publisher'] = $this->getPublisher();
        $array['price'] = $this->getPrice();
        $array['boxed_as_new'] = $this->getBoxedAsNew();
        $array['labeled'] = $this->isLabeled();
        $array['transfered'] = $this->isTransfered();
        $array['sold'] = $this->isSold();
        $array['donation'] = $this->getDonation();
        $array['multi_sale'] = $this->getMultiSale();
        $array['state'] = $this->getState();
        return $array;
    }

    public function getBarcodeId(): string
    {
        $year = date("Y");
        $prefixOfTheYear = chr($year - 1953);
        return $prefixOfTheYear . $this->getId();
    }

    public function getNameForPdf(): string
    {
        return substr(mb_convert_encoding($this->getName() . ' (' . $this->getPublisher() . ')', 'ISO-8859-1', 'UTF-8'), 0, 60);
    }

    public function getPriceForPdf(): string
    {
        return sprintf('%01.2f', $this->getPrice() / 100) . ' ' . chr(128);
    }

    public function isLabeled(): bool
    {
        return isset($this->labeled);
    }

    public function isTransfered(): bool
    {
        return isset($this->transfered);
    }

    public function isSold(): bool
    {
        return isset($this->sold);
    }

    /**
     * the cashpoint may report a donation with a sale: marked by the seller and enabled for the seller by the admin
     */
    public function acceptsDonation(): bool
    {
        return $this->getDonation() && $this->getSeller()->getDonationEnabled();
    }

    /**
     * the item can be sold more than once: marked by the seller and enabled for the seller by the admin
     */
    public function canBeSoldAgain(): bool
    {
        return $this->getMultiSale() && $this->getSeller()->getMultiSaleEnabled();
    }

    public function setLabeledToNull(): void
    {
        $this->labeled = null;
        $this->modifiedColumns[ItemTableMap::COL_LABELED] = true;
    }

    /** fields of POST /backend/item/{id} */
    public const EDIT_FIELDS = ['name', 'publisher', 'price', 'boxed_as_new', 'donation', 'multi_sale', 'unlabel'];

    /**
     * Whether the given fields of an item in this state may be changed: everything as long as it is not labeled
     * (created), only removing the label (to print it again) while it is labeled, nothing once it is handed over or
     * sold. The label and the cashpoint know name and price, so they must not change anymore.
     *
     * @param string[] $fields
     */
    public static function isChangeAllowed(string $state, array $fields): bool
    {
        $fields = array_values(array_intersect($fields, self::EDIT_FIELDS));
        return match ($state) {
            'created' => true,
            'labeled' => array_diff($fields, ['unlabel']) === [],
            default => $fields === [],
        };
    }

    public function getState(): string
    {
        if ($this->isSold()) {
            return 'sold';
        } elseif ($this->isTransfered()) {
            return 'transfered';
        } elseif ($this->isLabeled()) {
            return 'labeled';
        } else {
            return 'created';
        }
    }
}
