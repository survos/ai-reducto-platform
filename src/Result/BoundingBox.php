<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Result;

/**
 * Where a block sits, as fractions (0–1) of its page's width and height, so it scales to any rendering.
 * Pages are 1-indexed, as Reducto reports them.
 */
final readonly class BoundingBox
{
    public function __construct(
        public float $left,
        public float $top,
        public float $width,
        public float $height,
        public int $page,
        public ?int $originalPage = null,
    ) {
    }

    /** @param array<string, mixed> $box */
    public static function fromArray(array $box): self
    {
        return new self(
            (float) ($box['left'] ?? 0),
            (float) ($box['top'] ?? 0),
            (float) ($box['width'] ?? 0),
            (float) ($box['height'] ?? 0),
            (int) ($box['page'] ?? 1),
            isset($box['original_page']) ? (int) $box['original_page'] : null,
        );
    }

    /**
     * The box in pixels of a page rendered at the given size.
     *
     * @return array{x: int, y: int, width: int, height: int}
     */
    public function toPixels(int $pageWidth, int $pageHeight): array
    {
        return [
            'x' => (int) round($this->left * $pageWidth),
            'y' => (int) round($this->top * $pageHeight),
            'width' => (int) round($this->width * $pageWidth),
            'height' => (int) round($this->height * $pageHeight),
        ];
    }
}
