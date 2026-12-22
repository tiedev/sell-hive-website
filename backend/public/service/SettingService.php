<?php

use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;

/**
 * Settings the admin manages on the page "Einstellungen", stored in the table config (key / value).
 * A setting without a row has its default value.
 */
class SettingService
{
    /**
     * API field => [key in the table config, type, default, (int: minimum, maximum; text: minimum, maximum length)]
     * types: int, bool, date (Y-m-d or null), secret (see SECRET_PATTERN; a missing one is generated), text,
     * iban (null or a valid IBAN, stored without spaces), bic (null or 8 / 11 characters),
     * credential (text like text, but masked in the log, e.g. an API key), html (cleaned by HtmlSanitizer, length of the
     * cleaned HTML; '' if empty)
     */
    public const FIELDS = [
        // website: offline shows only a notice (the admin can still log in)
        'online' => ['context.online', 'bool', true],
        'registration_enabled' => ['context.enableRegistration', 'bool', false],
        // start page: title and text (PLACEHOLDER_AUTO_ACCEPT is replaced by seller_limit_auto_accept)
        'start_title' => ['start.title', 'text', '15. Bremer Spiele-Tage – Flohmarkt', 1, 150],
        // notices on the start page below the title (red, yellow, green, blue box): each shown or not, with its text
        'notice_error' => ['start.noticeError', 'bool', false],
        'notice_error_text' => ['start.noticeErrorText', 'html', '', 0, 5000],
        'notice_warning' => ['start.noticeWarning', 'bool', false],
        'notice_warning_text' => ['start.noticeWarningText', 'html', self::WARNING_TEXT, 0, 5000],
        'notice_success' => ['start.noticeSuccess', 'bool', false],
        'notice_success_text' => ['start.noticeSuccessText', 'html', '', 0, 5000],
        'notice_info' => ['start.noticeInfo', 'bool', false],
        'notice_info_text' => ['start.noticeInfoText', 'html', '', 0, 5000],
        'start_text' => ['start.text', 'html', self::START_TEXT, 0, 15000],
        // a seller may ask for at most this many items (registration), or this many more than he has (limit request)
        'seller_limit_max_step' => ['seller.limit.maxStep', 'int', 300, 1, 1000],
        // a requested limit up to this value is granted at once on the registration, a higher one goes to the admin
        'seller_limit_auto_accept' => ['seller.limit.autoAccept', 'int', 10, 0, 1000],
        // limit_till of a new seller: after it the job resets the limit to the number of items; null: none
        'seller_limit_init_till' => ['seller.limit.initTill', 'date', null],
        // preshared secret of the job DELETE /backend/seller/limit, sent in the header X-Job-Secret (the cashpoints have
        // their own secrets, page "Kassen")
        'seller_limit_secret' => ['seller.limit.secret', 'secret', null],
        // SEPA credit transfer of the payouts (export on the page "Verkaufslog"): account of the organizer, remittance
        // information (the seller number is appended)
        'sepa_debtor_name' => ['sepa.debtorName', 'text', '', 0, 70],
        'sepa_debtor_iban' => ['sepa.debtorIban', 'iban', null],
        'sepa_debtor_bic' => ['sepa.debtorBic', 'bic', null],
        'sepa_remittance' => ['sepa.remittance', 'text', 'Erlös Flohmarkt', 1, 100],
        // settlement PDF (page "Verkaufslog" for all sellers, page "Verkäufer" for one): organizer with address, title,
        // notice below the items, VAT rate contained in the fees ("inkl. 19 % MwSt.", column of the overview; 0: no VAT
        // column), date of the transfer (null: no date)
        'settlement_organizer' => ['settlement.organizer', 'text', 'Bremer Volkshochschule · Faulenstraße 69, 28195 Bremen', 0, 150],
        'settlement_title' => ['settlement.title', 'text', 'Abrechnung Spieleflohmarkt 16. Bremer Spiele-Tage', 0, 150],
        'settlement_notice' => ['settlement.notice', 'text', 'Die VHS hat die Spiele in Ihrem Namen und für Ihre Rechnung verkauft.', 0, 250],
        'settlement_vat_percent' => ['settlement.vatPercent', 'int', 19, 0, 100],
        'settlement_transfer_until' => ['settlement.transferUntil', 'date', null],
        // optional limits of the item price in cent (null: no limit but PRICE_MIN_CENT / PRICE_MAX_CENT); only checked when
        // an item is created or changed, prices saved before stay until the item is edited again
        'item_price_min' => ['item.priceMin', 'cent', null],
        'item_price_max' => ['item.priceMax', 'cent', null],
        // SumUp (card payments of the cashpoints at a SumUp Solo, page "Kassen"): API key and merchant code of the SumUp
        // account, affiliate key with its app id (required by the SumUp Cloud API); all empty: no card payments
        'sumup_api_key' => ['sumup.apiKey', 'credential', '', 0, 200],
        'sumup_merchant_code' => ['sumup.merchantCode', 'text', '', 0, 32],
        'sumup_affiliate_app_id' => ['sumup.affiliateAppId', 'text', '', 0, 200],
        'sumup_affiliate_key' => ['sumup.affiliateKey', 'credential', '', 0, 200],
    ];

