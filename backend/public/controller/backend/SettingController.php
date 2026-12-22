<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

class SettingController
{
    private Logger $logger;
    private AuthService $auth;
    private SettingService $settings;
    private DataResetService $dataReset;

    public function __construct(Logger $logger, AuthService $auth, SettingService $settings, DataResetService $dataReset)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->settings = $settings;
        $this->dataReset = $dataReset;
    }

    /**
     * @OA\Get(
     *     path="/backend/settings",
     *     tags={"settings"},
     *     summary="settings managed by the admin (page Einstellungen)",
     *     security={{"session": {}}},
     *     @OA\Response(response="200", description="all settings, default values for those never saved", @OA\JsonContent(ref="#/components/schemas/Settings")),
     *     @OA\Response(response="403", description="not logged in as admin")
     * )
     */
    public function get(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SettingController:get(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $settings = $this->settings->all();
        return $this->json($response, $settings, SettingService::masked($settings));
    }

    /**
     * @OA\Post(
     *     path="/backend/settings",
     *     tags={"settings"},
     *     summary="save the settings",
     *     description="All settings are required. If one is invalid, nothing is saved.",
     *     security={{"session": {}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/Settings")),
     *     @OA\Response(response="200", description="valid and the saved settings, or for each invalid setting 'invalid'",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="settings", ref="#/components/schemas/Settings"),
     *             @OA\Property(property="online", type="string", enum={"invalid"}),
     *             @OA\Property(property="registration_enabled", type="string", enum={"invalid"}),
     *             @OA\Property(property="start_title", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_error", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_error_text", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_warning", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_warning_text", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_success", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_success_text", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_info", type="string", enum={"invalid"}),
     *             @OA\Property(property="notice_info_text", type="string", enum={"invalid"}),
     *             @OA\Property(property="start_text", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_max_step", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_auto_accept", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_init_till", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_secret", type="string", enum={"invalid"}),
     *             @OA\Property(property="sepa_debtor_name", type="string", enum={"invalid"}),
     *             @OA\Property(property="sepa_debtor_iban", type="string", enum={"invalid"}),
     *             @OA\Property(property="sepa_debtor_bic", type="string", enum={"invalid"}),
     *             @OA\Property(property="sepa_remittance", type="string", enum={"invalid"}),
     *             @OA\Property(property="settlement_organizer", type="string", enum={"invalid"}),
     *             @OA\Property(property="settlement_title", type="string", enum={"invalid"}),
     *             @OA\Property(property="settlement_notice", type="string", enum={"invalid"}),
     *             @OA\Property(property="settlement_vat_percent", type="string", enum={"invalid"}),
     *             @OA\Property(property="settlement_transfer_until", type="string", enum={"invalid"}),
     *             @OA\Property(property="item_price_min", type="string", enum={"invalid"}),
     *             @OA\Property(property="item_price_max", type="string", enum={"invalid"}, description="also if above the minimum price"),
     *             @OA\Property(property="sumup_api_key", type="string", enum={"invalid"}),
     *             @OA\Property(property="sumup_merchant_code", type="string", enum={"invalid"}),
     *             @OA\Property(property="sumup_affiliate_app_id", type="string", enum={"invalid"}),
     *             @OA\Property(property="sumup_affiliate_key", type="string", enum={"invalid"})
     *         )
     *     ),
     *     @OA\Response(response="400", description="body is no JSON object"),
     *     @OA\Response(response="403", description="not logged in as admin")
     * )
     */
    public function save(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SettingController:save(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $in = $request->getParsedBody();
        if (!is_array($in)) {
            return $response->withStatus(400);
        }
        $this->logger->debug('input', SettingService::masked($in));

        $checked = SettingService::validate($in);
        $out = ['valid' => !$checked['invalid']];
        foreach ($checked['invalid'] as $field) {
            $out[$field] = 'invalid';
        }

        if ($out['valid']) {
            $this->settings->save($checked['values']);
            $out['settings'] = $this->settings->all();
        } else {
            $this->logger->debug('data invalid');
        }

        $logged = isset($out['settings']) ? ['settings' => SettingService::masked($out['settings'])] + $out : $out;
        return $this->json($response, $out, $logged);
    }

    /**
     * @OA\Delete(
     *     path="/backend/data",
     *     tags={"settings"},
     *     summary="reset: delete all operational data",
     *     description="Deletes all sellers with their print settings and PDFs, all items, sales and the sales log, e.g. after the test phase. Settings and fee rules stay unchanged, the ids are not reset. Cannot be undone; the page Einstellungen asks first and requires a confirmation word.",
     *     security={{"session": {}}},
     *     @OA\Response(response="200", description="number of deleted rows per table and of deleted PDF directories",
     *         @OA\JsonContent(
     *             @OA\Property(property="payment_item", type="integer"),
     *             @OA\Property(property="payment", type="integer"),
     *             @OA\Property(property="item_sale", type="integer"),
     *             @OA\Property(property="sale_report_item", type="integer"),
     *             @OA\Property(property="sale_report", type="integer"),
     *             @OA\Property(property="item", type="integer"),
     *             @OA\Property(property="seller_print_settings", type="integer"),
     *             @OA\Property(property="seller", type="integer"),
     *             @OA\Property(property="pdf_directories", type="integer")
     *         )
     *     ),
     *     @OA\Response(response="403", description="not logged in as admin")
     * )
     */
    public function resetData(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SettingController:resetData(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        return $this->json($response, $this->dataReset->reset());
    }

    /** @param array|null $logged what the log gets instead of $out (without the secrets) */
    private function json(Response $response, array $out, ?array $logged = null): Response
    {
        $this->logger->debug('output', $logged ?? $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
