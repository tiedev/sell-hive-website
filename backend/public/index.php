<?php

use DI\ContainerBuilder;
use Psr\Log\LoggerInterface as Logger;
use Slim\Factory\AppFactory;
use Noodlehaus\Config;

require_once 'vendor/autoload.php';
require_once 'propel/config.php';

// session cookie: not readable by JavaScript, not sent with requests from other sites, only over HTTPS if the site
// uses it; an unknown session id from the browser is not taken over (session fixation)
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => LoginTokenService::isHttps($_SERVER),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// init dependency injection (php-di)
$builder = new ContainerBuilder();
$builder->addDefinitions('config.php');
$container = $builder->build();

$app = AppFactory::createFromContainer($container);

$logger = $container->get(Logger::class);
$config = $container->get(Config::class);

// session of a seller that does not exist anymore (e.g. after the reset of the data, DELETE /backend/data): logged out;
// the admin logged in as this seller is the admin again
if (isset($_SESSION['user']) && $_SESSION['user'] != -1 && SellerQuery::create()->findPk($_SESSION['user']) === null) {
    if (AuthService::isAdminAsSeller()) {
        $logger->info('admin logged in as a deleted seller (ID:' . $_SESSION['user'] . '), back to the admin');
        $_SESSION['user'] = LoginTokenService::ADMIN;
    } else {
        $logger->info('session of a deleted seller (ID:' . $_SESSION['user'] . '), logged out');
        unset($_SESSION['user']);
    }
    unset($_SESSION[AuthService::ADMIN_AS_SELLER]);
}

$basePath = $config->get('common.basePath');
$displayErrorDetails = $config->get('slim.displayErrorDetails');
$logErrors = $config->get('slim.logErrors');
$logErrorDetails = $config->get('slim.logErrorDetails');

$logger->debug('config', [
    'basePath' => $basePath,
    'displayErrorDetails' => $displayErrorDetails,
    'logErrors' => $logErrors,
    'logErrorDetails' => $logErrorDetails
]);

if (!empty($basePath)) {
    $app->setBasePath($basePath);
}

$app->addRoutingMiddleware();

$app->addErrorMiddleware($displayErrorDetails, $logErrors, $logErrorDetails);

// The cashpoint app (cashpoint/) runs on another origin (browser, Android app): the cashpoint endpoints allow calls
// from every origin. They are authorized by the secret of the cashpoint in the header X-Cashpoint-Secret, not by
// cookies, so this opens nothing else.
// Added last, so it runs first and also marks error answers (403, 500).
$app->add(function ($request, $handler) {
    $response = $handler->handle($request);
    if (!str_contains($request->getUri()->getPath(), '/backend/cashpoint/')) {
        return $response;
    }
    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS')
        ->withHeader('Access-Control-Allow-Headers', 'Content-Type, ' . CashpointController::SECRET_HEADER)
        ->withHeader('Access-Control-Max-Age', '600');
});

// The user interface is a separate JavaScript application (frontend/), this is only the REST API. It lies in the
// directory backend/ of the website (the frontend in the directory above), so all its routes start with /backend;
// the directory itself leads to the API documentation.
$app->get('/backend/', fn($request, $response) => $response->withHeader('Location', 'api')->withStatus(302));

// === Swagger ===
$app->get('/backend/api', SwaggerController::class . ':show');

$app->get('/backend/swagger.json', SwaggerController::class . ':config');


// === AuthController ===
$app->get('/backend/auth', AuthController::class . ':isAuthenticated');

$app->post('/backend/auth', AuthController::class . ':login');

$app->delete('/backend/auth', AuthController::class . ':logout');

$app->post('/backend/auth/remind', AuthController::class . ':remind');

// the admin logs in as a seller (admin only), and goes back to the admin
$app->post('/backend/auth/seller/{id:[0-9]+}', AuthController::class . ':loginAsSeller');
$app->delete('/backend/auth/seller', AuthController::class . ':backToAdmin');


/** SellerController **/
// list sellers (admin only)
$app->get('/backend/sellers', SellerController::class . ':list');

// get seller info for specific user (admin only)
$app->get('/backend/seller/{id:[0-9]+}', SellerController::class . ':get');

// set seller limit (admin only)
$app->post('/backend/seller/{id:[0-9]+}', SellerController::class . ':edit');

// create new seller
$app->post('/backend/seller', SellerController::class . ':create');


/** SellerProfileController **/
// name, address and IBAN of the logged in seller (page "Daten")
$app->get('/backend/seller/profile', SellerProfileController::class . ':get');
$app->post('/backend/seller/profile', SellerProfileController::class . ':save');


/** SellerLimitController **/
// get item limit for active user
$app->get('/backend/seller/limit', SellerLimitController::class . ':get');

// open limit request
$app->post('/backend/seller/limitRequest', SellerLimitController::class . ':openRequest');

// reset limits if limit till is reached (scheduled job, secret in the header X-Job-Secret)
$app->delete('/backend/seller/limit', SellerLimitController::class . ':resetLimits');


/** ItemController **/
$app->get('/backend/item/count', ItemController::class . ':getCount');

$app->get('/backend/item', ItemController::class . ':listUserItems');

$app->get('/backend/items', ItemController::class . ':listAllItems');

// create new item for active user
$app->post('/backend/item', ItemController::class . ':createItem');

// get item for active user
$app->get('/backend/item/{id}', ItemController::class . ':getItem');

// edit item for active user
$app->post('/backend/item/{id}', ItemController::class . ':editItem');

