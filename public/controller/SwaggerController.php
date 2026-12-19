<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface as Logger;
use Slim\Views\Twig as Twig;
use OpenApi\Builder;
use OpenApi\Utils\Pipeline;

/**
 * Swagger PHP: https://github.com/zircote/swagger-php
 * OpenAPI Specification: https://swagger.io/specification/
 *
 * @OA\Info(title="Sell-Hive API", version="1.0.0")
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

        // relative to /api, so it works with any common.basePath
        return $this->twig->render($response, 'swagger.twig', ['swaggerJsonUrl' => 'swagger.json']);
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
        $response->getBody()->write($result->toYaml());

        return $response;
    }
}
