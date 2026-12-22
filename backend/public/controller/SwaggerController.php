<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Twig\Environment as Twig;
use OpenApi\Builder;
use OpenApi\Utils\Pipeline;
use Slim\Routing\RouteContext;

/**
 * Swagger PHP: https://github.com/zircote/swagger-php
 * OpenAPI Specification: https://swagger.io/specification/
 *
 * @OA\Info(
 *     title="Sell-Hive API",
 *     version="1.0.0",
 *     description="REST API of Sell-Hive. Sellers and the admin are identified by the PHP session (cookie), created by POST /backend/auth. Endpoints for the cashpoints (secret of a cashpoint, page Kassen) and for scheduled jobs use a secret in the path instead. Prices are in cent."
 * )
 * @OA\OpenApi(security={{"session": {}}})
 * @OA\Server(
 *     url="/",
 *     description="this installation (the url is set to common.basePath when swagger.json is generated)"
 * )
 * @OA\SecurityScheme(
 *     securityScheme="session",
 *     type="apiKey",
 *     in="cookie",
 *     name="PHPSESSID",
 *     description="PHP session cookie, set by the server on the first request and authenticated by POST /backend/auth (login as seller or admin). Required by all endpoints except those marked without authorization. Whether the admin is required, is noted in the summary; a missing or wrong session is answered with HTTP status 403."
 * )
 * @OA\SecurityScheme(
 *     securityScheme="cashpointSecret",
 *     type="apiKey",
 *     in="header",
 *     name="X-Cashpoint-Secret",
 *     description="secret of a cashpoint (page Kassen, generated when the cashpoint is created), required by the cashpoint endpoints; a header and not part of the path, so it is not written to the access logs. A missing or wrong secret is answered with HTTP status 403."
 * )
 * @OA\SecurityScheme(
 *     securityScheme="jobSecret",
 *     type="apiKey",
 *     in="header",
 *     name="X-Job-Secret",
 *     description="preshared secret of the scheduled jobs (setting on the page Einstellungen, generated at first); a header and not part of the path, so it is not written to the access logs. A missing or wrong secret is answered with HTTP status 403."
 * )
 * @OA\Tag(name="auth", description="login, logout and session")
 * @OA\Tag(name="seller", description="registration of sellers, their limit of items, management of sellers (admin)")
 * @OA\Tag(name="item", description="items (board games) of the logged in seller, all items (admin)")
 * @OA\Tag(name="pdf", description="labels and item list of the logged in seller as PDF, print settings of the labels")
 * @OA\Tag(name="fee", description="fee rules (admin) and settlement of the logged in seller: the listing fee is due for every item, the sale fee only for sold items; per type, the fee of an item is the sum of all rules of this type whose price range (over price_from up to price_to) contains its price, rounded to full cent. Details and example: backend/README.md, section Fees.")
 * @OA\Tag(name="sales", description="sales log: reports of sold items by the cashpoint, the SEPA credit transfer of the payouts and the settlement PDF of the sellers (admin)")
 * @OA\Tag(name="configuration", description="settings for the frontend")
 * @OA\Tag(name="settings", description="settings managed by the admin on the page Einstellungen, stored in the database table config; a setting never saved has its default value")
 * @OA\Tag(
 *     name="cashpoint",
 *     description="connection of the electronic cash registers: authorized by the secret of a cashpoint in the header X-Cashpoint-Secret (page Kassen, generated when the cashpoint is created; the cashpoint is stored with its sales), a call with a missing or invalid secret is answered with HTTP status 403. Invalid entries do not abort a report of sold items: they are skipped, counted in the result and logged. Card payments (optional): the cashpoint starts a payment at its SumUp Solo, asks for the status until it is no longer pending, the items are sold when SumUp reports the payment as successful."
 * )
 * @OA\Tag(name="cashpoints", description="cashpoints with their own secret, SumUp Solo terminals and their assignment, card payments (admin, page Kassen)")
 * @OA\Tag(name="jobs", description="scheduled jobs, called with the preshared secret of the jobs in the header X-Job-Secret (setting on the page Einstellungen, generated at first)")
 *
 * @OA\Schema(
 *     schema="PhpDateTime",
 *     description="date as serialized by PHP (DateTime)",
 *     @OA\Property(property="date", type="string", example="2025-03-07 00:00:00.000000"),
 *     @OA\Property(property="timezone_type", type="integer", example=3),
 *     @OA\Property(property="timezone", type="string", example="Europe/Berlin")
 * )
 * @OA\Schema(
 *     schema="ItemStateCounts",
 *     description="number of items per state (each item is counted in its current state only)",
 *     @OA\Property(property="created", type="integer"),
 *     @OA\Property(property="labeled", type="integer"),
 *     @OA\Property(property="transfered", type="integer"),
 *     @OA\Property(property="sold", type="integer")
 * )
 * @OA\Schema(
 *     schema="ItemSaveResult",
 *     description="valid and the saved item (item, only if valid), or for each invalid field the field name with 'invalid'",
 *     @OA\Property(property="valid", type="boolean"),
 *     @OA\Property(property="item", ref="#/components/schemas/Item"),
 *     @OA\Property(property="name", type="string", enum={"invalid"}),
 *     @OA\Property(property="publisher", type="string", enum={"invalid"}),
 *     @OA\Property(property="price", type="string", enum={"invalid"}),
 *     @OA\Property(property="unlabel", type="string", enum={"invalid"}),
 *     @OA\Property(property="donation", type="string", enum={"invalid"}, description="no boolean, or true but not enabled for the seller"),
 *     @OA\Property(property="multi_sale", type="string", enum={"invalid"}, description="no boolean, or true but not enabled for the seller"),
 *     @OA\Property(property="limit", type="string", enum={"invalid"}, description="the seller has reached their limit (only when adding)")
 * )
 * @OA\Schema(
 *     schema="SellerProfile",
 *     description="name, address, IBAN and account holder of a seller, entered by the seller on the page Daten (empty fields are null)",
 *     @OA\Property(property="mail", type="string", description="can not be changed"),
 *     @OA\Property(property="first_name", type="string", nullable=true),
 *     @OA\Property(property="last_name", type="string", nullable=true),
 *     @OA\Property(property="street", type="string", nullable=true),
 *     @OA\Property(property="house_number", type="string", nullable=true),
 *     @OA\Property(property="zip", type="string", nullable=true),
 *     @OA\Property(property="city", type="string", nullable=true),
 *     @OA\Property(property="iban", type="string", nullable=true, description="without spaces, upper case"),
 *     @OA\Property(property="account_holder", type="string", nullable=true, description="optional: holder of the account if not the seller"),
 *     @OA\Property(property="complete", type="boolean", description="all fields are filled (the account holder is optional)"),
 *     @OA\Property(property="locked", type="boolean", description="can not be changed anymore: an item of the seller is marked as handed over")
 * )
 * @OA\Schema(
 *     schema="Settings",
 *     required={"online", "registration_enabled", "start_title", "notice_error", "notice_error_text", "notice_warning", "notice_warning_text", "notice_success", "notice_success_text", "notice_info", "notice_info_text", "start_text", "seller_limit_max_step", "seller_limit_auto_accept", "seller_limit_init_till", "seller_limit_secret", "sepa_debtor_name", "sepa_debtor_iban", "sepa_debtor_bic", "sepa_remittance", "settlement_organizer", "settlement_title", "settlement_notice", "settlement_vat_percent", "settlement_transfer_until", "item_price_min", "item_price_max", "sumup_api_key", "sumup_merchant_code", "sumup_affiliate_app_id", "sumup_affiliate_key"},
 *     @OA\Property(property="online", type="boolean", description="false: the website shows only a notice, the admin can still log in (default true)"),
 *     @OA\Property(property="registration_enabled", type="boolean", description="sellers can register (default false)"),
 *     @OA\Property(property="start_title", type="string", minLength=1, maxLength=150, description="title of the start page"),
 *     @OA\Property(property="notice_error", type="boolean", description="the start page shows the error notice (red box) below the title (default false)"),
 *     @OA\Property(property="notice_error_text", type="string", maxLength=5000, description="HTML of the error notice, cleaned like start_text (default empty)"),
 *     @OA\Property(property="notice_warning", type="boolean", description="the start page shows the warning (yellow box) below the error notice (default false)"),
 *     @OA\Property(property="notice_warning_text", type="string", maxLength=5000, description="HTML of the warning, cleaned like start_text (default: notice of the test mode)"),
 *     @OA\Property(property="notice_success", type="boolean", description="the start page shows the success notice (green box) below the warning (default false)"),
 *     @OA\Property(property="notice_success_text", type="string", maxLength=5000, description="HTML of the success notice, cleaned like start_text (default empty)"),
 *     @OA\Property(property="notice_info", type="boolean", description="the start page shows the info notice (blue box) below the success notice (default false)"),
 *     @OA\Property(property="notice_info_text", type="string", maxLength=5000, description="HTML of the info notice, cleaned like start_text (default empty)"),
 *     @OA\Property(property="start_text", type="string", maxLength=15000, description="text of the start page as HTML (editor of the admin): cleaned with a whitelist (p, br, strong, b, em, i, u, s, ul, ol, li, h3, h4, h5, blockquote, hr, a with http / https / mailto), other elements and all other attributes are removed; {sofortfreigabe} is replaced by seller_limit_auto_accept on the start page"),
 *     @OA\Property(property="seller_limit_max_step", type="integer", minimum=1, maximum=1000, example=300, description="a seller may ask for at most this many items on the registration, or this many more than he has in a limit request (default 300)"),
 *     @OA\Property(property="seller_limit_auto_accept", type="integer", minimum=0, maximum=1000, example=10, description="a limit up to this value is granted at once on the registration, a higher request is sent to the admin (default 10)"),
 *     @OA\Property(property="seller_limit_init_till", type="string", format="date", nullable=true, example="2027-02-14", description="limit_till of new sellers: after this day the job DELETE /backend/seller/limit resets their limit to their number of items; null: no reset (default)"),
 *     @OA\Property(property="seller_limit_secret", type="string", pattern="^[A-Za-z0-9._~-]{8,128}$", description="preshared secret of the scheduled jobs (header X-Job-Secret of DELETE /backend/seller/limit)"),
 *     @OA\Property(property="sepa_debtor_name", type="string", maxLength=70, description="account holder of the organizer for the SEPA export of the payouts (default empty)"),
 *     @OA\Property(property="sepa_debtor_iban", type="string", nullable=true, description="IBAN of the organizer, spaces allowed, stored without spaces in upper case (default null)"),
 *     @OA\Property(property="sepa_debtor_bic", type="string", nullable=true, description="BIC of the bank of the organizer, 8 or 11 characters; null: IBAN only (default)"),
 *     @OA\Property(property="sepa_remittance", type="string", minLength=1, maxLength=100, description="remittance information of the payouts, the seller number is appended (default 'Erlös Flohmarkt')"),
 *     @OA\Property(property="settlement_organizer", type="string", maxLength=150, description="settlement PDF: organizer with address, first line of every settlement"),
 *     @OA\Property(property="settlement_title", type="string", maxLength=150, description="settlement PDF: title, e.g. Abrechnung Spieleflohmarkt 16. Bremer Spiele-Tage"),
 *     @OA\Property(property="settlement_notice", type="string", maxLength=250, description="settlement PDF: notice below the items"),
 *     @OA\Property(property="settlement_vat_percent", type="integer", minimum=0, maximum=100, description="settlement PDF: VAT rate contained in the fees, shown as column of the overview (default 19, 0: no column)"),
 *     @OA\Property(property="settlement_transfer_until", type="string", format="date", nullable=true, description="settlement PDF: the amount is transferred until this day; null: no date (default)"),
 *     @OA\Property(property="item_price_min", type="integer", nullable=true, minimum=50, maximum=32750, multipleOf=50, description="minimum item price in cent, null: no limit (default); checked only when an item is created or changed"),
 *     @OA\Property(property="item_price_max", type="integer", nullable=true, minimum=50, maximum=32750, multipleOf=50, description="maximum item price in cent, not below the minimum, null: no limit (default)"),
 *     @OA\Property(property="sumup_api_key", type="string", maxLength=200, description="SumUp: API key of the account (sup_sk_...), for card payments of the cashpoints at a SumUp Solo; empty: no card payments (default)"),
 *     @OA\Property(property="sumup_merchant_code", type="string", maxLength=32, description="SumUp: merchant code of the account, e.g. M1234567 (default empty)"),
 *     @OA\Property(property="sumup_affiliate_app_id", type="string", maxLength=200, description="SumUp: app id of the affiliate key (default empty)"),
 *     @OA\Property(property="sumup_affiliate_key", type="string", maxLength=200, description="SumUp: affiliate key, required by the SumUp Cloud API (default empty)")
 * )
 * @OA\Schema(
 *     schema="Cashpoint",
 *     @OA\Property(property="id", type="integer"),
 *     @OA\Property(property="name", type="string", example="Kasse 1"),
 *     @OA\Property(property="secret", type="string", description="secret of this cashpoint for the cashpoint endpoints (header X-Cashpoint-Secret)"),
 *     @OA\Property(property="sumup_reader_id", type="string", nullable=true, description="assigned SumUp Solo (reader id), null: none")
 * )
 * @OA\Schema(
 *     schema="Payment",
 *     description="card payment of a cashpoint at its SumUp Solo",
 *     @OA\Property(property="id", type="integer"),
 *     @OA\Property(property="status", type="string", enum={"pending", "successful", "failed", "error"}, description="pending: waiting for SumUp, items reserved; successful: paid, items sold; failed: declined, cancelled or not started at the Solo; error: SumUp did not accept the payment"),
 *     @OA\Property(property="amount", type="integer", description="cent, prices and donations"),
 *     @OA\Property(property="donation", type="integer", description="cent, donations"),
 *     @OA\Property(property="failure_reason", type="string", nullable=true, description="for the log, not for customers"),
 *     @OA\Property(property="transaction_code", type="string", nullable=true, description="transaction code of SumUp when successful"),
 *     @OA\Property(property="created_at", type="string", description="ISO 8601"),
 *     @OA\Property(property="items", type="array", @OA\Items(
 *         @OA\Property(property="id", type="integer"),
 *         @OA\Property(property="donation", type="integer", description="cent")
 *     )),
 *     @OA\Property(property="sale", type="object", nullable=true, description="when successful: number of entries per result of the booking, as in confirm/sold (all sold unless the reservation had expired)",
 *         @OA\Property(property="sold", type="integer"),
 *         @OA\Property(property="already_sold", type="integer"),
 *         @OA\Property(property="reserved", type="integer"),
 *         @OA\Property(property="unknown", type="integer"),
 *         @OA\Property(property="invalid", type="integer"),
 *         @OA\Property(property="donation_denied", type="integer")
 *     )
 * )
 * @OA\Schema(
 *     schema="PrintSettings",
 *     description="position of the labels on the sheet in millimeters",
 *     required={"page_init_x", "page_init_y", "label_space_x", "label_space_y", "label_width", "label_height"},
 *     @OA\Property(property="page_init_x", type="number", minimum=1, maximum=25, example=8, description="left margin of the sheet"),
 *     @OA\Property(property="page_init_y", type="number", minimum=1, maximum=25, example=14.5, description="top margin of the sheet"),
 *     @OA\Property(property="label_space_x", type="number", minimum=0, maximum=5, example=2.5, description="horizontal space between labels"),
 *     @OA\Property(property="label_space_y", type="number", minimum=0, maximum=5, example=0.3, description="vertical space between labels"),
 *     @OA\Property(property="label_width", type="number", minimum=63, maximum=64, example=63.5),
 *     @OA\Property(property="label_height", type="number", minimum=28, maximum=30, example=29)
 * )
 * @OA\Schema(
 *     schema="PdfPath",
 *     @OA\Property(property="path", type="string", description="path of the generated PDF, relative to the base URL of the website", example="backend/pdf/abc123/2025-03-07_10h00m00s_etiketten.pdf")
 * )
 */
