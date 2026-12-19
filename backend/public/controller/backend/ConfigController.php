<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Noodlehaus\Config;

class ConfigController
{
    private Logger $logger;
    private Config $config;
    private SettingService $settings;

    public function __construct(Logger $logger, Config $config, SettingService $settings)
    {
        $this->settings = $settings;
        $this->logger = $logger;
        $this->config = $config;
    }

    /**
     * @OA\Get(
     *     path="/backend/configuration/context",
     *     tags={"configuration"},
     *     security={},
     *     summary="settings for the frontend (section 'context' of the configuration)",
     *     @OA\Response(
     *         response="200",
     *         description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="online", type="boolean"),
     *             @OA\Property(property="displayTestModeInfo", type="boolean"),
     *             @OA\Property(property="enableRegistration", type="boolean"),
     *             @OA\Property(property="manyItemsMessage", type="boolean"),
     *             @OA\Property(property="tooMuchItemsMessage", type="boolean"),
     *             @OA\Property(property="itemsTransferred", type="boolean"),
             @OA\Property(property="sellerLimitMaxStep", type="integer", description="maximum desired number of items on the registration (setting seller_limit_max_step)")
     *         )
     *     )
     * )
     */
    public function getContext(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ConfigController:getContext(...) ===');

        $context = $this->config->get('context');
        $out = array();
        foreach (['online', 'displayTestModeInfo', 'enableRegistration', 'manyItemsMessage', 'tooMuchItemsMessage', 'itemsTransferred'] as $key) {
            $out[$key] = (bool)($context[$key] ?? false);
        }
        // the registration form shows the allowed range of the desired number of items
        $out['sellerLimitMaxStep'] = $this->settings->sellerLimitMaxStep();

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/configuration/writeProtectionTime",
     *     tags={"configuration"},
     *     security={},
     *     summary="time from which items can not be changed anymore: not implemented",
     *     deprecated=true,
     *     @OA\Response(response="200", description="always the text 'not implemented'", @OA\JsonContent(type="string", example="not implemented"))
     * )
     */
    public function getWriteProtectionTime(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ConfigController:getTimes(...) ===');

        // TODO : get from config file
        //$out = ConfigQuery::getTimestamp('WRITE_PROTECTION_TIME');
        $out = 'not implemented';

        $this->logger->debug('output', [$out]);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
