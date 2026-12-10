<?php declare(strict_types=1);

use Piccolo\Application;
use Piccolo\Middleware\{ApiAcceptHeaderMiddleware, RequestIdMiddleware, SecurityHeadersMiddleware};
use Piccolo\OpenTelemetry\Http\{RouteSpanMiddleware, TracingMiddleware};
use Laminas\Stratigility\Handler\NotFoundHandler;
use Laminas\Stratigility\Middleware\{ErrorHandler, OriginalMessages};
use Mezzio\Router\Middleware\{DispatchMiddleware,
    ImplicitHeadMiddleware,
    ImplicitOptionsMiddleware,
    MethodNotAllowedMiddleware,
    RouteMiddleware};
use Mezzio\Cors\Configuration\ConfigurationInterface as CorsConfigurationInterface;
use Mezzio\Cors\Middleware\CorsMiddleware;
use Mezzio\Helper\BodyParams\BodyParamsMiddleware;
use Mezzio\ProblemDetails\ProblemDetailsMiddleware;
use Psr\Container\ContainerInterface;

/**
 * Middleware pipeline configuration
 *
 * @see https://docs.mezzio.dev/mezzio/v3/features/router/piping/
 */
return static function (Application $app, ContainerInterface $container): void
{
    // Trace the request with OpenTelemetry, continuing the trace of Caddy or of the client: first, so that its span
    // covers the whole pipeline, errors included. Nothing is traced without OTEL_EXPORTER_OTLP_ENDPOINT.
    $app->pipe(TracingMiddleware::class);

    // Identify the request (X-Request-Id header) and add its identifier to every log record. It comes before the
    // error handler, so that the errors are logged with the identifier and their responses have the header too.
    $app->pipe(RequestIdMiddleware::class);

    // Add the security headers (nosniff, Referrer-Policy, X-Frame-Options, and HSTS in production) to every response,
    // the error ones too, unless the handler set them. Replace or remove some of them in config/container.php.
    $app->pipe(SecurityHeadersMiddleware::class);

    // The error handler should be the first (most outer) middleware after it, to catch all exceptions.
    $app->pipe(ErrorHandler::class);

    // Keep the original request URI in the `originalUri` attribute, as middleware piped on a path (e.g. `/api`) only
    // see the URI without that path prefix.
    $app->pipe(OriginalMessages::class);

    // Answer the CORS requests (preflight included) of the origins allowed by CORS_ALLOWED_ORIGINS, and reject the
    // other origins with a 403. It must be piped before the routing, on every path, as it matches the routes on its
    // own. CORS is disabled when no origin is allowed: the middleware is not piped at all.
    if ($container->get(CorsConfigurationInterface::class)->allowedOrigins() !== []) {
        $app->pipe(CorsMiddleware::class);
    }

    // Pipe more middleware here that you want to execute on every request:
    // - bootstrapping
    // - pre-conditions
    // - modifications to outgoing responses
    //
    // Piped Middleware may be either callables or service names. Middleware may
    // also be passed as an array; each item in the array must resolve to
    // middleware eventually (i.e., callable or service name).
    //
    // Middleware can be attached to specific paths, allowing you to mix and match
    // applications under a common domain.  The handlers in each middleware
    // attached this way will see a URI with the matched path segment removed.
    //
    // i.e., path of "/api/member/profile" only passes "/member/profile" to $apiMiddleware
    // - $app->pipe('/api', $apiMiddleware);
    // - $app->pipe('/docs', $apiDocMiddleware);
    // - $app->pipe('/files', $filesMiddleware);
    $app->pipe('/api', [
        ApiAcceptHeaderMiddleware::class,
        ProblemDetailsMiddleware::class,
        BodyParamsMiddleware::class
    ]);

    // Register the routing middleware in the middleware pipeline.
    // This middleware registers the Mezzio\Router\RouteResult request attribute.
    $app->pipe(RouteMiddleware::class);

    // Give the route matched to the span and to the metrics of the request (http.route)
    $app->pipe(RouteSpanMiddleware::class);

    // The following handle routing failures for common conditions:
    // - HEAD request but no routes answer that method
    // - OPTIONS request but no routes answer that method
    // - method not allowed
    // Order here matters; the MethodNotAllowedMiddleware should be placed after the Implicit*Middleware.
    $app->pipe(ImplicitHeadMiddleware::class);
    $app->pipe(ImplicitOptionsMiddleware::class);
    $app->pipe(MethodNotAllowedMiddleware::class);

    // Add more middleware here that needs to introspect the routing results; this might include:
    // - route-based authentication
    // - route-based validation
    // - etc.

    // Register the dispatch middleware in the middleware pipeline.
    // This middleware uses the Mezzio\Router\RouteResult from the RouteMiddleware to generate a response if a route
    // was matched, otherwise it will go to the NotFoundHandler which will generate a 404 Not Found response.
    $app->pipe(DispatchMiddleware::class);

    // At this point, if no Response is returned by any middleware, the NotFoundHandler kicks in; alternately, you can
    // provide your own "Not Found" handler and replace it below.
    // This default one is provided by Laminas Stratigility.
    $app->pipe(NotFoundHandler::class);
};
