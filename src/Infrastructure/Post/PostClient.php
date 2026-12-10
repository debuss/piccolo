<?php declare(strict_types=1);

namespace Infrastructure\Post;

use Closure;
use InvalidArgumentException;
use Domain\Post\{Post, PostClientInterface};
use Domain\Shared\Exception\NotFoundException;
use Infrastructure\Shared\Exception\ClientException;
use Postino\Exception\{DecodingFailed, HttpException};
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\{LoggerAwareInterface, LoggerAwareTrait, LogLevel};

/**
 * PostClient
 *
 * Example Infrastructure client for the bundled demo API — meant to be deleted or replaced once you add your
 * own domains. It adapts the PostApiInterface (the HTTP calls, made by Postino) to the Domain: the decoded JSON is
 * validated and mapped to Post models, and the errors of the API become exceptions of the Domain or of the
 * Infrastructure.
 */
class PostClient implements PostClientInterface, LoggerAwareInterface
{

    use LoggerAwareTrait;

    public function __construct(
        private readonly PostApiInterface $api
    ) {}

    public function getAll(): array
    {
        $posts = $this->call(fn (): array => $this->api->all());
        $this->logger?->info('Fetched {count} posts', ['count' => count($posts)]);

        return array_map($this->post(...), $posts);
    }

    public function getById(int $id): Post
    {
        return $this->post($this->call(fn (): array => $this->api->find($id), $id));
    }

    /**
     * @template T
     * @param Closure(): T $call
     * @return T
     * @throws NotFoundException When the post of the given id does not exist.
     * @throws ClientException When the API cannot be reached, answers an error or something else than expected.
     */
    private function call(Closure $call, ?int $id = null): mixed
    {
        try {
            return $call();
        } catch (HttpException $e) {
            $status = $e->getResponse()->getStatusCode();
            $this->logger?->log(
                $status === 404 ? LogLevel::INFO : LogLevel::WARNING,
                'The posts API answered {status}',
                ['method' => $e->getRequest()->getMethod(), 'url' => (string)$e->getRequest()->getUri(), 'status' => $status]
            );

            throw $id !== null && $status === 404
                ? NotFoundException::create('Post', $id)
                : ClientException::create(sprintf('Upstream request failed with status %d', $status), $e);
        } catch (DecodingFailed $e) {
            throw ClientException::create(sprintf('Upstream response is not valid: %s', $e->getMessage()), $e);
        } catch (ClientExceptionInterface $e) {
            $this->logger?->warning('The posts API cannot be reached: {error}', ['error' => $e->getMessage()]);

            throw ClientException::create($e->getMessage(), $e);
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
}
