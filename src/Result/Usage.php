<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

final readonly class Usage
{
    /** @param array<string, mixed> $raw the usage block as Reducto sent it, with its per-model breakdown */
    public function __construct(
        public int $pages,
        public ?float $credits = null,
        public array $raw = [],
    ) {
    }

    /** @param array<string, mixed> $usage */
    public static function fromArray(array $usage): self
    {
        return new self((int) ($usage['num_pages'] ?? 0), is_numeric($usage['credits'] ?? null) ? (float) $usage['credits'] : null, $usage);
    }
}