    /** in the texts of the start page: replaced by the limit granted at once on the registration */
    public const PLACEHOLDER_AUTO_ACCEPT = '{sofortfreigabe}';

    /** default text of the warning (yellow box) on the start page: the notice of the test mode (HTML of the editor) */
    public const WARNING_TEXT = '<h4>Testbetrieb</h4><p>Wir befinden uns aktuell im Testbetrieb, <strong>bis voraussichtlich '
        . '17.01.2027</strong>.<br>Nach Beendigung des Testbetriebs werden <strong>alle</strong> eingetragenen <strong>Daten und '
        . 'Accounts gelöscht</strong>!</p>';

    /** default text of the start page (HTML of the editor, see HtmlSanitizer) */
    public const START_TEXT = <<<'HTML'
        <p>Um Spiele auf dem Flohmarkt der 15. Bremer Spiele-Tage am 08. und 09. März 2025 zum Verkauf anzugeben sind folgende Schritte notwendig:</p><ol><li><p>Sich auf dieser Website <strong>registrieren</strong>.</p></li><li><p>Alle <strong>Spiele eintragen</strong>.</p></li><li><p><strong>Label drucken</strong> und auf die Spiele aufkleben.</p></li><li><p>Dokumente zur Abgabe generieren.</p></li><li><p><strong>Spiele</strong> am 07. März 2025 zwischen 16 und 18 Uhr <strong>abgeben</strong>.</p></li><li><p>Die Bremer Spiele-Tage genießen.</p></li><li><p>Erlös und nicht verkaufte Spiele am 09. März 2025 zwischen 18 und 19 Uhr abholen.</p></li></ol><p>Details:</p><p>Die Daten werden nur im Zusammenhang mit dem Verkauf auf dem Flohmarkt der 15. Bremer Spiele-Tage genutzt. Alle Eingaben und Konten werden drei Monate nach der Veranstaltung gelöscht. Daher ist jedes Jahr eine neue Registrierung erforderlich.</p><p>Im ersten Schritt musst Du Dich registrieren und dabei ein Wunschkontingent angeben. Es wird ein Passwort an die von Dir angegebene Mailadresse gesendet. Melde Dich dann mit der Mailadresse und dem Passwort an.</p><p>Nach der ersten Anmeldung wird für Dich sofort ein Kontingent von {sofortfreigabe} Spielen freigegeben. Möchtest Du später mehr Spiele abgeben, kannst Du ein neues Wunschkontingent anfragen. Je nach Verfügbarkeit erhältst Du eine Freigabe für weitere Spiele.<br>Für alle Freigaben gilt: Die Eingabe muss bis zum mitgeteilten Zeitpunkt erfolgen, anschließend sinkt die Freigabe auf die bis zu dem vorgegebenen Zeitpunkt eingegebene Anzahl an Spielen. Ein neues Kontingent kann dann erneut angefragt werden.</p><p>Dieses Verfahren ist verbindlich für alle Verkäufer*innen. Die richtig gekennzeichneten Spiele und weiteren Unterlagen sind am 07. März 2025 (Fr.) zwischen 16 und 18 Uhr in der Bremer VHS (Raum 103) abzugeben.<br>Am Samstag oder Sonntag ist eine Annahme nur nach Auslastung der Helfer möglich und somit eventuell mit Wartezeit verbunden.</p><p>Bei Fragen kannst Du Dich an flohmarkt.de wenden.</p><p>Weitere Informationen zum Flohmarkt und den Bremer Spiele-Tagen findest Du <a href="http://www.bremerspieletage.de/index.php/flohmarkt" target="_blank" rel="noopener noreferrer">hier</a>.</p>
        HTML;

