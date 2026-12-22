<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;
use Noodlehaus\Config;

class AuthController
{
    private Logger $logger;
    private Config $config;
    private MailService $mail;
    private LoginTokenService $tokens;
    private AuthService $auth;

    public function __construct(Logger $logger, Config $config, MailService $mail, LoginTokenService $tokens, AuthService $auth)
    {
        $this->auth = $auth;
        $this->tokens = $tokens;
        $this->logger = $logger;
        $this->config = $config;
        $this->mail = $mail;
    }

    /**
     * @OA\Get(
     *     path="/backend/auth",
     *     tags={"auth"},
     *     security={},
     *     summary="session for user exists?",
     *     @OA\Response(
     *         response="200",
     *         description="answer",
     *         @OA\JsonContent(
     *             @OA\Property(property="authenticated", type="boolean"),
     *             @OA\Property(property="admin", type="boolean"),
     *             @OA\Property(property="admin_as_seller", type="boolean", description="only for a seller: the admin is logged in as this seller (POST /backend/auth/seller/{id}) and can go back (DELETE /backend/auth/seller)"),
     *             @OA\Property(property="donation_enabled", type="boolean", description="only for a seller: may mark items that accept a donation"),
     *             @OA\Property(property="multi_sale_enabled", type="boolean", description="only for a seller: may mark items that can be sold more than once"),
     *             @OA\Property(property="profile_complete", type="boolean", description="only for a seller: name, address and IBAN are entered (page Meine Daten)")
     *        )
     *     )
     * )
     */
    public function isAuthenticated(Request $request, Response $response): Response
    {
        $this->logger->debug('=== AuthController:isAuthenticated(...) ===');

        $out = array();

        $out['authenticated'] = isset($_SESSION['user']);
        $out['admin'] = isset($_SESSION['user']) && $_SESSION['user'] == -1;

        // what the admin has enabled for the seller (marks of the items)
        if ($out['authenticated'] && !$out['admin']) {
            $seller = SellerQuery::create()->findOneById($_SESSION['user']);
            $out['donation_enabled'] = $seller?->getDonationEnabled() ?? false;
            $out['multi_sale_enabled'] = $seller?->getMultiSaleEnabled() ?? false;
            $out['profile_complete'] = $seller?->isProfileComplete() ?? false;
            $out['admin_as_seller'] = AuthService::isAdminAsSeller();
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/auth",
     *     tags={"auth"},
     *     security={},
     *     summary="create session when mail address and password are correct",
     *     @OA\Parameter(name="data",in="query",
     *         @OA\JsonContent(
     *             @OA\Property(property="mail", type="string"),
     *             @OA\Property(property="password", type="string"),
     *             @OA\Property(property="remember", type="boolean", default=false, description="angemeldet bleiben: saved login in an HttpOnly cookie, valid for login.rememberAdmin / login.rememberSeller of the configuration (default 2 hours / 7 days) or until the logout")
     *         )
     *     ),
     *     @OA\Response(
     *         response="200",
     *         description="login succesfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="login", type="boolean"),
     *             @OA\Property(property="admin", type="boolean")
     *         )
     *     ),
     *     @OA\Response(response="400", description="login failed")
     * )
     */
    public function login(Request $request, Response $response)
    {
        $this->logger->debug('=== AuthController:login(...) ===');

        $out = array();
        $out['login'] = true;
        $out['admin'] = false;

        $in = $request->getParsedBody();

        // never the password in the log
        $this->logger->debug('input', is_array($in) ? array_diff_key($in, ['password' => true]) : array());

        if (!v::keySet(v::key('mail'), v::key('password'), v::key('remember', v::boolVal(), false))->validate($in)) {
            $this->logger->debug('missing input "mail" and/or "password"');
            return $response->withStatus(400);
        }

        if (v::equals('admin')->validate($in['mail'])) {
            $this->logger->debug('is admin login');
            $out['admin'] = $this->config->get('admin.active');
        } elseif (v::email()->length(1, 254)->validate($in['mail'])) {
            $this->logger->debug('is user login');
            $out['mail'] = 'valid';
        } else {
            $this->logger->debug('invalid mail');
            $out['login'] = false;
        }

        if (!v::alnum()->length(1, 64)->validate($in['password'])) {
            $this->logger->debug('invalid password');
            $out['login'] = false;
        }

        if ($out['login'] && $out['admin']) {
            if (v::equals($this->config->get('admin.password'))->validate($in['password'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = LoginTokenService::ADMIN;
                unset($_SESSION[AuthService::ADMIN_AS_SELLER]);
                $this->logger->debug('admin login success');
            } else {
                $out['login'] = false;
                $this->logger->debug('admin login failed');
            }
        } elseif ($out['login']) {
            $seller = SellerQuery::create()->filterByMail($in['mail'])->filterByPassword($in['password'])->findOne();
            if ($seller == null) {
                $out['login'] = false;
                $this->logger->debug('user login failed');
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = $seller->getId();
                unset($_SESSION[AuthService::ADMIN_AS_SELLER]);
                $this->logger->debug('user login success');
            }
        } else {
            $this->logger->debug('login invalid');
        }

        // saved login ("angemeldet bleiben"); a successful login without it ends a saved login of this browser
        if (isset($_SESSION['user']) && $out['login']) {
            $response = $this->rememberLogin($request, $response, filter_var($in['remember'] ?? false, FILTER_VALIDATE_BOOLEAN));
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Delete(
     *     path="/backend/auth",
     *     tags={"auth"},
     *     security={},
     *     summary="destroy session from active user and its saved login (angemeldet bleiben) in this browser",
     *     @OA\Response(response="200", description="logged out successfully or logout not required")
     * )
     */
    public function logout(Request $request, Response $response)
    {
        $this->logger->debug('=== AuthController:logout(...) ===');

        // the active logout also ends the saved login of this browser
        $response = $this->forgetLogin($request, $response);

        if (isset($_SESSION['user'])) {
            $_SESSION = array();
            session_destroy();
            $this->logger->debug('logout success');
        } else {
            $this->logger->debug('logout not required');
        }
        return $response->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/auth/seller/{id}",
     *     tags={"auth"},
     *     security={{"session": {}}},
     *     summary="the admin logs in as this seller (admin only): the session is the one of the seller, the website looks the same as for the seller",
     *     description="The saved login of the admin (angemeldet bleiben) stays. DELETE /backend/auth/seller goes back to the admin, the logout ends the session.",
     *     @OA\Parameter(name="id", in="path", required=true, description="seller id", @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="logged in as the seller", @OA\JsonContent(@OA\Property(property="login", type="boolean"))),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="seller not found")
     * )
     */
    public function loginAsSeller(Request $request, Response $response, array $args): Response
    {
        $this->logger->debug('=== AuthController:loginAsSeller(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $seller = SellerQuery::create()->findPk((int)$args['id']);
        if ($seller === null) {
            $this->logger->debug('seller ' . $args['id'] . ' not found');
            return $response->withStatus(404);
        }

        session_regenerate_id(true);
        $_SESSION['user'] = $seller->getId();
        $_SESSION[AuthService::ADMIN_AS_SELLER] = true;
        $this->logger->info('admin logged in as seller ' . $seller->getId());

        $response->getBody()->write(json_encode(['login' => true], JSON_PRETTY_PRINT));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    /**
     * @OA\Delete(
     *     path="/backend/auth/seller",
     *     tags={"auth"},
     *     security={{"session": {}}},
     *     summary="the admin logged in as a seller (POST /backend/auth/seller/{id}) goes back to the admin",
     *     @OA\Response(response="200", description="the session is the one of the admin again", @OA\JsonContent(@OA\Property(property="admin", type="boolean"))),
     *     @OA\Response(response="403", description="no session of the admin as a seller")
     * )
     */
    public function backToAdmin(Request $request, Response $response): Response
    {
        $this->logger->debug('=== AuthController:backToAdmin(...) ===');

        if (!AuthService::isAdminAsSeller()) {
            $this->logger->info('back to the admin refused: no session of the admin as a seller');
            return $response->withStatus(403);
        }

        $sellerId = $_SESSION['user'];
        session_regenerate_id(true);
        $_SESSION['user'] = LoginTokenService::ADMIN;
        unset($_SESSION[AuthService::ADMIN_AS_SELLER]);
        $this->logger->info('admin back from seller ' . $sellerId);

        $response->getBody()->write(json_encode(['admin' => true], JSON_PRETTY_PRINT));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/auth/remind",
     *     tags={"auth"},
     *     security={},
     *     summary="generate new password for given mail address (and correct captcha)",
     *     @OA\Parameter(name="data",in="query",
     *         @OA\JsonContent(
     *             @OA\Property(property="mail", type="string")
     *         )
     *     ),
     *     @OA\Response(
     *         response="200",
     *         description="login succesfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="mailed", type="boolean")
     *         )
     *     )
     * )
     */
    public function remind(Request $request, Response $response)
    {
        $this->logger->debug('=== AuthController:remind(...) ===');

        /* TODO : recaptcha prüfen
        $recaptcha = new \ReCaptcha\ReCaptcha($secret);
        $resp = $recaptcha->verify($gRecaptchaResponse, $remoteIp);
        if ($resp->isSuccess()) {
            // verified!
        } else {
            $errors = $resp->getErrorCodes();
        }
        */

        $out = array();
        $out['mailed'] = false;

        $in = $request->getParsedBody();

        $this->logger->debug('input', isset($in) ? $in : array());

        if (v::email()->length(1, 254)->validate($in['mail'])) {
            $seller = SellerQuery::create()->filterByMail($in['mail'])->findOne();

            if ($seller == null) {
                $this->logger->debug('seller not found');
            } else {
                $seller->genPassword();
                $seller->save();
                // a new password ends the saved logins of the seller
                $this->tokens->deleteForSeller($seller->getId());

                $out['mailed'] = $this->mail->sendPasswordReminderToSeller($seller);
            }
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /** saves the login of the session user in a cookie (remember), or ends a saved login of this browser */
    private function rememberLogin(Request $request, Response $response, bool $remember): Response
    {
        if (!$remember) {
            return $this->forgetLogin($request, $response);
        }
        // a former saved login of this browser is replaced
        $cookie = $request->getCookieParams()[LoginTokenService::COOKIE] ?? null;
        if (is_string($cookie)) {
            $this->tokens->delete($cookie);
        }
        $token = $this->tokens->create((int)$_SESSION['user'], new DateTimeImmutable());
        $this->logger->info('saved login until ' . $token['expires']->format('Y-m-d H:i'));
        return $response->withAddedHeader('Set-Cookie', LoginTokenService::cookieHeader($token['value'], $token['expires'],
            LoginTokenService::isHttps($request->getServerParams())));
    }

    /** deletes the saved login of this browser (token and cookie), if there is one */
    private function forgetLogin(Request $request, Response $response): Response
    {
        $cookie = $request->getCookieParams()[LoginTokenService::COOKIE] ?? null;
        if (!is_string($cookie)) {
            return $response;
        }
        $this->tokens->delete($cookie);
        return $response->withAddedHeader('Set-Cookie',
            LoginTokenService::cookieHeader(null, null, LoginTokenService::isHttps($request->getServerParams())));
    }
}
