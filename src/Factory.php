<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto;

use Survos\Ai\Reducto\Contract\InputNormalizer;
use Symfony\AI\Platform\Contract;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\ModelRouter\CatalogBasedModelRouter;
use Symfony\AI\Platform\ModelRouterInterface;
use Symfony\AI\Platform\Platform;
use Symfony\AI\Platform\Provider;
use Symfony\AI\Platform\ProviderInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class Factory
{
    public const string BASE_URL = 'https://platform.reducto.ai';

    /**
     * @param non-empty-string $name
     */
    public static function createProvider(
        #[\SensitiveParameter] string $apiKey,
        ?HttpClientInterface $httpClient = null,
        ModelCatalogInterface $modelCatalog = new ModelCatalog(),
        ?Contract $contract = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        string $name = 'reducto',
        string $baseUrl = self::BASE_URL,
    ): ProviderInterface {
        $httpClient ??= HttpClient::create();

        return new Provider(
            $name,
            [new ModelClient($httpClient, $apiKey, $baseUrl)],
            [new ResultConverter($httpClient)],
            $modelCatalog,
            $contract ?? Contract::create([new InputNormalizer()]),
            $eventDispatcher,
        );
    }

    /**
     * @param non-empty-string $name
     */
    public static function createPlatform(
        #[\SensitiveParameter] string $apiKey,
        ?HttpClientInterface $httpClient = null,
        ModelCatalogInterface $modelCatalog = new ModelCatalog(),
        ?Contract $contract = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        string $name = 'reducto',
        ?ModelRouterInterface $modelRouter = null,
        string $baseUrl = self::BASE_URL,
    ): Platform {
        return new Platform(
            [self::createProvider($apiKey, $httpClient, $modelCatalog, $contract, $eventDispatcher, $name, $baseUrl)],
            $modelRouter ?? new CatalogBasedModelRouter(),
            $eventDispatcher,
        );
    }

    /** Follows parses queued with `async: true`. */
    public static function createJobClient(
        #[\SensitiveParameter] string $apiKey,
        ?HttpClientInterface $httpClient = null,
        string $baseUrl = self::BASE_URL,
    ): JobClient {
        $httpClient ??= HttpClient::create();

        return new JobClient($httpClient, $apiKey, $baseUrl, new ResultConverter($httpClient));
    }
}
