<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Log\LoggerInterface as Logger;
use Respect\Validation\Validator as v;

class PdfController
{
    private Logger $logger;
    private FeeService $fees;

    public function __construct(Logger $logger, FeeService $fees)
    {
        $this->logger = $logger;
        $this->fees = $fees;
    }

    /**
     * @OA\Post(
     *     path="/backend/pdf/label/item",
     *     tags={"pdf"},
     *     summary="labels for all items of the logged in seller that have no label yet",
     *     description="The items are marked as labeled. A label sheet has 27 labels (3 columns, 9 rows), arranged with the print settings of the seller.",
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"startPosition", "multiplier"},
     *         @OA\Property(property="startPosition", type="integer", minimum=0, maximum=26, description="first free label on the first sheet (0 = top left), to reuse a partly used sheet"),
     *         @OA\Property(property="multiplier", type="integer", minimum=1, maximum=3, description="labels per item")
     *     )),
     *     @OA\Response(response="200", description="valid and the path of the PDF, or for each invalid field the field name with 'invalid'",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="path", type="string", description="path of the PDF, relative to the base URL, only if valid"),
     *             @OA\Property(property="startPosition", type="string", enum={"invalid"}),
     *             @OA\Property(property="multiplier", type="string", enum={"invalid"})
     *         )
     *     ),
     *     @OA\Response(response="403", description="no user session"),
     *     @OA\Response(response="500", description="no JSON object")
     * )
     */
    public function genLabelItemPdf(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:genLabelItemPdf(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = array();
        $out['valid'] = true;

        $in = $request->getParsedBody();

        if (is_array($in)) {
            $this->logger->debug('input', $in);
        } else {
            $this->logger->debug('parsed body is no array');
            return $response->withStatus(500);
        }

        if (!v::intVal()->between(0, UserLabelPdf::ITEMS_PER_PAGE - 1, true)->validate($in['startPosition'])) {
            $out['startPosition'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::intVal()->between(1, 3, true)->validate($in['multiplier'])) {
            $out['multiplier'] = 'invalid';
            $out['valid'] = false;
        }

        if ($out['valid']) {
            $itemPdf = new UserLabelItemPdf($this->logger);
            $itemPdf->setSeller($_SESSION['user']);
            $itemPdf->setStartIndex($in['startPosition']);
            $itemPdf->setMultiplier($in['multiplier']);
            $out['path'] = $itemPdf->generate();
        } else {
            $this->logger->debug('data invalid');
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/pdf/label/test",
     *     tags={"pdf"},
     *     summary="test page with the frames of all labels, to check the print settings of the logged in seller",
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/PdfPath")),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function genLabelTestPdf(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:genLabelTestPdf(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = array();

        $testPdf = new UserLabelTestPdf($this->logger);
        $testPdf->setSeller($_SESSION['user']);
        $out['path'] = $testPdf->generate();

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/pdf/label/settings",
     *     tags={"pdf"},
     *     summary="print settings of the labels of the logged in seller (defaults if not saved yet)",
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/PrintSettings")),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function getLabelSettings(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:getLabelSettings(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $settings = SellerPrintSettingsQuery::create()->getOneOrDefaultByFkSellerId($_SESSION['user']);

        $out = $settings->toFlatArray();

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/pdf/label/settings/default",
     *     tags={"pdf"},
     *     summary="default print settings of the labels (button zurücksetzen in the dialog Ausrichtung anpassen)",
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/PrintSettings")),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function getLabelSettingsDefault(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:getLabelSettingsDefault(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = SellerPrintSettings::initWithDefaults($_SESSION['user'])->toFlatArray();

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Post(
     *     path="/backend/pdf/label/settings",
     *     tags={"pdf"},
     *     summary="save the print settings of the labels of the logged in seller",
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/PrintSettings")),
     *     @OA\Response(response="200", description="valid, or for each invalid field the field name with 'invalid' (nothing is saved then)",
     *         @OA\JsonContent(
     *             @OA\Property(property="valid", type="boolean"),
     *             @OA\Property(property="page_init_x", type="string", enum={"invalid"}),
     *             @OA\Property(property="page_init_y", type="string", enum={"invalid"}),
     *             @OA\Property(property="label_space_x", type="string", enum={"invalid"}),
     *             @OA\Property(property="label_space_y", type="string", enum={"invalid"}),
     *             @OA\Property(property="label_width", type="string", enum={"invalid"}),
     *             @OA\Property(property="label_height", type="string", enum={"invalid"})
     *         )
     *     ),
     *     @OA\Response(response="403", description="no user session"),
     *     @OA\Response(response="500", description="no JSON object")
     * )
     */
    public function setLabelSettings(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:setLabelSettings(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = array();
        $out['valid'] = true;

        $in = $request->getParsedBody();
        if (is_array($in)) {
            $this->logger->debug('input', $in);
        } else {
            $this->logger->debug('parsed body is no array');
            return $response->withStatus(500);
        }

        if (!v::number()->between(1, 25)->validate($in['page_init_x'])) {
            $out['page_init_x'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::number()->between(1, 25)->validate($in['page_init_y'])) {
            $out['page_init_y'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::number()->between(0, 5)->validate($in['label_space_x'])) {
            $out['label_space_x'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::number()->between(0, 5)->validate($in['label_space_y'])) {
            $out['label_space_y'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::number()->between(63, 64)->validate($in['label_width'])) {
            $out['label_width'] = 'invalid';
            $out['valid'] = false;
        }

        if (!v::number()->between(28, 30)->validate($in['label_height'])) {
            $out['label_height'] = 'invalid';
            $out['valid'] = false;
        }

        if ($out['valid']) {
            $settings = SellerPrintSettingsQuery::create()->getOneOrDefaultByFkSellerId($_SESSION['user']);
            $this->logger->debug('settings default', $settings->toFlatArray());
            $settings->setPageInitX($in['page_init_x']);
            $settings->setPageInitY($in['page_init_y']);
            $settings->setLabelSpaceX($in['label_space_x']);
            $settings->setLabelSpaceY($in['label_space_y']);
            $settings->setLabelWidth($in['label_width']);
            $settings->setLabelHeight($in['label_height']);
            $settings->save();
        }

        $this->logger->debug('output', $out);

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/pdf/list/item",
     *     tags={"pdf"},
     *     summary="item list of the logged in seller for the handover, with the sum of the listing fees",
     *     @OA\Response(response="200", description="successful operation", @OA\JsonContent(ref="#/components/schemas/PdfPath")),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function genItemList(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:genItemList(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $out = array();

        $itemListPdf = new ItemListPdf($this->logger, $this->fees);
        $itemListPdf->setSeller($_SESSION['user']);
        $itemListPdf->initItems();
        $out['path'] = $itemListPdf->generate();

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }

    /**
     * @OA\Get(
     *     path="/backend/pdf",
     *     tags={"pdf"},
     *     summary="all generated PDFs of the logged in seller (not used by the frontend)",
     *     @OA\Response(response="200", description="successful operation",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/PdfFile"))
     *     ),
     *     @OA\Response(response="403", description="no user session")
     * )
     */
    public function list(Request $request, Response $response): Response
    {
        $this->logger->debug('=== PdfController:list(...) ===');

        if (!isset($_SESSION['user'])) {
            $this->logger->debug('no user session');
            return $response->withStatus(403);
        }

        $seller = SellerQuery::create()->findOneById($_SESSION['user']);
        $path = 'pdf/' . $seller->getPathSecret();
        $files = array_diff(scandir($path), array('.', '..'));

        $out = array();

        foreach ($files as $file) {
            $pdfFile = new Entity\PdfFile();
            $pdfFile->type = 'labels';
            $pdfFile->name = basename($file, '.pdf');
            $pdfFile->url = UserPdf::URL_PREFIX . $path . '/' . $file;
            $out[] = $pdfFile;
        }

        $response->getBody()->write(json_encode($out, JSON_PRETTY_PRINT));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }
}
