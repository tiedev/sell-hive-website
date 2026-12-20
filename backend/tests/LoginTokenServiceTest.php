<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoginTokenServiceTest extends TestCase
{
    public static function lifetimes(): array
    {
        return [
            'hours' => ['PT2H', 'PT2H', 7200],
            'days' => ['P7D', 'PT2H', 7 * 86400],
            'minutes' => ['PT30M', 'PT2H', 1800],
            'weeks' => ['P2W', 'PT2H', 14 * 86400],
            'missing: default' => [null, 'P7D', 7 * 86400],
            'empty: default' => ['', 'PT2H', 7200],
        ];
    }

    #[DataProvider('lifetimes')]
    public function testLifetime(?string $value, string $default, int $seconds): void
    {
        $interval = LoginTokenService::parseLifetime($value, $default);
        $start = new DateTimeImmutable('2027-01-10 12:00:00');
        $this->assertSame($seconds, $start->add($interval)->getTimestamp() - $start->getTimestamp());
    }

    public static function invalidLifetimes(): array
    {
        return [
            'text' => ['2 hours'],
            'seconds as number' => [7200],
            'only P' => ['P'],
            'T without time' => ['P1DT'],
            'zero' => ['PT0H'],
            'lower case' => ['pt2h'],
        ];
    }

    #[DataProvider('invalidLifetimes')]
    public function testInvalidLifetime(mixed $value): void
    {
        $this->assertNull(LoginTokenService::parseLifetime($value, 'PT2H'));
    }

    public function testParseCookie(): void
    {
        $selector = str_repeat('a1', 12);
        $validator = str_repeat('f0', 32);
        $this->assertSame([$selector, $validator], LoginTokenService::parse($selector . ':' . $validator));

        $this->assertNull(LoginTokenService::parse(''));
        $this->assertNull(LoginTokenService::parse($selector));
        $this->assertNull(LoginTokenService::parse($selector . ':' . substr($validator, 1)));
        $this->assertNull(LoginTokenService::parse(strtoupper($selector) . ':' . $validator));
        $this->assertNull(LoginTokenService::parse($selector . ':' . $validator . "\n"));
        $this->assertNull(LoginTokenService::parse("' OR 1=1 --:" . $validator));
    }

    public function testOnlyTheHashIsStored(): void
    {
        $validator = str_repeat('f0', 32);
        $hash = LoginTokenService::hash($validator);
        $this->assertSame(64, strlen($hash));
        $this->assertNotSame($validator, $hash);
        $this->assertSame(hash('sha256', $validator), $hash);
    }

    public function testCookieHeader(): void
    {
        $expires = new DateTimeImmutable('+7 days');
        $header = LoginTokenService::cookieHeader('abc:def', $expires, true);
        $this->assertStringStartsWith(LoginTokenService::COOKIE . '=abc:def; Path=/; Expires=', $header);
        $this->assertStringContainsString(gmdate('D, d M Y H:i:s \G\M\T', $expires->getTimestamp()), $header);
        $this->assertMatchesRegularExpression('/Max-Age=6048\d\d/', $header);
        $this->assertStringContainsString('; Secure; HttpOnly; SameSite=Lax', $header);

        $this->assertStringNotContainsString('Secure', LoginTokenService::cookieHeader('abc:def', $expires, false));
    }

    public function testDeleteCookieHeader(): void
    {
        $header = LoginTokenService::cookieHeader(null, null, false);
        $this->assertStringStartsWith(LoginTokenService::COOKIE . '=deleted; Path=/; Expires=Thu, 01 Jan 1970', $header);
        $this->assertStringContainsString('Max-Age=0', $header);
        $this->assertStringContainsString('HttpOnly', $header);
    }

    public function testHttps(): void
    {
        $this->assertTrue(LoginTokenService::isHttps(['HTTPS' => 'on']));
        $this->assertTrue(LoginTokenService::isHttps(['HTTPS' => '1']));
        $this->assertTrue(LoginTokenService::isHttps(['HTTP_X_FORWARDED_PROTO' => 'https']));
        $this->assertFalse(LoginTokenService::isHttps(['HTTPS' => 'off']));
        $this->assertFalse(LoginTokenService::isHttps([]));
        $this->assertFalse(LoginTokenService::isHttps(['HTTP_X_FORWARDED_PROTO' => 'http']));
    }
}
