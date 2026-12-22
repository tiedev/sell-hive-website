<?php

use Respect\Validation\Validatable;
use Respect\Validation\Validator as v;

/**
 * Checks the name, address, IBAN and account holder a seller enters on the page "Daten" (without HTTP and database, so that
 * it can be unit tested).
 */
class SellerProfileValidator
{
    /** @var array<string, Validatable> field => rule, the fields of Seller::PROFILE_FIELDS and the optional account holder */
    private array $rules;

    /**
     * @param string $nameChars characters allowed in names, streets and cities beside letters, digits (streets)
     *                          and spaces (config validation.sellerName)
     */
    public function __construct(string $nameChars)
    {
        // letters of every alphabet, also with accents (é, ł, ç, ...), and the configured characters;
        // v::alpha() / v::alnum() know only the ASCII letters
        $letters = '\p{L}\p{M}' . preg_quote($nameChars, '/');
        // apostrophes: typewriter and typographic one
        $apostrophes = "'\u{2019}";
        // names, street and city contain at least one letter
        $oneLetter = '(?=.*\p{L})';
        $this->rules = [
            'first_name' => self::pattern("{$oneLetter}[{$letters} {$apostrophes}]{1,64}"),
            'last_name' => self::pattern("{$oneLetter}[{$letters} {$apostrophes}]{1,64}"),
            'street' => self::pattern("{$oneLetter}[{$letters}0-9 .{$apostrophes}\\/]{1,128}"),
            'house_number' => self::pattern('[0-9A-Za-z \-\/]{1,16}'),
            // country neutral: 3 to 10 digits / letters, spaces and hyphens inside
            'zip' => self::pattern('[0-9A-Za-z][0-9A-Za-z \-]{2,9}'),
            'city' => self::pattern("{$oneLetter}[{$letters} .{$apostrophes}()\\/]{1,64}"),
            // own check: v::iban() needs the PHP extension bcmath
            'iban' => v::callback([self::class, 'isValidIban']),
            // optional, if the account is not the seller's own: names, also of two persons ("Anna & Bernd Schmidt")
            'account_holder' => self::pattern("{$oneLetter}[{$letters} .&{$apostrophes}]{1,70}"),
        ];
    }

    /** the whole value matches the pattern (unicode) */
    private static function pattern(string $pattern): Validatable
    {
        return v::regex('/^' . $pattern . '$/u');
    }

    /**
     * Normalizes and checks the given fields; fields missing in the input and unknown fields are ignored.
     *
     * @return array{values: array<string, ?string>, invalid: string[]} the values to store (null: empty) and the
     *         invalid fields; store the values only if no field is invalid
     */
    public function validate(array $input): array
    {
        $values = [];
        $invalid = [];
        foreach ($this->rules as $field => $rule) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = self::normalized($field, $input[$field]);
            if ($value === false || ($value !== null && !$rule->validate($value))) {
                $invalid[] = $field;
            } else {
                $values[$field] = $value;
            }
        }
        return ['values' => $values, 'invalid' => $invalid];
    }

    /** IBAN without spaces, upper case: format and check digits (ISO 13616, modulo 97) */
    public static function isValidIban(string $iban): bool
    {
        if (!preg_match('/^[A-Z]{2}[0-9]{2}[0-9A-Z]{11,30}$/', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            $digits .= ctype_digit($char) ? $char : (string)(ord($char) - 55);
        }
        // modulo in parts, the number is too big for an integer
        $rest = 0;
        foreach (str_split($digits, 7) as $part) {
            $rest = (int)($rest . $part) % 97;
        }
        return $rest === 1;
    }

    /**
     * Trimmed value, the IBAN without spaces in upper case; null for empty, false for a value that is no string.
     */
    public static function normalized(string $field, mixed $value): string|null|false
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return false;
        }
        $value = $field === 'iban' ? strtoupper(preg_replace('/\s+/', '', $value)) : trim($value);
        return $value === '' ? null : $value;
    }

    /** data for the log: the IBAN (also in a nested profile) shortened to country and last four characters */
    public static function masked(array $data): array
    {
        if (isset($data['iban']) && is_string($data['iban']) && $data['iban'] !== 'invalid') {
            $iban = preg_replace('/\s+/', '', $data['iban']);
            $data['iban'] = substr($iban, 0, 2) . '...' . substr($iban, -4);
        }
        if (isset($data['profile']) && is_array($data['profile'])) {
            $data['profile'] = self::masked($data['profile']);
        }
        return $data;
    }
}
