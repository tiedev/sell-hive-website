<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

class SettingController
{
    private Logger $logger;
    private AuthService $auth;
    private SettingService $settings;

    public function __construct(Logger $logger, AuthService $auth, SettingService $settings)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->settings = $settings;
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
     *             @OA\Property(property="test_mode_until", type="string", enum={"invalid"}),
     *             @OA\Property(property="registration_enabled", type="string", enum={"invalid"}),
     *             @OA\Property(property="many_items_message", type="string", enum={"invalid"}),
     *             @OA\Property(property="too_much_items_message", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_max_step", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_auto_accept", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_init_till", type="string", enum={"invalid"}),
     *             @OA\Property(property="cashpoint_secret", type="string", enum={"invalid"}),
     *             @OA\Property(property="seller_limit_secret", type="string", enum={"invalid"})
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
