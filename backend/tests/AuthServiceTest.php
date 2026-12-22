<?php

use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testAdminAsSeller(): void
    {
        $_SESSION = [];
        $this->assertFalse(AuthService::isAdminAsSeller(), 'no session');

        $_SESSION = ['user' => LoginTokenService::ADMIN];
        $this->assertFalse(AuthService::isAdminAsSeller(), 'admin');

        $_SESSION = ['user' => 49];
        $this->assertFalse(AuthService::isAdminAsSeller(), 'seller');

        $_SESSION = ['user' => 49, AuthService::ADMIN_AS_SELLER => true];
        $this->assertTrue(AuthService::isAdminAsSeller(), 'admin logged in as the seller');

        $_SESSION = ['user' => LoginTokenService::ADMIN, AuthService::ADMIN_AS_SELLER => true];
        $this->assertFalse(AuthService::isAdminAsSeller(), 'admin again (mark left over)');
    }

    public function testTheAdminLoggedInAsSellerIsNoAdmin(): void
    {
        $_SESSION = ['user' => 49, AuthService::ADMIN_AS_SELLER => true];
        $auth = new AuthService(new Psr\Log\NullLogger());
        $this->assertTrue($auth->isNoAdmin(), 'the admin pages are closed while logged in as a seller');
        $this->assertFalse($auth->isNoUser());
    }
}
