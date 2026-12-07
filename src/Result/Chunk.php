<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

/** A retrieval-sized piece of the document: its Markdown, the text to embed, and the blocks it was built from. */
final readonly class Chunk
{
    /** @param list<Block> $blocks */
    public function __construct(
        public string $content,
        public string $embed,
        public array $blocks,
        public ?string $enriched = null,
    ) {
    }

    /** @param array<string, mixed> $chunk */
    public static function fromArray(array $chunk): self
    {
        return new self(
            (string) ($chunk['content'] ?? ''),
            (string) ($chunk['embed'] ?? ''),
            array_values(array_map(Block::fromArray(...), array_filter($chunk['blocks'] ?? [], \is_array(...)))),
            \is_string($chunk['enriched'] ?? null) ? $chunk['enriched'] : null,
        );
    }
}
