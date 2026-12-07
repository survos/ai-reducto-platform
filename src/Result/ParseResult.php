<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

/** A finished Reducto Parse: the document as chunks of located blocks, with usage and links back to Reducto. */
final readonly class ParseResult
{
    /**
     * @param list<Chunk>               $chunks
     * @param array<string, mixed>|null $ocr    word- and line-level OCR, when `settings.return_ocr_data` was set
     */
    public function __construct(
        public string $jobId,
        public array $chunks,
        public Usage $usage,
        public float $duration = 0.0,
        public ?array $ocr = null,
        public ?string $studioLink = null,
        public ?string $pdfUrl = null,
    ) {
    }

    /**
     * @param array<string, mixed> $response a ParseResponse whose result is inline (type "full")
     */
    public static function fromArray(array $response): self
    {
        $result = \is_array($response['result'] ?? null) ? $response['result'] : [];

        return new self(
            (string) ($response['job_id'] ?? ''),
            array_values(array_map(Chunk::fromArray(...), array_filter($result['chunks'] ?? [], \is_array(...)))),
            Usage::fromArray(\is_array($response['usage'] ?? null) ? $response['usage'] : []),
            (float) ($response['duration'] ?? 0),
            \is_array($result['ocr'] ?? null) ? $result['ocr'] : null,
            \is_string($response['studio_link'] ?? null) ? $response['studio_link'] : null,
            \is_string($response['pdf_url'] ?? null) ? $response['pdf_url'] : null,
        );
    }

    /** The whole document as Markdown, chunk after chunk. */
    public function getMarkdown(): string
    {
        return implode("\n\n", array_map(static fn (Chunk $chunk): string => $chunk->content, $this->chunks));
    }

    /** @return list<Block> every block, in reading order */
    public function getBlocks(): array
    {
        return array_merge(...array_map(static fn (Chunk $chunk): array => $chunk->blocks, $this->chunks ?: [new Chunk('', '', [])]));
    }

    /**
     * Every block, grouped by page number (1-indexed).
     *
     * @return array<int, list<Block>>
     */
    public function getPages(): array
    {
        $pages = [];
        foreach ($this->getBlocks() as $block) {
            $pages[$block->bbox->page][] = $block;
        }
        ksort($pages);

        return $pages;
    }

    /** The text read from the pages, leaving out what Reducto wrote itself (figure descriptions). */
    public function getText(): string
    {
        $read = array_filter($this->getBlocks(), static fn (Block $b): bool => !$b->type->isDescribed() && '' !== trim($b->content));

        return implode("\n\n", array_map(static fn (Block $b): string => $b->content, $read));
    }
}
