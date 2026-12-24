<?php declare(strict_types=1);

use Http\Client\Exception\NetworkException;
use Infrastructure\Post\PostApiInterface;
use Piccolo\Container\ContainerBuilder;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\{RequestFactoryInterface, RequestInterface, ResponseFactoryInterface, ResponseInterface};

afterEach(function () {
    putenv('HTTP_CLIENT_TIMEOUT');
    putenv('POSTS_API_URL');
});

test('gives up on an API that does not answer, after HTTP_CLIENT_TIMEOUT seconds', function () {
    putenv('HTTP_CLIENT_TIMEOUT=0.2');

    // Accepts the connections, without ever answering
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $container = client()->container();
    $request = $container->get(RequestFactoryInterface::class)
        ->createRequest('GET', 'http://' . stream_socket_get_name($server, false));

    expect(fn () => $container->get(ClientInterface::class)->sendRequest($request))
        ->toThrow(NetworkException::class, 'timed out');
});

test('rejects a timeout that is not a positive number of seconds', function (string $timeout) {
    putenv('HTTP_CLIENT_TIMEOUT=' . $timeout);

    client()->container()->get(ClientInterface::class);
})->with(['0', '-1', 'ten', ''])->throws(InvalidArgumentException::class, 'HTTP_CLIENT_TIMEOUT must be a positive number of seconds');

test('calls the posts API of POSTS_API_URL', function () {
    putenv('POSTS_API_URL=https://posts.example.com/v2');

    $http = new class implements ClientInterface {
        public ?RequestInterface $request = null;

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->request = $request;

            return client()->container()->get(ResponseFactoryInterface::class)->createResponse(404);
        }
    };

    client(fn (ContainerBuilder $builder) => $builder->instance(ClientInterface::class, $http))
        ->get('/api/v1/posts/1')->assertStatus(404);

    expect((string)$http->request?->getUri())->toBe('https://posts.example.com/v2/posts/1');
});

test('rejects a POSTS_API_URL that is not a URL', function () {
    putenv('POSTS_API_URL=posts');

    client()->container()->get(PostApiInterface::class);
})->throws(InvalidArgumentException::class, 'POSTS_API_URL must be a URL');
