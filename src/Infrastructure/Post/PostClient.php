<?php declare(strict_types=1);

namespace Infrastructure\Post;

use InvalidArgumentException;
use JsonException;
use LogicException;
use Psr\Http\Client\ClientExceptionInterface;
use Awareness\{RequestFactoryAwareInterface, RequestFactoryAwareTrait};
use Domain\Post\{Post, PostClientInterface};
use Domain\Shared\Exception\NotFoundException;
use Infrastructure\Shared\Exception\ClientException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait, LogLevel};

/**
 * PostClient
 *
 * Example Infrastructure client for the bundled demo API — meant to be deleted or replaced once you add your
 * own domains. The decoded response body is trusted as-is (no shape/type validation) since jsonplaceholder.typicode.com
 * is a stable fixture; a real client talking to a less predictable upstream should validate it before mapping to
 * a Domain model.
 */
class PostClient implements PostClientInterface, RequestFactoryAwareInterface, LoggerAwareInterface
{

    use RequestFactoryAwareTrait, LoggerAwareTrait;

    private const string URL = 'https://jsonplaceholder.typicode.com/posts';

    public function __construct(
        private readonly ClientInterface $client
    ) {}

    public function getAll(): array
    {
        $posts = $this->get(self::URL);

        if (!is_array($posts) || !array_is_list($posts)) {
            throw ClientException::create('Upstream response is not a list of posts');
        }

        return array_map($this->post(...), $posts);
    }

    public function getById(int $id): Post
    {
        return $this->post($this->get(self::URL . '/' . $id, $id));
    }

    /**
     * The decoded JSON body of the response.
     *
     * @throws NotFoundException When the post of the given id does not exist.
     * @throws ClientException When the request fails, or the response is an error or not JSON.
     */
    private function get(string $url, ?int $id = null): mixed
    {
        $request = $this->requestFactory()->createRequest('GET', $url);
        $start = hrtime(true);

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $this->logger?->warning('The posts API cannot be reached: {error}', ['url' => $url, 'error' => $e->getMessage()]);

            throw ClientException::create($e->getMessage(), previous: $e);
        }

        $status = $response->getStatusCode();
        $this->logger?->log(
            $status >= 400 && $status !== 404 ? LogLevel::WARNING : LogLevel::INFO,
            'The posts API answered {status} in {duration} ms',
            ['method' => 'GET', 'url' => $url, 'status' => $status, 'duration' => intdiv(hrtime(true) - $start, 1_000_000)]
        );

        if ($id !== null && $status === 404) {
            throw NotFoundException::create('Post', $id);
        }

        if ($status >= 400) {
            throw ClientException::create(sprintf('Upstream request failed with status %d', $status));
        }

        $response->getBody()->rewind();

        try {
            return json_decode($response->getBody()->getContents(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw ClientException::create('Upstream response is not valid JSON', previous: $e);
        }
    }

    /**
     * @throws ClientException When the data is not a valid post.
     */
    private function post(mixed $data): Post
    {
        try {
            return is_array($data)
                ? Post::fromArray($data)
                : throw new InvalidArgumentException('A post must be an object');
        } catch (InvalidArgumentException $e) {
            throw ClientException::create(sprintf('Upstream response is not a valid post: %s', $e->getMessage()), $e);
        }
    }

    /**
     * @throws LogicException When the client is not resolved from the container, which sets the factory.
     */
    private function requestFactory(): RequestFactoryInterface
    {
        return $this->requestFactory ?? throw new LogicException(
            'The request factory of the PostClient is not set: resolve it from the container, or call setRequestFactory()'
        );
    }
}
