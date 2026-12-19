<?php

namespace Entity;

/**
 * @OA\Schema(@OA\Xml(name="Item"))
 */
class Item
{
    /**
     * @OA\Property()
     * @var int
     */
    public $id;

    /**
     * @OA\Property(description="id with the configured prefix, as printed in the barcode")
     * @var string
     */
    public $barcode_id;

    /**
     * @OA\Property(description="seller id")
     * @var int
     */
    public $seller;

    /**
     * @OA\Property()
     * @var string
     */
    public $name;

    /**
     * @OA\Property(description="publisher or author", nullable=true)
     * @var string
     */
    public $publisher;

    /**
     * @OA\Property(description="cent")
     * @var int
     */
    public $price;

    /**
     * @OA\Property(default=false)
     * @var bool
     */
    public $boxed_as_new;

    /**
     * @OA\Property(default=false)
     * @var bool
     */
    public $labeled;

    /**
     * @OA\Property(default=false)
     * @var bool
     */
    public $transfered;

    /**
     * @var bool
     * Is item sold?
     * @OA\Property(default=false)
     */
    public $sold;

    /**
     * the cashpoint may report a donation (in cent, in addition to the price) with a sale of this item
     * @OA\Property(default=false)
     * @var bool
     */
    public $donation;

    /**
     * the item can be sold more than once (e.g. self-made items): each report of the cashpoint is a sale
     * @OA\Property(default=false)
     * @var bool
     */
    public $multi_sale;

    /**
     * current item state
     * @OA\Property(enum={"created", "labeled", "transfered", "sold"})
     * @var string
     */
    public $state;

    public function __construct($item)
    {
        $this->id = $item->getId();
        $this->barcode_id = $item->getBarcodeId();
        $this->seller = $item->getFkSellerId();
        $this->name = $item->getName();
        $this->publisher = $item->getPublisher();
        $this->price = $item->getPrice();
        $this->boxed_as_new = $item->getBoxedAsNew();
        $this->labeled = $item->isLabeled();
        $this->transfered = $item->isTransfered();
        $this->sold = $item->isSold();
        $this->donation = $item->getDonation();
        $this->multi_sale = $item->getMultiSale();
        $this->state = $item->getState();
    }
}
