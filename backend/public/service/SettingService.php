<?php

use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;

/**
 * Settings the admin manages on the page "Einstellungen", stored in the table config (key / value).
 * A setting without a row has its default value.
 */
class SettingService
{
    /** API field => [key in the table config, default] */
    public const FIELDS = [
        // a seller may ask for at most this many items (registration), or this many more than he has (limit request)
        'seller_limit_max_step' => ['seller.limit.maxStep', 300],
        // a requested limit up to this value is granted at once on the registration, a higher one goes to the admin
        'seller_limit_auto_accept' => ['seller.limit.autoAccept', 10],
        // limit_till of a new seller (Y-m-d): after it the job resets the limit to the number of items; null: none
        'seller_limit_init_till' => ['seller.limit.initTill', null],
    ];

    private Logger $logger;

    /** @var array<string, int|string|null>|null API field => value, loaded once per request */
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

    /** @return array<string, int|string|null> all settings by API field */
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
     * @param array<string, int|string|null> $values API field => value
     */
    public function save(array $values): void
    {
        foreach ($values as $field => $value) {
            $key = self::FIELDS[$field][0];
            $row = ConfigQuery::create()->findOneByKey($key) ?? (new Config())->setKey($key);
            // the column value is required: '' for no value
            $row->setValue($value === null ? '' : (string)$value);
            $row->save();
            $this->logger->info("setting $key = " . ($value ?? 'none'));
        }
        $this->values = null;
    }

    /**
     * Settings from the stored strings (key in the table config => value); missing or unreadable values get
     * their default.
     *
     * @param array<string, string> $stored
     * @return array<string, int|string|null>
     */
    public static function fromStored(array $stored): array
    {
        $out = [];
        foreach (self::FIELDS as $field => [$key, $default]) {
            $value = $stored[$key] ?? null;
            $checked = $value === null ? null : self::validate([$field => $value], [$field]);
            $out[$field] = $checked && !$checked['invalid'] ? $checked['values'][$field] : $default;
        }
        return $out;
    }

    /**
     * Checks and normalizes the input: integers as int, the date as Y-m-d, an empty date as null.
     *
     * @param array $input API field => value
     * @param string[] $fields the fields to check, missing ones are invalid (default: all)
     * @return array{values: array<string, int|string|null>, invalid: string[]}
     */
    public static function validate(array $input, array $fields = []): array
    {
        $fields = $fields ?: array_keys(self::FIELDS);
        $values = [];
        $invalid = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $input)) {
                $invalid[] = $field;
                continue;
            }
            $value = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            switch ($field) {
                case 'seller_limit_max_step':
                    $valid = self::isInt($value) && v::intVal()->between(1, 1000)->validate($value);
                    $value = (int)$value;
                    break;
                case 'seller_limit_auto_accept':
                    $valid = self::isInt($value) && v::intVal()->between(0, 1000)->validate($value);
                    $value = (int)$value;
                    break;
                case 'seller_limit_init_till':
                    if ($value === null || $value === '') {
                        $value = null;
                        $valid = true;
                    } else {
                        $valid = is_string($value) && v::date('Y-m-d')->validate($value);
                    }
                    break;
                default:
                    $valid = false;
            }
            if ($valid) {
                $values[$field] = $value;
            } else {
                $invalid[] = $field;
            }
        }
        return ['values' => $values, 'invalid' => $invalid];
    }

    /** an integer or a string of digits (no float, no bool) */
    private static function isInt(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && preg_match('/^-?[0-9]+$/', $value));
    }
}
