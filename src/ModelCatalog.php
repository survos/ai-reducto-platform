<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto;

use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\ModelCatalog\AbstractModelCatalog;

final class ModelCatalog extends AbstractModelCatalog
{
    /**
     * @param array<string, array{class: string, capabilities: list<Capability>}> $additionalModels
     */
    public function __construct(array $additionalModels = [])
    {
        $capabilities = [Capability::INPUT_PDF, Capability::INPUT_IMAGE, Capability::OUTPUT_TEXT, Capability::OUTPUT_STRUCTURED];
        $defaultModels = [];
        // r-1: the flagship. r-1-mini: high accuracy at lower cost. *-latest: newest checkpoints before they reach the stable track.
        foreach (['r-1', 'r-1-mini', 'r-1-latest', 'r-1-mini-latest'] as $name) {
            $defaultModels[$name] = ['class' => Reducto::class, 'capabilities' => $capabilities];
        }

        $this->models = array_merge($defaultModels, $additionalModels);
    }
}
