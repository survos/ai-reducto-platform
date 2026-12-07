<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

/** One located piece of a parsed page: a title, paragraph, table, figure and so on. */
final readonly class Block
{
    /**
     * @param 'high'|'low'|null    $confidence      Reducto's coarse rating, from OCR and table structure
     * @param float|null           $parseConfidence the numeric parse confidence (0–1), when Reducto reports one
     * @param array<string, mixed> $raw             the block as Reducto sent it
     */
    public function __construct(
        public BlockType $type,
        public string $rawType,
        public string $content,
        public BoundingBox $bbox,
        public ?string $confidence = null,
        public ?float $parseConfidence = null,
        public ?string $imageUrl = null,
        public array $raw = [],
    ) {
    }

    /** @param array<string, mixed> $block */
    public static function fromArray(array $block): self
    {
        $rawType = (string) ($block['type'] ?? 'Text');
        $parse = $block['granular_confidence']['parse_confidence'] ?? null;

        return new self(
            BlockType::tryFrom($rawType) ?? BlockType::Other,
            $rawType,
            (string) ($block['content'] ?? ''),
            BoundingBox::fromArray(\is_array($block['bbox'] ?? null) ? $block['bbox'] : []),
            \is_string($block['confidence'] ?? null) ? $block['confidence'] : null,
            is_numeric($parse) ? (float) $parse : null,
            \is_string($block['image_url'] ?? null) ? $block['image_url'] : null,
            $block,
        );
    }
}
