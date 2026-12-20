<?php /** @noinspection PhpUnused */

use Propel\Runtime\ActiveQuery\Criteria;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;

/**
 * Sales log (admin): the reports of sold items by the cashpoint (see CashpointController::confirmSold).
 */
class SaleLogController
{
    private Logger $logger;
    private AuthService $auth;

    public function __construct(Logger $logger, AuthService $auth)
    {
        $this->logger = $logger;
        $this->auth = $auth;
    }

    /**
     * @OA\Get(
     *     path="/backend/sales/log",
     *     tags={"sales"},
     *     summary="all reports of sold items by the cashpoint, newest first (admin only)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="created_at", type="string", description="time of the report, ISO 8601"),
     *             @OA\Property(property="sold_at", type="string", nullable=true, description="time of the sale at the cashpoint if it reported it (sale while offline), ISO 8601"),
     *             @OA\Property(property="client_ip", type="string", nullable=true),
     *             @OA\Property(property="cashpoint_name", type="string", nullable=true, description="cashpoint that reported the sale (page Kassen), null: deleted cashpoint"),
     *             @OA\Property(property="payment", type="object", nullable=true, description="card payment (SumUp) of the sale, null: cash",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="amount", type="integer", description="cent"),
     *                 @OA\Property(property="transaction_code", type="string", nullable=true)
     *             ),
     *             @OA\Property(property="items", type="array", @OA\Items(
     *                 @OA\Property(property="reported_id", type="string", description="item id as sent by the cashpoint"),
     *                 @OA\Property(property="result", type="string", enum={"sold", "already_sold", "reserved", "unknown", "invalid", "donation_denied"}),
     *                 @OA\Property(property="item_id", type="integer", nullable=true),
     *                 @OA\Property(property="seller_id", type="integer", nullable=true),
     *                 @OA\Property(property="seller_name", type="string", nullable=true, description="current name of the seller"),
     *                 @OA\Property(property="item_name", type="string", nullable=true, description="at the time of the report"),
     *                 @OA\Property(property="item_price", type="integer", nullable=true, description="cent, at the time of the report"),
     *                 @OA\Property(property="donation", type="integer", description="cent, as reported by the cashpoint, 0 = none")
     *             ))
     *         ))
     *     ),
     *     @OA\Response(response="403", description="no admin session")
     * )
     */
    public function list(Request $request, Response $response): Response
    {
        $this->logger->debug('=== SaleLogController:list(...) ===');

        if ($this->auth->isNoAdmin()) {
            return $response->withStatus(403);
        }

        $reports = SaleReportQuery::create()
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->find();
        // load all entries at once instead of one query per report
        $reports->populateRelation('SaleReportItem');

        $out = array();
        $sellerIds = array();
        foreach ($reports as $report) {
            $flat = $report->toFlatArray();
            foreach ($flat['items'] as $item) {
                if ($item['seller_id'] !== null) {
                    $sellerIds[$item['seller_id']] = true;
                }
            }
            $out[] = $flat;
        }

        // cashpoints and card payments of the reports, at once
        $cashpointNames = array();
        foreach (CashpointQuery::create()->find() as $cashpoint) {
            $cashpointNames[$cashpoint->getId()] = $cashpoint->getName();
        }
        $payments = array();
        foreach (PaymentQuery::create()->filterByFkSaleReportId(null, Criteria::ISNOTNULL)->find() as $payment) {
            $payments[$payment->getFkSaleReportId()] = [
                'id' => $payment->getId(),
                'amount' => $payment->getAmount(),
                'transaction_code' => $payment->getTransactionCode(),
            ];
        }
        foreach ($reports as $index => $report) {
            $out[$index]['cashpoint_name'] = $cashpointNames[$report->getFkCashpointId()] ?? null;
            $out[$index]['sold_at'] = $report->getSoldAt('c');
            $out[$index]['payment'] = $payments[$report->getId()] ?? null;
        }

        $sellerNames = array();
        foreach (SellerQuery::create()->findPks(array_keys($sellerIds)) as $seller) {
            $sellerNames[$seller->getId()] = $seller->getDisplayName();
        }
        foreach ($out as &$report) {
            foreach ($report['items'] as &$item) {
                $item['seller_name'] = $sellerNames[$item['seller_id']] ?? null;
            }
        }
        unset($report, $item);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
