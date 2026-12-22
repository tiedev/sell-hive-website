<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

/**
 * Excel list of the sellers for the payout (admin, page "Verkaufslog"). The amounts are the same as in the settlement
 * PDF and the SEPA export.
 */
class SellerListExcelController
{
    private Logger $logger;
    private AuthService $auth;
    private SettlementReportService $settlements;
    private SettingService $settings;

    public function __construct(Logger $logger, AuthService $auth, SettlementReportService $settlements,
                                SettingService $settings)
    {
        $this->logger = $logger;
        $this->auth = $auth;
        $this->settlements = $settlements;
        $this->settings = $settings;
    }

    /**
     * @OA\Get(
     *     path="/backend/sales/excel",
     *     tags={"sales"},
     *     summary="Excel list (xlsx) of all sellers with items (admin): one row per seller",
     *     description="Columns: seller number, first name, last name, address (one line), mail, account holder (else first and last name), IBAN, number of handed over items, number of sold items (sales), gross revenue (prices and donations of the sales), sale fees, listing fees, payout (revenue - fees) and remittance information (as in the SEPA export). Amounts as on the page Abrechnung.",
     *     security={{"session": {}}},
     *     @OA\Response(response="200", description="the Excel file (download)",
     *         @OA\MediaType(mediaType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet")),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function excel(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SellerListExcelController:excel(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $settlements = $this->settlements->settlements();
        $xlsx = SellerListExcel::build($settlements, $this->settings->all()['sepa_remittance']);
        // number only, the personal data stays out of the log
        $this->logger->info('Excel list of ' . count($settlements) . ' sellers');

        $response->getBody()->write($xlsx);
        return $response
            ->withHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->withHeader('Content-Disposition', 'attachment; filename="verkaeufer-' . date('Y-m-d') . '.xlsx"')
            ->withStatus(200);
    }
}