$app->delete('/backend/item/{id}', ItemController::class . ':deleteItem');


/** PdfController **/
// create label pdf for active user
$app->post('/backend/pdf/label/item', PdfController::class . ':genLabelItemPdf');

// create test label pdf for active user
$app->post('/backend/pdf/label/test', PdfController::class . ':genLabelTestPdf');

// retrieve measurements for label pdf
$app->get('/backend/pdf/label/settings', PdfController::class . ':getLabelSettings');

// default measurements for label pdf (button "zurücksetzen")
$app->get('/backend/pdf/label/settings/default', PdfController::class . ':getLabelSettingsDefault');

// set user specific measurements for label pdf
$app->post('/backend/pdf/label/settings', PdfController::class . ':setLabelSettings');

// create item list pdf for active user
$app->get('/backend/pdf/list/item', PdfController::class . ':genItemList');

$app->get('/backend/pdf', PdfController::class . ':list');


/** FeeController **/
// fee rules (admin)
$app->get('/backend/fee/rules', FeeController::class . ':listRules');

$app->post('/backend/fee/rules', FeeController::class . ':createRule');

$app->post('/backend/fee/rules/{id:[0-9]+}', FeeController::class . ':editRule');

$app->delete('/backend/fee/rules/{id:[0-9]+}', FeeController::class . ':deleteRule');

// fees for example prices (admin)
$app->post('/backend/fee/preview', FeeController::class . ':preview');

// fees, revenue and profit of the items of the logged in seller
$app->get('/backend/settlement', FeeController::class . ':settlement');


/** SaleLogController **/
// reports of sold items by the cashpoint (admin)
$app->get('/backend/sales/log', SaleLogController::class . ':list');

/** SepaController **/
// SEPA credit transfer of the payouts (page "Verkaufslog")
$app->get('/backend/sales/sepa', SepaController::class . ':preview');
$app->get('/backend/sales/sepa/xml', SepaController::class . ':xml');

/** SettlementPdfController **/
// settlement PDF of all sellers (page "Verkaufslog") or of one seller (page "Verkäufer")
$app->get('/backend/sales/settlements/pdf', SettlementPdfController::class . ':all');
$app->get('/backend/seller/{id:[0-9]+}/settlement/pdf', SettlementPdfController::class . ':seller');

/** SellerListExcelController **/
// Excel list of the sellers for the payout (page "Verkaufslog")
$app->get('/backend/sales/excel', SellerListExcelController::class . ':excel');


/** CashpointAdminController **/
// cashpoints with their own secret and SumUp Solo, the SumUp Solo terminals, the last card payments (page "Kassen")
$app->get('/backend/cashpoints', CashpointAdminController::class . ':list');
$app->post('/backend/cashpoints', CashpointAdminController::class . ':create');
$app->get('/backend/cashpoints/payments', CashpointAdminController::class . ':payments');
$app->post('/backend/cashpoints/{id:[0-9]+}', CashpointAdminController::class . ':edit');
$app->delete('/backend/cashpoints/{id:[0-9]+}', CashpointAdminController::class . ':delete');
$app->get('/backend/sumup/readers', CashpointAdminController::class . ':readers');
$app->post('/backend/sumup/readers', CashpointAdminController::class . ':pairReader');
$app->delete('/backend/sumup/readers/{id}', CashpointAdminController::class . ':unpairReader');


/** SettingController **/
// settings managed by the admin (page "Einstellungen")
$app->get('/backend/settings', SettingController::class . ':get');
$app->post('/backend/settings', SettingController::class . ':save');
// reset: delete all operational data (sellers, items, sales), settings and fee rules stay
$app->delete('/backend/data', SettingController::class . ':resetData');

/** ConfigController **/
// settings for the frontend
$app->get('/backend/configuration/context', ConfigController::class . ':getContext');


/** CashPointController **/
// all authorized by the secret of a cashpoint in the header X-Cashpoint-Secret (see CashpointController)
// list sellers
$app->get('/backend/cashpoint/export/sellers', CashpointController::class . ':exportSellers');

// list items
$app->get('/backend/cashpoint/export/items', CashpointController::class . ':exportItems');

// confirm items transferred
$app->post('/backend/cashpoint/confirm/transfer', CashpointController::class . ':confirmTransfer');

// receipt for sold items
$app->post('/backend/cashpoint/confirm/sold', CashpointController::class . ':confirmSold');

// preflight requests of the browser for the cashpoint endpoints (CORS, see above)
$app->options('/backend/cashpoint/{path:.+}', fn($request, $response) => $response->withStatus(204));

// the cashpoint of the secret, card payment possible
$app->get('/backend/cashpoint/self', CashpointController::class . ':self');

// card payment at the SumUp Solo of the cashpoint: start, status, cancel
$app->post('/backend/cashpoint/payment', CashpointController::class . ':startPayment');
$app->get('/backend/cashpoint/payment/{id:[0-9]+}', CashpointController::class . ':paymentStatus');
$app->delete('/backend/cashpoint/payment/{id:[0-9]+}', CashpointController::class . ':cancelPayment');

// result of a card payment from SumUp (return_url of the checkout)
$app->post('/backend/sumup/webhook', CashpointController::class . ':sumUpWebhook');


$app->addBodyParsingMiddleware();

// saved login ("angemeldet bleiben"): without session the cookie logs the user in again (runs before the routes)
$app->add(LoginTokenMiddleware::class);

$app->run();
