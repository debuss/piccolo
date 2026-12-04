<?php declare(strict_types=1);

namespace Application\Handler\OpenApi;

use LogicException;
use Piccolo\Http\Handler;
use Piccolo\Middleware\HttpCacheMiddleware;
use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Routing\Attribute\{AsController, Get, Middleware};

#[AsController('/api/v1')]
class OpenApiSpecHandler extends Handler
{

    #[Get(path: '/openapi[.{format:yml|yaml}]', name: 'api.v1.openapi')]
    #[Middleware(HttpCacheMiddleware::class)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // The factories are set by the container (Awareness pattern) once the handler is resolved
        $responseFactory = $this->responseFactory ?? throw new LogicException('The response factory is not set');
        $streamFactory = $this->streamFactory ?? throw new LogicException('The stream factory is not set');

        return $responseFactory->createResponse(200)
            ->withBody($streamFactory->createStreamFromFile(storage_path('openapi.yaml')))
            ->withHeader('Content-Type', 'text/yaml');
    }
}