    /** technical limits of an item price in cent (the column item.price is a SMALLINT: at most 32767), prices in steps of PRICE_STEP_CENT */
    public const PRICE_MIN_CENT = 50;
    public const PRICE_MAX_CENT = 32750;
    public const PRICE_STEP_CENT = 50;

    /** a secret is part of an URL path: unreserved URL characters only */
    public const SECRET_PATTERN = '/^[A-Za-z0-9._~-]{8,128}$/';

    private Logger $logger;

    /** @var array<string, int|bool|string|null>|null API field => value, loaded once per request */
    private ?array $values = null;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function sellerLimitMaxStep(): int
    {
        return $this->all()['seller_limit_max_step'];
    }

    public function sellerLimitAutoAccept(): int
    {
        return $this->all()['seller_limit_auto_accept'];
    }

    /** date as Y-m-d, or null */
    public function sellerLimitInitTill(): ?string
    {
        return $this->all()['seller_limit_init_till'];
    }

    public function sellerLimitSecret(): string
    {
        return $this->all()['seller_limit_secret'];
    }

    /**
     * access to SumUp, null if one of the four settings is empty (no card payments)
     *
     * @return array{api_key: string, merchant_code: string, affiliate_app_id: string, affiliate_key: string}|null
     */
    public function sumUp(): ?array
    {
        return self::sumUpOf($this->all());
    }

    /** @see sumUp() */
    public static function sumUpOf(array $settings): ?array
    {
        $sumUp = [
            'api_key' => $settings['sumup_api_key'] ?? '',
            'merchant_code' => $settings['sumup_merchant_code'] ?? '',
            'affiliate_app_id' => $settings['sumup_affiliate_app_id'] ?? '',
            'affiliate_key' => $settings['sumup_affiliate_key'] ?? '',
        ];
        return in_array('', $sumUp, true) ? null : $sumUp;
    }

