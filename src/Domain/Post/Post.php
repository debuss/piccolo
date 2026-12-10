<?php declare(strict_types=1);

namespace Domain\Post;

use InvalidArgumentException;
use JsonSerializable;

final readonly class Post implements JsonSerializable
{

    public function __construct(
        private int $id,
        private int $userId,
        private string $title,
        private string $body
    ) {}

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidArgumentException When a field is missing or of an unexpected type.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::integer($data, 'id'),
            self::integer($data, 'userId'),
            self::string($data, 'title'),
            self::string($data, 'body')
        );
    }

    /**
     * @return array{id: int, userId: int, title: string, body: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->userId,
            'title' => $this->title,
            'body' => $this->body,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function integer(array $data, string $field): int
    {
        $value = $data[$field] ?? null;

        return match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int)$value,
            default => throw new InvalidArgumentException(sprintf('The %s of a post must be an integer', $field)),
        };
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        return is_string($value)
            ? $value
            : throw new InvalidArgumentException(sprintf('The %s of a post must be a string', $field));
    }
}
