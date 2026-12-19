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
     * API field => [key in the table config, type, default, (int: minimum, maximum)]
     * types: int, bool, date (Y-m-d or null)
     */
    public const FIELDS = [
        // website: offline shows only a notice (the admin can still log in)
        'online' => ['context.online', 'bool', true],
        // the start page shows the test mode notice up to and including this day; null: no test mode
        'test_mode_until' => ['context.testModeUntil', 'date', null],
        'registration_enabled' => ['context.enableRegistration', 'bool', false],
        // notices on the start page
        'many_items_message' => ['context.manyItemsMessage', 'bool', false],
        'too_much_items_message' => ['context.tooMuchItemsMessage', 'bool', false],
        // a seller may ask for at most this many items (registration), or this many more than he has (limit request)
        'seller_limit_max_step' => ['seller.limit.maxStep', 'int', 300, 1, 1000],
        // a requested limit up to this value is granted at once on the registration, a higher one goes to the admin
        'seller_limit_auto_accept' => ['seller.limit.autoAccept', 'int', 10, 0, 1000],
        // limit_till of a new seller: after it the job resets the limit to the number of items; null: none
        'seller_limit_init_till' => ['seller.limit.initTill', 'date', null],
    ];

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

    /**
     * Settings for the frontend (GET /backend/configuration/context).
     *
     * @param string $today Y-m-d: the test mode notice is shown up to and including test_mode_until
     */
    public function context(string $today): array
    {
        return self::toContext($this->all(), $today);
    }

    /**
     * @param array<string, int|bool|string|null> $settings all settings by API field
     * @param string $today Y-m-d
     */
    public static function toContext(array $settings, string $today): array
    {
        $testModeUntil = $settings['test_mode_until'];
        return [
            'online' => $settings['online'],
            'testModeUntil' => $testModeUntil !== null && $testModeUntil >= $today ? $testModeUntil : null,
            'enableRegistration' => $settings['registration_enabled'],
            'manyItemsMessage' => $settings['many_items_message'],
            'tooMuchItemsMessage' => $settings['too_much_items_message'],
            'sellerLimitMaxStep' => $settings['seller_limit_max_step'],
            'sellerLimitAutoAccept' => $settings['seller_limit_auto_accept'],
        ];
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
            $this->values = self::fromStored($stored);
        }
        return $this->values;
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
            $this->logger->info("setting $key = '$stored'");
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
     * dates as Y-m-d, an empty date as null.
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
        return ['values' => $values, 'invalid' => $invalid];
    }
}
