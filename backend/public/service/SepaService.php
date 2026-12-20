<?php

use Psr\Log\LoggerInterface as Logger;

/**
 * Payouts to the sellers as SEPA credit transfer (pain.001.001.09, one batch booking): every seller gets the profit
 * of the settlement (revenue + donations - fees, as on the page "Abrechnung"), if it is positive and the seller has
 * entered name and IBAN (page "Meine Daten").
 */
class SepaService
{
    public const NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09';

    /** reasons why a seller gets no transfer */
    public const SKIP_NO_BALANCE = 'no_balance';
    public const SKIP_NO_NAME = 'no_name';
    public const SKIP_NO_IBAN = 'no_iban';

    private Logger $logger;
    private FeeService $fees;
    private SettingService $settings;

    public function __construct(Logger $logger, FeeService $fees, SettingService $settings)
    {
        $this->logger = $logger;
        $this->fees = $fees;
        $this->settings = $settings;
    }

    /**
     * Balance of every seller with items, sorted into transfers and skipped sellers (see classify()).
     */
    public function payouts(): array
    {
        $rules = $this->fees->getRules();

        // every sale: item id -> [[price, donation], ...]
        $salesByItem = array();
        foreach (ItemSaleQuery::create()->orderById()->find() as $sale) {
            $salesByItem[$sale->getFkItemId()][] = [$sale->getPrice(), $sale->getDonation()];
        }

        // profit per seller, calculated as on the page "Abrechnung"
        $balances = array();
        foreach (ItemQuery::create()->orderById()->find() as $item) {
            $settled = FeeService::settleItem($item->getPrice(), $salesByItem[$item->getId()] ?? [], $rules);
            $sellerId = $item->getFkSellerId();
            $balances[$sellerId] = ($balances[$sellerId] ?? 0) + $settled['revenue'] + $settled['donation'] - $settled['fee'];
        }

        $sellers = array();
        foreach (SellerQuery::create()->findPks(array_keys($balances)) as $seller) {
            $sellers[] = [
                'seller_id' => $seller->getId(),
                'name' => $seller->getName(),
                'mail' => $seller->getMail(),
                'iban' => $seller->getIban(),
                'amount' => $balances[$seller->getId()],
            ];
        }
        return self::classify($sellers);
    }

    /**
     * @param array $sellers [seller_id, name, mail, iban, amount (cent)]
     * @return array{transfers: array, skipped: array} transfers: positive amount, name and valid IBAN; skipped: the
     *     others with the reason (SKIP_*); both ordered by seller id
     */
    public static function classify(array $sellers): array
    {
        usort($sellers, fn($a, $b) => $a['seller_id'] <=> $b['seller_id']);
        $out = ['transfers' => [], 'skipped' => []];
        foreach ($sellers as $seller) {
            $iban = $seller['iban'] === null ? '' : strtoupper(preg_replace('/\s+/', '', $seller['iban']));
            if ($seller['amount'] <= 0) {
                $reason = self::SKIP_NO_BALANCE;
            } elseif (self::text($seller['name'] ?? '', 70) === '') {
                $reason = self::SKIP_NO_NAME;
            } elseif (!SellerProfileValidator::isValidIban($iban)) {
                $reason = self::SKIP_NO_IBAN;
            } else {
                $out['transfers'][] = ['iban' => $iban] + $seller;
                continue;
            }
            $out['skipped'][] = ['reason' => $reason] + $seller;
        }
        return $out;
    }

    /** account of the organizer and remittance information from the settings */
    public function debtor(): array
    {
        $settings = $this->settings->all();
        return [
            'name' => $settings['sepa_debtor_name'],
            'iban' => $settings['sepa_debtor_iban'],
            'bic' => $settings['sepa_debtor_bic'],
            'remittance' => $settings['sepa_remittance'],
        ];
    }

    /** name and IBAN of the organizer are needed for the export */
    public static function isDebtorComplete(array $debtor): bool
    {
        return self::text($debtor['name'] ?? '', 70) !== '' && !empty($debtor['iban']);
    }

    /**
     * The credit transfer initiation as XML (pain.001.001.09, all transfers in one payment with batch booking).
     *
     * @param array $transfers from classify(): seller_id, name, iban, amount (cent)
     * @param array $debtor from debtor(): name, iban, bic (or null), remittance
     * @param string $executionDate Y-m-d, requested execution date
     * @param string $messageId unique id of the file (max. 35 characters of SEPA text)
     */
    public static function buildXml(array $transfers, array $debtor, string $executionDate, DateTimeInterface $created,
                                    string $messageId): string
    {
        $count = (string)count($transfers);
        $sum = self::amount(array_sum(array_column($transfers, 'amount')));

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElementNS(self::NAMESPACE, 'Document'));
        $initiation = self::add($root, 'CstmrCdtTrfInitn');

