<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Contract;

use Survos\Ai\Reducto\Reducto;
use Symfony\AI\Platform\Contract;
use Symfony\AI\Platform\Message\Content\DocumentUrl;
use Symfony\AI\Platform\Message\Content\File;
use Symfony\AI\Platform\Message\Content\ImageUrl;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Turns the input of {@see \Symfony\AI\Platform\PlatformInterface::invoke()} into Reducto's: a DocumentUrl or
 * ImageUrl goes by reference; a local file (Document, Image) is kept for the model client to upload first,
 * since Parse only reads documents by reference. A plain string (an http(s)://, reducto:// or jobid:// URL)
 * reaches the model client untouched.
 */
final class InputNormalizer implements NormalizerInterface
{
    /**
     * @return array{type: 'url', url: string}|array{type: 'file', file: File}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        return $data instanceof File
            ? ['type' => 'file', 'file' => $data]
            : ['type' => 'url', 'url' => $data->getUrl()];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return ($context[Contract::CONTEXT_MODEL] ?? null) instanceof Reducto
            && ($data instanceof DocumentUrl || $data instanceof ImageUrl || $data instanceof File);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [DocumentUrl::class => false, ImageUrl::class => false, File::class => false];
    }
}
