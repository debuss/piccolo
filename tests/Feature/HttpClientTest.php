<?php declare(strict_types=1);

use Http\Client\Exception\NetworkException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

afterEach(fn () => putenv('HTTP_CLIENT_TIMEOUT'));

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
