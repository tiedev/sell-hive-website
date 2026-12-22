<?php

/**
 * Settlement of the sellers for the admin: items with status and the sums as on the page "Abrechnung" (revenue,
 * donations, listing and sale fees, balance = revenue + donations - fees). Base of the SEPA export and of the
 * settlement PDF, so both always show the same amounts.
 */
class SettlementReportService
{
    private FeeService $fees;

    public function __construct(FeeService $fees)
    {
        $this->fees = $fees;
    }

    /**
     * @param int|null $sellerId only this seller (also without items), null: every seller with items
     * @return array[] by seller id ascending: seller_id, name, first_name, last_name, payee (account holder,
     *     else name), mail, iban, street, house_number, zip, city, items (name, publisher, price, status, accepted (handed
     *     over or sold), sales, revenue), revenue, donation, listing_fee, sale_fee, fee, amount (cent)
     */
    public function settlements(?int $sellerId = null): array
    {
        $rules = $this->fees->getRules();

        $itemQuery = ItemQuery::create()->orderById();
        $saleQuery = ItemSaleQuery::create()->orderById();
        if ($sellerId !== null) {
            $itemQuery->filterByFkSellerId($sellerId);
            $saleQuery->useItemQuery()->filterByFkSellerId($sellerId)->endUse();
        }

        // every sale: item id -> [[price, donation], ...]
        $salesByItem = array();
        foreach ($saleQuery->find() as $sale) {
            $salesByItem[$sale->getFkItemId()][] = [$sale->getPrice(), $sale->getDonation()];
        }

        $itemsBySeller = array();
        foreach ($itemQuery->find() as $item) {
            $settled = FeeService::settleItem($item->getPrice(), $salesByItem[$item->getId()] ?? [], $rules, $item->isTransfered(),
                $item->getSeller()->getListingFeePercent());
            $itemsBySeller[$item->getFkSellerId()][] = [
                'name' => $item->getName(),
                'publisher' => $item->getPublisher(),
                'price' => $item->getPrice(),
                'status' => self::status($item->getState(), $settled['sales']),
                // handed over, or sold without acceptance at the cashpoint (as for the listing fee)
                'accepted' => $item->isTransfered() || $settled['sales'] > 0,
                'sales' => $settled['sales'],
            ] + $settled;
        }

        $sellerIds = $sellerId !== null ? [$sellerId] : array_keys($itemsBySeller);
        $out = array();
        foreach (SellerQuery::create()->orderById()->findPks($sellerIds) as $seller) {
            $out[] = self::summarize([
                'seller_id' => $seller->getId(),
                'name' => $seller->getName(),
                'first_name' => (string)$seller->getFirstName(),
                'last_name' => (string)$seller->getLastName(),
                'payee' => $seller->getPayee(),
                'mail' => $seller->getMail(),
                'iban' => $seller->getIban(),
                'street' => (string)$seller->getStreet(),
                'house_number' => (string)$seller->getHouseNumber(),
                'zip' => (string)$seller->getZip(),
                'city' => (string)$seller->getCity(),
            ], $itemsBySeller[$seller->getId()] ?? []);
        }
        usort($out, fn($a, $b) => $a['seller_id'] <=> $b['seller_id']);
        return $out;
    }

    /** the seller with its items and their sums */
    public static function summarize(array $seller, array $items): array
    {
        $sums = ['revenue' => 0, 'donation' => 0, 'listing_fee' => 0, 'sale_fee' => 0, 'fee' => 0];
        foreach ($items as $item) {
            foreach (array_keys($sums) as $key) {
                $sums[$key] += $item[$key];
            }
        }
        return $seller + ['items' => $items] + $sums
            + ['amount' => $sums['revenue'] + $sums['donation'] - $sums['fee']];
    }

    /**
     * status of an item for the settlement: sold (with the number of sales if more than one), returned (handed over,
     * not sold) or not handed over
     */
    public static function status(string $state, int $sales): string
    {
        if ($sales > 1) {
            return 'verkauft (' . $sales . '×)';
        }
        if ($sales === 1 || $state === 'sold') {
            return 'verkauft';
        }
        return $state === 'transfered' ? 'zurückgegeben' : 'nicht abgegeben';
    }
}
