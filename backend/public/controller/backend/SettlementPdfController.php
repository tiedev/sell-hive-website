<?php /** @noinspection PhpUnused */

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Slim\Routing\RouteContext;

/**
 * Settlement PDF (admin): overview of all sellers and one settlement per seller (page "Verkaufslog"), or the
 * settlement of one seller (page "Verkäufer"). The amounts are the same as in the SEPA export.
 */
class SettlementPdfController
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
     *     path="/backend/sales/settlements/pdf",
     *     tags={"sales"},
     *     summary="settlement PDF of all sellers with items (admin): overview (landscape), then one settlement per seller (portrait, each on a new page)",
     *     description="Amounts as on the page Abrechnung and in the SEPA export (transfer only if positive and name and IBAN are set). Texts and transfer date from the settings.",
     *     security={{"session": {}}},
     *     @OA\Response(response="200", description="the PDF (download)", @OA\MediaType(mediaType="application/pdf")),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function all(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SettlementPdfController:all(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $settlements = $this->settlements->settlements();
        $reasons = self::reasons($settlements);
        $pdf = $this->newPdf();
        $pdf->addOverview($settlements, $reasons);
        foreach ($settlements as $settlement) {
            $pdf->addSeller($settlement, $reasons[$settlement['seller_id']] ?? null);
        }
        $this->logger->info('settlement PDF of ' . count($settlements) . ' sellers');

        return $this->pdf($response, $pdf, 'abrechnungen-' . date('Y-m-d') . '.pdf');
    }

    /**
     * @OA\Get(
     *     path="/backend/seller/{id}/settlement/pdf",
     *     tags={"seller"},
     *     summary="settlement PDF of one seller (admin, portrait), as in the settlement PDF of all sellers",
     *     security={{"session": {}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="seller id", @OA\Schema(type="integer")),
     *     @OA\Response(response="200", description="the PDF (download)", @OA\MediaType(mediaType="application/pdf")),
     *     @OA\Response(response="403", description="no admin session"),
     *     @OA\Response(response="404", description="no seller with this id")
     * )
     */
    public function seller(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SettlementPdfController:seller(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $sellerId = (int)RouteContext::fromRequest($request)->getRoute()->getArgument('id');
        $settlements = $this->settlements->settlements($sellerId);
        if (!$settlements) {
            return $response->withStatus(404);
        }

        $pdf = $this->newPdf();
        $pdf->addSeller($settlements[0], self::reasons($settlements)[$sellerId] ?? null);
        $this->logger->info('settlement PDF of seller ' . $sellerId);

        return $this->pdf($response, $pdf, 'abrechnung-' . SettlementPdf::sellerNumber($sellerId) . '.pdf');
    }

    /** seller id => reason without transfer (as in the SEPA export) */
    public static function reasons(array $settlements): array
    {
        $sellers = array_map(fn($s) => array_intersect_key($s, array_flip(['seller_id', 'name', 'mail', 'iban', 'amount'])),
            $settlements);
        return array_column(SepaService::classify($sellers)['skipped'], 'reason', 'seller_id');
    }

    private function newPdf(): SettlementPdf
    {
        $settings = $this->settings->all();
        return new SettlementPdf([
            'organizer' => $settings['settlement_organizer'],
            'title' => $settings['settlement_title'],
            'notice' => $settings['settlement_notice'],
            'fee_note' => $settings['settlement_fee_note'],
            'transfer_until' => $settings['settlement_transfer_until'],
            'vat_percent' => $settings['settlement_vat_percent'],
        ], date('Y-m-d'));
    }

    private function pdf(Response $response, SettlementPdf $pdf, string $filename): Response
    {
        $response->getBody()->write($pdf->output());
        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withStatus(200);
    }
}
