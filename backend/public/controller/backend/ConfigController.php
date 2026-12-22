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
     *             @OA\Property(property="noticeError", type="boolean", description="show the error notice (noticeErrorText, red box) below the title of the start page"),
     *             @OA\Property(property="noticeErrorText", type="string", description="cleaned HTML ({sofortfreigabe} replaced)"),
     *             @OA\Property(property="noticeWarning", type="boolean", description="show the warning (noticeWarningText, yellow box) below the error notice"),
     *             @OA\Property(property="noticeWarningText", type="string", description="cleaned HTML ({sofortfreigabe} replaced)"),
     *             @OA\Property(property="noticeSuccess", type="boolean", description="show the success notice (noticeSuccessText, green box) below the warning"),
     *             @OA\Property(property="noticeSuccessText", type="string", description="cleaned HTML ({sofortfreigabe} replaced)"),
     *             @OA\Property(property="noticeInfo", type="boolean", description="show the info notice (noticeInfoText, blue box) below the success notice"),
     *             @OA\Property(property="noticeInfoText", type="string", description="cleaned HTML ({sofortfreigabe} replaced)"),
     *             @OA\Property(property="enableRegistration", type="boolean"),
     *             @OA\Property(property="startTitle", type="string", description="title of the start page"),
     *             @OA\Property(property="startText", type="string", description="text of the start page, cleaned HTML ({sofortfreigabe} replaced)"),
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

        $out = $this->settings->context();

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
