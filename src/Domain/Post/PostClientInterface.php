<?php declare(strict_types=1);

namespace Domain\Post;

use Domain\Shared\Exception\{NotFoundException, UnavailableException};

interface PostClientInterface
{

    /**
     * @return Post[]
     *
     * @throws UnavailableException When the posts cannot be obtained
     */
    public function getAll(): array;

    /**
     * @throws NotFoundException When no post exists with this id
     * @throws UnavailableException When the post cannot be obtained
     */
    public function getById(int $id): Post;
}
