<?php declare(strict_types=1);

use Piccolo\{Application, Environment};
use Application\Handler\HealthCheck\PingHandler;
use Psr\Container\ContainerInterface;
use Routing\{AttributeRouteLoader, CachedRouteLoader};

/**
 * FastRoute route configuration
 *
 * Setup routes with a single request method:
 *
 *  $app->get('/', App\Handler\HomePageHandler::class, 'home');
 *  $app->post('/album', App\Handler\AlbumCreateHandler::class, 'album.create');
 *  $app->put('/album/{id:\d+}', App\Handler\AlbumUpdateHandler::class, 'album.put');
 *  $app->patch('/album/{id:\d+}', App\Handler\AlbumUpdateHandler::class, 'album.patch');
 *  $app->delete('/album/{id:\d+}', App\Handler\AlbumDeleteHandler::class, 'album.delete');
 *
 *  Or with multiple request methods:
 *
 *  $app->route('/contact', App\Handler\ContactHandler::class, ['GET', 'POST', ...], 'contact');
 *
 *  Or handling all request methods:
 *
 *  $app->route('/contact', App\Handler\ContactHandler::class)->setName('contact');
 *
 *  or:
 *
 *  $app->route(
 *      '/contact',
 *      App\Handler\ContactHandler::class,
 *      Mezzio\Router\Route::HTTP_METHOD_ANY,
 *      'contact'
 *  );
 *
 * @see https://github.com/nikic/FastRoute
 * @see https://docs.mezzio.dev/mezzio/v3/features/router/fast-route/
 */
return static function (Application $app, ContainerInterface $container): void
{
    // For convenience, Piccolo comes with an attribute-based route loader.
    // Which means you can focus on your handlers, defines a few attribute, and you will not need to come back here to
    // register your new route. You can define your route and its logic all at the same place (your handler).
    // For more information on AttributeRouteLoader : https://github.com/debuss/attribute-routing
    $routeLoader = new AttributeRouteLoader(
        'Application\\Handler',
        source_path('Application/Handler')
    );

    // Scanning the handlers and reading their attributes happens on every request, so the route definitions are cached
    // in production. Like the FastRoute cache, the file is never regenerated on its own: run `bin/console cache:warmup`
    // on each deployment.
    if ($container->get(Environment::class)->isProduction()) {
        $routeLoader = new CachedRouteLoader($routeLoader, cache_path('route-definitions.cache.php'));
    }

    // The middlewares of the #[Middleware] attributes (of the handler class, then of the method) are executed before
    // the handler, only for the routes they are defined on.
    foreach ($routeLoader->getRouteDefinitions() as $routeDefinition) {
        // The handler is [class, method]: the class is resolved from the container, e.g. a RequestHandlerInterface
        $handler = is_array($routeDefinition->handler) ? $routeDefinition->handler[0] ?? null : $routeDefinition->handler;
        if (!is_string($handler) || $routeDefinition->path === '') {
            throw new UnexpectedValueException(sprintf('Invalid route definition for "%s"', $routeDefinition->path));
        }

        $app->route(
            $routeDefinition->path,
            [...array_values($routeDefinition->middlewares), $handler],
            array_values($routeDefinition->methods),
            $routeDefinition->name !== '' ? $routeDefinition->name : null
        );
    }

    // You still can add route manually here
    $app->get('/api/ping', PingHandler::class, 'api.ping');
};
