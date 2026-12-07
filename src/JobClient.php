<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto;

use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Job\JobClientInterface;
use Symfony\AI\Platform\Job\JobHandle;
use Symfony\AI\Platform\Job\JobStateCase;
use Symfony\AI\Platform\Job\JobStatus;
use Symfony\AI\Platform\Result\HttpStatusErrorHandlingTrait;
use Symfony\AI\Platform\Result\ObjectResult;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Follows a parse queued with `async: true` at /job/{id}, so a {@see \Symfony\AI\Platform\Job\JobRunner}
 * can wait for it or the handle can be stored and picked up later.
 */
final class JobClient implements JobClientInterface
{
    use HttpStatusErrorHandlingTrait;

    /** Stated on every handle this bridge hands out, so a client does not pick up another provider's job. */
    public const string KIND = 'reducto_parse';

    /** A long PDF can take several minutes; Reducto's own examples allow 900 seconds. */
    public const int DEFAULT_MAX_DURATION = 900;

    public const float DEFAULT_POLL_INTERVAL = 2.0;

    private const array STATES = [
        'Pending' => JobStateCase::RUNNING,
        'Idle' => JobStateCase::QUEUED,
        'Completed' => JobStateCase::SUCCEEDED,
        'Failed' => JobStateCase::FAILED,
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $baseUrl = Factory::BASE_URL,
        private readonly ?ResultConverter $converter = null,
    ) {
    }

    public static function handle(string $jobId): JobHandle
    {
        return new JobHandle($jobId, ['kind' => self::KIND], 'reducto', self::DEFAULT_MAX_DURATION, self::DEFAULT_POLL_INTERVAL);
    }

    public function supports(JobHandle $handle): bool
    {
        return self::KIND === $handle->get('kind');
    }

    public function getStatus(JobHandle $handle): JobStatus
    {
        return self::toStatus($this->fetch($handle));
    }

    public function getResult(JobHandle $handle): ObjectResult
    {
        $data = $this->fetch($handle);
        $status = self::toStatus($data);
        if (JobStateCase::SUCCEEDED !== $status->getCase() || !\is_array($data['result'] ?? null)) {
            throw new RuntimeException(\sprintf('The Reducto job "%s" has no result to fetch, its status is "%s".%s', $handle->getId(), $status->getRaw(), null !== $status->getError() ? ' '.$status->getError() : ''));
        }

        return new ObjectResult(($this->converter ?? new ResultConverter($this->httpClient))->parseResult($data['result']));
    }

    /** @return array<string, mixed> */
    private function fetch(JobHandle $handle): array
    {
        $response = $this->httpClient->request('GET', \sprintf('%s/job/%s', $this->baseUrl, rawurlencode($handle->getId())), [
            'auth_bearer' => $this->apiKey,
        ]);
        $this->throwOnHttpError($response);

        return $response->toArray();
    }

    /** @param array<string, mixed> $data */
    private static function toStatus(array $data): JobStatus
    {
        $raw = (string) ($data['status'] ?? 'unknown');
        $error = $data['error']['message'] ?? $data['reason'] ?? null;

        return new JobStatus(self::STATES[$raw] ?? JobStateCase::UNKNOWN, $raw, \is_string($error) ? $error : null);
    }
}
