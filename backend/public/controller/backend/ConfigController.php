<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

class ConfigController
{
    private Logger $logger;
    private SettingService $settings;

    public function __construct(Logger $logger, SettingService $settings)
    {
        $this->logger = $logger;
        $this->settings = $settings;
    }

    /**
     * @OA\Get(
     *     path="/backend/configuration/context",
     *     tags={"configuration"},
     *     security={},
     *     summary="settings for the frontend (from the settings of the admin, see GET /backend/settings)",
     *     @OA\Response(
     *         response="200",
     *         description="successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="online", type="boolean", description="false: the frontend shows only a notice and the login for the admin"),
     *             @OA\Property(property="testModeUntil", type="string", format="date", nullable=true, description="test mode notice on the start page up to and including this day; null: none (also after the day)"),
     *             @OA\Property(property="enableRegistration", type="boolean"),
     *             @OA\Property(property="manyItemsMessage", type="boolean"),
     *             @OA\Property(property="tooMuchItemsMessage", type="boolean"),
     *             @OA\Property(property="sellerLimitMaxStep", type="integer", description="maximum desired number of items on the registration"),
     *             @OA\Property(property="sellerLimitAutoAccept", type="integer", description="limit granted at once on the registration"),
     *             @OA\Property(property="itemPriceMin", type="integer", nullable=true, description="minimum item price in cent, null: no limit"),
     *             @OA\Property(property="itemPriceMax", type="integer", nullable=true, description="maximum item price in cent, null: no limit")
     *         )
     *     )
     * )
     */
    public function getContext(Request $request, Response $response): Response
    {
        $this->logger->debug('=== ConfigController:getContext(...) ===');

        $out = $this->settings->context((new DateTime('today'))->format('Y-m-d'));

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