        $header = self::add($initiation, 'GrpHdr');
        self::add($header, 'MsgId', $messageId);
        self::add($header, 'CreDtTm', $created->format('Y-m-d\TH:i:s'));
        self::add($header, 'NbOfTxs', $count);
        self::add($header, 'CtrlSum', $sum);
        self::add(self::add($header, 'InitgPty'), 'Nm', self::text($debtor['name'], 70));

        $payment = self::add($initiation, 'PmtInf');
        self::add($payment, 'PmtInfId', self::text($messageId . '-1', 35));
        self::add($payment, 'PmtMtd', 'TRF');
        self::add($payment, 'BtchBookg', 'true');
        self::add($payment, 'NbOfTxs', $count);
        self::add($payment, 'CtrlSum', $sum);
        self::add(self::add(self::add($payment, 'PmtTpInf'), 'SvcLvl'), 'Cd', 'SEPA');
        self::add(self::add($payment, 'ReqdExctnDt'), 'Dt', $executionDate);
        self::add(self::add($payment, 'Dbtr'), 'Nm', self::text($debtor['name'], 70));
        self::add(self::add(self::add($payment, 'DbtrAcct'), 'Id'), 'IBAN', $debtor['iban']);
        $institution = self::add(self::add($payment, 'DbtrAgt'), 'FinInstnId');
        if (!empty($debtor['bic'])) {
            self::add($institution, 'BICFI', $debtor['bic']);
        } else {
            // IBAN only: allowed for SEPA, the bank determines the BIC
            self::add(self::add($institution, 'Othr'), 'Id', 'NOTPROVIDED');
        }
        self::add($payment, 'ChrgBr', 'SLEV');

        foreach ($transfers as $transfer) {
            $transaction = self::add($payment, 'CdtTrfTxInf');
            self::add(self::add($transaction, 'PmtId'), 'EndToEndId', 'SELLHIVE-' . $transfer['seller_id']);
            self::add(self::add($transaction, 'Amt'), 'InstdAmt', self::amount($transfer['amount']))
                ->setAttribute('Ccy', 'EUR');
            self::add(self::add($transaction, 'Cdtr'), 'Nm', self::text($transfer['name'], 70));
            self::add(self::add(self::add($transaction, 'CdtrAcct'), 'Id'), 'IBAN', $transfer['iban']);
            self::add(self::add($transaction, 'RmtInf'), 'Ustrd', self::remittance($debtor['remittance'], $transfer['seller_id']));
        }

        return $doc->saveXML();
    }

    /** remittance information: the text of the settings and the seller number, at most 140 characters */
    public static function remittance(string $text, int $sellerId): string
    {
        $suffix = ' Verkaeufer-Nr. ' . $sellerId;
        return trim(self::text($text, 140 - strlen($suffix)) . $suffix);
    }

    /** cent as amount for the XML, e.g. 1234 -> "12.34" */
    public static function amount(int $cent): string
    {
        return sprintf('%d.%02d', intdiv($cent, 100), $cent % 100);
    }

    /**
     * Text in the SEPA character set (a-z A-Z 0-9 / - ? : ( ) . , ' + space): umlauts and ß transliterated (ä -> ae),
     * accents removed (é -> e), & as +, other characters dropped, spaces collapsed, cut to the maximum length.
     */
    public static function text(string $text, int $max): string
    {
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss',
            '&' => '+']);
        if (class_exists('Normalizer')) {
            $text = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($text, Normalizer::FORM_D));
        }
        $text = preg_replace('#[^A-Za-z0-9/\-?:().,\'+ ]#', '', $text);
        $text = trim(preg_replace('/ +/', ' ', $text));
        return rtrim(substr($text, 0, $max));
    }

    private static function add(DOMNode $parent, string $name, ?string $value = null): DOMElement
    {
        $element = $parent->ownerDocument->createElementNS(self::NAMESPACE, $name);
        if ($value !== null) {
            $element->appendChild($parent->ownerDocument->createTextNode($value));
        }
        $parent->appendChild($element);
        return $element;
    }
}