class SwaggerController
{
    private Logger $logger;
    private Twig $twig;

    public function __construct(Logger $logger, Twig $twig)
    {
        $this->logger = $logger;
        $this->twig = $twig;
    }

    public function show(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SwaggerController:show(...) ===');

        // relative to /backend/api, so it works with any common.basePath
        $response->getBody()->write($this->twig->render('swagger.twig', ['swaggerJsonUrl' => 'swagger.json']));

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function config(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SwaggerController:config(...) ===');

        $result = (new Builder($this->logger))
            ->addSource('index.php')
            ->addSource('controller/backend')
            ->addSource('controller/SwaggerController.php') // @OA\Info
            ->addSource('entity')
            ->setVersion('3.0.0')
            // keep all schemas, also those not referenced by an endpoint (e.g. PdfFile)
            ->withAugmenters(fn(Pipeline $augmenters) => $augmenters->configure(['cleanup' => ['enabled' => false]]))
            ->build();

        // Swagger UI takes the path of a relative server url literally, so it is an absolute path: the base path
        // of this installation (@OA\Server above)
        $servers = $result->openApi()?->servers;
        if (is_array($servers) && isset($servers[0])) {
            $servers[0]->url = RouteContext::fromRequest($request)->getBasePath() ?: '/';
        }

        $response->getBody()->write($result->toYaml());

        return $response;
    }
}
