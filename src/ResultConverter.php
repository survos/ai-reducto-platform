<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto;

use Survos\Ai\Reducto\Result\ParseResult;
use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\Result\HttpStatusErrorHandlingTrait;
use Symfony\AI\Platform\Result\JobResult;
use Symfony\AI\Platform\Result\ObjectResult;
use Symfony\AI\Platform\Result\RawResultInterface;
use Symfony\AI\Platform\ResultConverterInterface;
use Symfony\AI\Platform\TokenUsage\TokenUsageExtractorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A synchronous parse becomes an {@see ObjectResult} holding a {@see ParseResult}; a queued one (async) a
 * {@see JobResult} whose handle {@see JobClient} polls. A result too large to inline comes back as a link,
 * which is followed here so the caller always gets the whole document.
 */
final class ResultConverter implements ResultConverterInterface
{
    use HttpStatusErrorHandlingTrait;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function supports(Model $model): bool
    {
        return $model instanceof Reducto;
    }

    public function convert(RawResultInterface $result, array $options = []): ObjectResult|JobResult
    {
        $this->throwOnHttpError($result->getObject());
        $data = $result->getData();

        if (!isset($data['result']) && \is_string($data['job_id'] ?? null) && '' !== $data['job_id']) {
            return new JobResult(JobClient::handle($data['job_id']));
        }

        return new ObjectResult($this->parseResult($data));
    }

    public function getTokenUsageExtractor(): ?TokenUsageExtractorInterface
    {
        return null;
    }

    /**
     * @param array<string, mixed> $data a ParseResponse
     */
    public function parseResult(array $data): ParseResult
    {
        if (!\is_array($data['result'] ?? null)) {
            throw new RuntimeException('The Reducto response contains no parse result.');
        }
        if ('url' === ($data['result']['type'] ?? null)) {
            $data['result'] = $this->httpClient->request('GET', (string) $data['result']['url'], ['timeout' => 300])->toArray();
        }

        return ParseResult::fromArray($data);
    }
}
