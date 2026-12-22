<?php

use Psr\Log\LoggerInterface as Logger;

class AuthService
{
    /** session key: the admin is logged in as a seller ($_SESSION['user'] is the seller), can go back to the admin */
    public const ADMIN_AS_SELLER = 'admin_as_seller';

    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function isNoUser(): bool
    {
        $isUserInSession = isset($_SESSION['user']);

        if ($isUserInSession) {
            $this->logger->debug('user session (ID:' . $_SESSION['user'] . ')');
            return false;
        } else {
            $this->logger->info('no user session');
            return true;
        }
    }

    /** the session of a seller is the admin logged in as this seller */
    public static function isAdminAsSeller(): bool
    {
        return isset($_SESSION['user']) && $_SESSION['user'] != LoginTokenService::ADMIN
            && !empty($_SESSION[self::ADMIN_AS_SELLER]);
    }

    public function isNoAdmin(): bool
    {
        if ($this->isNoUser()) {
            return true;
        }

        if ($_SESSION['user'] == -1) {
            $this->logger->debug('is admin session');
            return false;
        } else {
            $this->logger->info('no admin session');
            return true;
        }
    }
}
