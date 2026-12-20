<?php

use Noodlehaus\Config;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Psr\Log\LoggerInterface as Logger;

/**
 * Without session: logs the user in again with the cookie of a saved login ("angemeldet bleiben", see
 * LoginTokenService). An invalid or expired cookie is deleted.
 */
class LoginTokenMiddleware implements MiddlewareInterface
{
    private Logger $logger;
    private Config $config;
    private LoginTokenService $tokens;

    public function __construct(Logger $logger, Config $config, LoginTokenService $tokens)
    {
        $this->logger = $logger;
        $this->config = $config;
        $this->tokens = $tokens;
    }

    public function process(Request $request, Handler $handler): Response
    {
        $cookie = $request->getCookieParams()[LoginTokenService::COOKIE] ?? null;
        if (isset($_SESSION['user']) || !is_string($cookie)) {
            return $handler->handle($request);
        }

        $user = $this->tokens->userOf($cookie, new DateTimeImmutable());
        // the admin login can be switched off in the configuration
        if ($user === LoginTokenService::ADMIN && !$this->config->get('admin.active')) {
            $user = null;
        }
        if ($user === null) {
            $this->logger->info('saved login invalid or expired, cookie deleted');
            return $handler->handle($request)->withAddedHeader('Set-Cookie',
                LoginTokenService::cookieHeader(null, null, LoginTokenService::isHttps($request->getServerParams())));
        }

        session_regenerate_id(true);
        $_SESSION['user'] = $user;
        $this->logger->info('logged in with saved login: ' . ($user === LoginTokenService::ADMIN ? 'admin' : 'seller ' . $user));
        return $handler->handle($request);
    }
}
