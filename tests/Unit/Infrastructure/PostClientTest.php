<?php declare(strict_types=1);

use Domain\Post\Post;
use Domain\Shared\Exception\NotFoundException;
use Infrastructure\Post\PostClient;
use Infrastructure\Shared\Exception\ClientException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\{RequestFactoryInterface, RequestInterface, ResponseFactoryInterface, ResponseInterface, StreamFactoryInterface};

/**
 * A PostClient whose HTTP client answers with the given status and body, with the factories of the container.
 */
function postClient(int $status, string $body, ?Monolog\Handler\TestHandler $logs = null): PostClient
{
    $container = client()->container();
    $response = $container->get(ResponseFactoryInterface::class)->createResponse($status)
        ->withBody($container->get(StreamFactoryInterface::class)->createStream($body));

    $postClient = new PostClient(new readonly class ($response) implements ClientInterface {
        public function __construct(private ResponseInterface $response) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            return $this->response;
        }
    });
    $postClient->setRequestFactory($container->get(RequestFactoryInterface::class));
    $postClient->setLogger(new Monolog\Logger('test', $logs === null ? [] : [$logs]));

    return $postClient;
}

test('gives the posts of the API', function () {
    $posts = postClient(200, '[{"id": 1, "userId": 2, "title": "Title", "body": "Body"}]')->getAll();

    expect($posts)->toEqual([new Post(1, 2, 'Title', 'Body')]);
});

test('gives a post of the API, its numeric strings being integers', function () {
    expect(postClient(200, '{"id": "1", "userId": "2", "title": "Title", "body": "Body"}')->getById(1))
        ->toEqual(new Post(1, 2, 'Title', 'Body'));
});

test('throws a NotFoundException for an unknown post', function () {
    postClient(404, '{}')->getById(999);
})->throws(NotFoundException::class, 'Post "999" could not be found');

test('throws a ClientException when the API fails or answers something else than posts', function (int $status, string $body, string $message, bool $one) {
    $client = postClient($status, $body);

    expect(fn () => $one ? $client->getById(1) : $client->getAll())->toThrow(ClientException::class, $message);
})->with([
    'an error for a post' => [500, '{}', 'Upstream request failed with status 500', true],
    'an error for the list' => [503, '', 'Upstream request failed with status 503', false],
    'not JSON' => [200, '<html>', 'Upstream response is not valid JSON', false],
    'not a list' => [200, '{"id": 1}', 'Upstream response is not a list of posts', false],
    'not an object' => [200, '"post"', 'Upstream response is not a valid post: A post must be an object', true],
    'a field missing' => [200, '{"id": 1, "userId": 2, "title": "Title"}', 'The body of a post must be a string', true],
    'a field of another type' => [200, '{"id": "one", "userId": 2, "title": "Title", "body": "Body"}', 'The id of a post must be an integer', true],
]);

test('logs each answer of the API, as a warning for an error other than a missing post', function (int $status, string $level) {
    $logs = new Monolog\Handler\TestHandler();

    try {
        postClient($status, '{"id": 1, "userId": 2, "title": "Title", "body": "Body"}', $logs)->getById(1);
    } catch (RuntimeException) {
    }

    $record = $logs->getRecords()[0];

    expect($record->level->getName())->toBe($level)
        ->and($record->message)->toBe('The posts API answered {status} in {duration} ms')
        ->and($record->context)->toMatchArray([
            'method' => 'GET',
            'url' => 'https://jsonplaceholder.typicode.com/posts/1',
            'status' => $status,
        ])
        ->and($record->context['duration'])->toBeInt();
})->with([
    'found' => [200, 'INFO'],
    'not found' => [404, 'INFO'],
    'an error' => [500, 'WARNING'],
]);
