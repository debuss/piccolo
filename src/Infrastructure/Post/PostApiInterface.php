<?php declare(strict_types=1);

namespace Infrastructure\Post;

use Postino\Attribute\{Get, Headers, Path, Returns};

/**
 * PostApiInterface
 *
 * The HTTP API of the posts, declared with the attributes of Postino (debuss-a/postino): Postino generates its
 * implementation, on top of the PSR-18 client of the container (see config/container.php). It speaks the language of
 * the API (decoded JSON), the PostClient adapts it to the Domain.
 */
#[Headers(['Accept' => 'application/json'])]
interface PostApiInterface
{

    /**
     * @return list<mixed>
     */
    #[Get('/posts')]
    #[Returns('list')]
    public function all(): array;

    /**
     * @return array<mixed>
     */
    #[Get('/posts/{id}')]
    public function find(#[Path] int $id): array;
}
