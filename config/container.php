<?php declare(strict_types=1);

use Borsch\Config\Config;
use Domain\Post\PostClientInterface;
use Http\Client\Curl\Client;
use Infrastructure\Post\{PostApiInterface, PostClient};
use Piccolo\Container\ContainerBuilder;
use Piccolo\Environment;
use Piccolo\OpenTelemetry\Http\TracingHttpClient;
use Piccolo\OpenTelemetry\ServiceProvider\OpenTelemetryServiceProvider;
use Piccolo\OpenTelemetry\Telemetry;
use Postino\ClientFactory;
use Postino\Loader\{EvalLoader, FileCacheLoader};
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\{RequestFactoryInterface, StreamFactoryInterface};

/*
 * ------------------------------------------
 * Container
 * ------------------------------------------
 *
 * The services of the framework (HTTP factories, logger, router, error handler, Problem Details, CORS, templates, ...)
 * are already registered by its service providers. Register the services of your application here, or in your own
 * service providers ($builder->addProvider(new MyServiceProvider())). A service registered again replaces the one of
 * the framework, e.g. another PSR-7 implementation:
 *
 *  $builder->addProvider(new HttpFactoryServiceProvider(new Psr17Factory(), new Psr17Factory(), ...));
 *
 * Each service has a lifetime:
 *  - singleton: a single instance for the whole application (in a FrankenPHP worker, for all the requests): it must
 *    not keep a state of a request;
 *  - scoped: a single instance per request (unit of work, current user, ...);
 *  - transient: a new instance on each resolution.
 *
 * The classes that are not registered (handlers, middlewares, ...) are autowired as transient services.
 *
 * For more information on the container: https://github.com/debuss/piccolo-container
 */
return static function (ContainerBuilder $builder, Config $config, Environment $environment): void
{
    // OpenTelemetry: traces, metrics and logs, exported to OTEL_EXPORTER_OTLP_ENDPOINT (disabled without it)
    $builder->addProvider(new OpenTelemetryServiceProvider());

    // The PSR-18 client of the application, whose HTTP calls are traced. curl has no timeout by default: an API that does
    // not answer would hold a worker (or a PHP-FPM process) until none is left to handle the requests. They are configured
    // in seconds, 0 (no timeout) being rejected.
    $milliseconds = static function (string $name, float $default) use ($config): int {
        $seconds = filter_var($config->getOrDefault($name) ?? $default, FILTER_VALIDATE_FLOAT);

        return is_float($seconds) && $seconds >= 0.001
            ? (int)round($seconds * 1000)
            : throw new InvalidArgumentException(sprintf('%s must be a positive number of seconds', $name));
    };
    $builder->singleton(
        ClientInterface::class,
        static fn (Telemetry $telemetry): ClientInterface => new TracingHttpClient(
            new Client(options: [
                CURLOPT_CONNECTTIMEOUT_MS => $milliseconds('HTTP_CLIENT_CONNECT_TIMEOUT', 3),
                CURLOPT_TIMEOUT_MS => $milliseconds('HTTP_CLIENT_TIMEOUT', 10),
            ]),
            $telemetry
        )
    );

    // Postino generates the implementations of the HTTP API interfaces (see Infrastructure\Post\PostApiInterface). In
    // production, the generated classes are written in the cache, so that OPcache keeps them: cache:warmup generates them
    // in this same directory.
    $builder->singleton(
        ClientFactory::class,
        static fn (ClientInterface $client, RequestFactoryInterface $requests, StreamFactoryInterface $streams): ClientFactory
            => new ClientFactory(
                $client,
                $requests,
                $streams,
                loader: $environment->isProduction() ? new FileCacheLoader(cache_path('postino')) : new EvalLoader()
            )
    );
    $builder->singleton(
        PostApiInterface::class,
        static function (ClientFactory $factory) use ($config): PostApiInterface {
            $url = filter_var(
                $config->getOrDefault('POSTS_API_URL') ?? 'https://jsonplaceholder.typicode.com',
                FILTER_VALIDATE_URL
            );

            return is_string($url)
                ? $factory->create(PostApiInterface::class, $url)
                : throw new InvalidArgumentException('POSTS_API_URL must be a URL');
        }
    );

    // As an example here, the PostClientInterface is defined to be resolved to the PostClient class, the
    // implementations from Infrastructure being only wired to the Domain interfaces here.
    $builder->singleton(PostClientInterface::class, PostClient::class);
};
