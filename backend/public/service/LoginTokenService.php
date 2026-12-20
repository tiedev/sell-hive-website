<?php

use Noodlehaus\Config;
use Psr\Log\LoggerInterface as Logger;

/**
 * Saved login ("angemeldet bleiben"): the browser keeps a random token in an HttpOnly cookie, the table login_token
 * only the SHA-256 hash of its secret part. Without session, LoginTokenMiddleware logs the user in again with it,
 * until the token expires (fixed from the login: config login.rememberAdmin / login.rememberSeller) or the user logs
 * out actively. A new password of the seller ends all its saved logins.
 *
 * The token is not changed on use: the frontend sends several requests at once, a changed token would end the login
 * of the parallel requests. The lifetimes are short (default 2 hours for the admin, 7 days for sellers).
 */
class LoginTokenService
{
    public const COOKIE = 'sellhive_login';
    public const ADMIN = -1;

    private const DEFAULT_ADMIN = 'PT2H';
    private const DEFAULT_SELLER = 'P7D';
    private const PATTERN = '/^([0-9a-f]{24}):([0-9a-f]{64})\z/';

    private Logger $logger;
    private Config $config;

    public function __construct(Logger $logger, Config $config)
    {
        $this->logger = $logger;
        $this->config = $config;
    }

    /** lifetime of a saved login from the configuration, the default if missing or no ISO 8601 duration */
    public function lifetime(int $userId): DateInterval
    {
        $admin = $userId === self::ADMIN;
        $key = $admin ? 'login.rememberAdmin' : 'login.rememberSeller';
        $default = $admin ? self::DEFAULT_ADMIN : self::DEFAULT_SELLER;
        $lifetime = self::parseLifetime($this->config->get($key), $default);
        if ($lifetime === null) {
            $this->logger->warning($key . ' is no ISO 8601 duration like PT2H or P7D, using ' . $default);
            return new DateInterval($default);
        }
        return $lifetime;
    }

    /** ISO 8601 duration like PT2H or P7D; missing: the default; invalid or not positive: null */
    public static function parseLifetime(mixed $value, string $default): ?DateInterval
    {
        $value = $value === null || $value === '' ? $default : $value;
        if (!is_string($value) || !preg_match('/^P(?!$)(\d+Y)?(\d+M)?(\d+W)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?\z/', $value)) {
            return null;
        }
        try {
            $interval = new DateInterval($value);
        } catch (Exception) {
            return null;
        }
        $now = new DateTimeImmutable();
        return $now->add($interval) > $now ? $interval : null;
    }

    /**
     * Saves a new login for the user (seller id or ADMIN).
     *
     * @return array{value: string, expires: DateTimeImmutable} cookie value (selector:validator) and end of the login
     */
    public function create(int $userId, DateTimeImmutable $now): array
    {
        LoginTokenQuery::create()->filterByExpiresAt($now, \Propel\Runtime\ActiveQuery\Criteria::LESS_EQUAL)->delete();

        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expires = $now->add($this->lifetime($userId));

        $token = new LoginToken();
        $token->setFkSellerId($userId === self::ADMIN ? null : $userId);
        $token->setSelector($selector);
        $token->setValidatorHash(self::hash($validator));
        $token->setExpiresAt($expires);
        $token->save();

        return ['value' => $selector . ':' . $validator, 'expires' => $expires];
    }

    /** the user (seller id or ADMIN) of a valid, not expired cookie value, null otherwise (an expired token is deleted) */
    public function userOf(string $cookie, DateTimeImmutable $now): ?int
    {
        $parts = self::parse($cookie);
        if ($parts === null) {
            return null;
        }
        $token = LoginTokenQuery::create()->findOneBySelector($parts[0]);
        if ($token === null || !hash_equals($token->getValidatorHash(), self::hash($parts[1]))) {
            return null;
        }
        if ($token->getExpiresAt() <= $now) {
            $token->delete();
            return null;
        }
        return $token->getFkSellerId() ?? self::ADMIN;
    }

    /** ends the saved login of this cookie value (logout) */
    public function delete(string $cookie): void
    {
        $parts = self::parse($cookie);
        if ($parts !== null) {
            LoginTokenQuery::create()->filterBySelector($parts[0])->delete();
        }
    }

    /** ends all saved logins of the seller, e.g. after a new password */
    public function deleteForSeller(int $sellerId): int
    {
        return LoginTokenQuery::create()->filterByFkSellerId($sellerId)->delete();
    }

    /** [selector, validator] of a cookie value, null if malformed */
    public static function parse(string $cookie): ?array
    {
        return preg_match(self::PATTERN, $cookie, $match) ? [$match[1], $match[2]] : null;
    }

    public static function hash(string $validator): string
    {
        return hash('sha256', $validator);
    }

    /** Set-Cookie header value: HttpOnly, SameSite=Lax, Secure over HTTPS; null value deletes the cookie */
    public static function cookieHeader(?string $value, ?DateTimeInterface $expires, bool $secure): string
    {
        $parts = [self::COOKIE . '=' . ($value ?? 'deleted'), 'Path=/'];
        $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', $value === null ? 0 : $expires->getTimestamp());
        if ($value !== null) {
            $parts[] = 'Max-Age=' . max(0, $expires->getTimestamp() - time());
        } else {
            $parts[] = 'Max-Age=0';
        }
        if ($secure) {
            $parts[] = 'Secure';
        }
        $parts[] = 'HttpOnly';
        $parts[] = 'SameSite=Lax';
        return implode('; ', $parts);
    }

    /** the request came over HTTPS (also behind a proxy) */
    public static function isHttps(array $server): bool
    {
        return (!empty($server['HTTPS']) && strtolower((string)$server['HTTPS']) !== 'off')
            || strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