    /** compares in constant time, so the time of the answer tells nothing about the secret */
    public static function secretMatches(string $expected, mixed $submitted): bool
    {
        return is_string($submitted) && $expected !== '' && hash_equals($expected, $submitted);
    }

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(20));
    }

    /** the settings with the secrets replaced and the IBAN shortened, for the log */
    public static function masked(array $settings): array
    {
        foreach (self::FIELDS as $field => $definition) {
            if (!isset($settings[$field]) || !is_string($settings[$field]) || $settings[$field] === 'invalid') {
                continue;
            }
            if ($definition[1] === 'secret' || ($definition[1] === 'credential' && $settings[$field] !== '')) {
                $settings[$field] = '***';
            } elseif ($definition[1] === 'iban') {
                $settings[$field] = SellerProfileValidator::masked(['iban' => $settings[$field]])['iban'];
            }
        }
        return $settings;
    }

    /**
     * Settings for the frontend (GET /backend/configuration/context).
     */
    public function context(): array
    {
        return self::toContext($this->all());
    }

    /**
     * @param array<string, int|bool|string|null> $settings all settings by API field
     */
    public static function toContext(array $settings): array
    {
        return [
            'online' => $settings['online'],
            'noticeError' => $settings['notice_error'],
            'noticeErrorText' => self::withAutoAccept($settings['notice_error_text'], $settings),
            'noticeWarning' => $settings['notice_warning'],
            'noticeWarningText' => self::withAutoAccept($settings['notice_warning_text'], $settings),
            'noticeSuccess' => $settings['notice_success'],
            'noticeSuccessText' => self::withAutoAccept($settings['notice_success_text'], $settings),
            'noticeInfo' => $settings['notice_info'],
            'noticeInfoText' => self::withAutoAccept($settings['notice_info_text'], $settings),
            'enableRegistration' => $settings['registration_enabled'],
            'startTitle' => $settings['start_title'],
            'startText' => self::withAutoAccept($settings['start_text'], $settings),
            'sellerLimitMaxStep' => $settings['seller_limit_max_step'],
            'sellerLimitAutoAccept' => $settings['seller_limit_auto_accept'],
            'itemPriceMin' => $settings['item_price_min'],
            'itemPriceMax' => $settings['item_price_max'],
        ];
    }

    /** the HTML with PLACEHOLDER_AUTO_ACCEPT replaced by the limit granted at once */
    private static function withAutoAccept(string $html, array $settings): string
    {
        return str_replace(self::PLACEHOLDER_AUTO_ACCEPT, (string)$settings['seller_limit_auto_accept'], $html);
    }

    /** @return array<string, int|bool|string|null> all settings by API field */
    public function all(): array
    {
        if ($this->values === null) {
            $stored = [];
            $keys = array_column(self::FIELDS, 0);
            foreach (ConfigQuery::create()->filterByKey($keys)->find() as $row) {
                $stored[$row->getKey()] = $row->getValue();
            }
            $values = self::fromStored($stored);
            $this->values = $this->generateMissingSecrets($values);
        }
        return $this->values;
    }

    /** a secret that was never saved gets a generated value at once, so the endpoints are never unprotected */
    private function generateMissingSecrets(array $values): array
    {
        foreach (self::FIELDS as $field => $definition) {
            if ($definition[1] !== 'secret' || $values[$field] !== null) {
                continue;
            }
            $key = $definition[0];
            $generated = self::generateSecret();
            try {
                $row = ConfigQuery::create()->findOneByKey($key) ?? (new Config())->setKey($key);
                $row->setValue($generated);
                $row->save();
                $this->logger->info("setting $key generated");
                $values[$field] = $generated;
            } catch (Exception $e) {
                // e.g. generated by a parallel request at the same time (unique key): use the stored one
                $this->logger->warning("setting $key not generated: " . $e->getMessage());
                $stored = ConfigQuery::create()->findOneByKey($key)?->getValue();
                $values[$field] = is_string($stored) && preg_match(self::SECRET_PATTERN, $stored) ? $stored : $generated;
            }
        }
        return $values;
    }

    /**
     * Stores valid values (from validate()).
     *
     * @param array<string, int|bool|string|null> $values API field => value
     */
    public function save(array $values): void
    {
        foreach ($values as $field => $value) {
            $key = self::FIELDS[$field][0];
            $stored = self::toStored($value);
            $row = ConfigQuery::create()->findOneByKey($key) ?? (new Config())->setKey($key);
            $row->setValue($stored);
            $row->save();
            $logged = self::masked([$field => $stored])[$field];
            $this->logger->info("setting $key = '$logged'");
        }
        $this->values = null;
    }

    /** the string for the column value (required): '' for null, '1' / '0' for booleans */
    public static function toStored(int|bool|string|null $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return $value === null ? '' : (string)$value;
    }

    /**
     * Settings from the stored strings (key in the table config => value); missing or unreadable values get
     * their default.
     *
     * @param array<string, string> $stored
     * @return array<string, int|bool|string|null>
     */
    public static function fromStored(array $stored): array
    {
        $out = [];
        foreach (self::FIELDS as $field => $definition) {
            [$key, , $default] = $definition;
            $value = $stored[$key] ?? null;
            $checked = $value === null ? null : self::validate([$field => $value], [$field]);
            $out[$field] = $checked && !$checked['invalid'] ? $checked['values'][$field] : $default;
        }
        return $out;
    }

    /**
     * Checks and normalizes the input: integers as int, booleans as bool (also 1 / 0, '1' / '0', 'true' / 'false'),
     * dates as Y-m-d, an empty date as null. Secrets: see SECRET_PATTERN. Texts trimmed (no control characters), HTML
     * cleaned (HtmlSanitizer), IBAN and BIC
     * without spaces in upper case, empty as null.
     *
     * @param array $input API field => value
     * @param string[] $fields the fields to check, missing ones are invalid (default: all)
     * @return array{values: array<string, int|bool|string|null>, invalid: string[]}
     */
    public static function validate(array $input, array $fields = []): array
    {
        $fields = $fields ?: array_keys(self::FIELDS);
        $values = [];
        $invalid = [];
        foreach ($fields as $field) {
            if (!isset(self::FIELDS[$field]) || !array_key_exists($field, $input)) {
                $invalid[] = $field;
                continue;
            }
            $definition = self::FIELDS[$field];
            $value = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            $valid = false;
            switch ($definition[1]) {
                case 'int':
                    $valid = (is_int($value) || (is_string($value) && preg_match('/^-?[0-9]+$/', $value)))
                        && v::intVal()->between($definition[3], $definition[4])->validate($value);
                    $value = (int)$value;
                    break;
                case 'bool':
                    if (is_bool($value) || $value === 1 || $value === 0) {
                        $valid = true;
                        $value = (bool)$value;
                    } elseif (is_string($value) && in_array($value, ['1', '0', 'true', 'false'], true)) {
                        $valid = true;
                        $value = $value === '1' || $value === 'true';
                    }
                    break;
                case 'secret':
                    $valid = is_string($value) && preg_match(self::SECRET_PATTERN, $value) === 1;
                    break;
                case 'text':
                case 'credential':
                    $valid = is_string($value) && !preg_match('/[\x00-\x1F\x7F]/', $value)
                        && mb_strlen($value) >= $definition[3] && mb_strlen($value) <= $definition[4];
                    break;
                case 'html':
                    if (is_string($value)) {
                        $value = HtmlSanitizer::sanitize($value);
                        $valid = mb_strlen($value) >= $definition[3] && mb_strlen($value) <= $definition[4];
                    }
                    break;
                case 'iban':
                case 'bic':
                    if ($value === null || $value === '') {
                        $valid = true;
                        $value = null;
                    } elseif (is_string($value)) {
                        $value = strtoupper(preg_replace('/\s+/', '', $value));
                        $valid = $definition[1] === 'iban'
                            ? SellerProfileValidator::isValidIban($value)
                            : preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $value) === 1;
                    }
                    break;
                case 'cent':
                    if ($value === null || $value === '') {
                        $valid = true;
                        $value = null;
                    } else {
                        $valid = self::isValidPrice($value, null, null);
                        $value = (int)$value;
                    }
                    break;
                case 'date':
                    if ($value === null || $value === '') {
                        $valid = true;
                        $value = null;
                    } else {
                        $valid = is_string($value) && v::date('Y-m-d')->validate($value);
                    }
                    break;
            }
            if ($valid) {
                $values[$field] = $value;
            } else {
                $invalid[] = $field;
            }
        }
        // the minimum price must not be above the maximum price
        if (isset($values['item_price_min'], $values['item_price_max'])
            && $values['item_price_min'] > $values['item_price_max']) {
            unset($values['item_price_max']);
            $invalid[] = 'item_price_max';
        }
        return ['values' => $values, 'invalid' => $invalid];
    }

    /** limits of the item price in cent from the settings, null: no limit (see isValidPrice()) */
    public function itemPriceRange(): array
    {
        $settings = $this->all();
        return [$settings['item_price_min'], $settings['item_price_max']];
    }

    /**
     * a valid item price: integer cent in steps of 50, between min and max (null: the technical limit)
     */
    public static function isValidPrice(mixed $price, ?int $minCent, ?int $maxCent): bool
    {
        if (!(is_int($price) || (is_string($price) && preg_match('/^[0-9]+$/', $price)))) {
            return false;
        }
        $price = (int)$price;
        return $price >= max($minCent ?? self::PRICE_MIN_CENT, self::PRICE_MIN_CENT)
            && $price <= min($maxCent ?? self::PRICE_MAX_CENT, self::PRICE_MAX_CENT)
            && $price % self::PRICE_STEP_CENT === 0;
    }
}
