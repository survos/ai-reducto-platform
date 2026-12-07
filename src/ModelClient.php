<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto;

use Symfony\AI\Platform\Exception\InvalidArgumentException;
use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Message\Content\File;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelClientInterface;
use Symfony\AI\Platform\Result\HttpStatusErrorHandlingTrait;
use Symfony\AI\Platform\Result\RawHttpResult;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Calls Reducto Parse. Options are Reducto's own request sections, passed through as given:
 * `settings`, `formatting`, `enhance`, `retrieval`, `spreadsheet`; the model always sets `settings.model`.
 * With `async: true` the job is queued at /parse_async and the result is a job handle ({@see JobClient}).
 */
final class ModelClient implements ModelClientInterface
{
    use HttpStatusErrorHandlingTrait;

    private const array SECTIONS = ['settings', 'formatting', 'enhance', 'retrieval', 'spreadsheet'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $baseUrl = Factory::BASE_URL,
    ) {
    }

    public function supports(Model $model): bool
    {
        return $model instanceof Reducto;
    }

    public function request(Model $model, array|string $payload, array $options = []): RawHttpResult
    {
        $body = ['input' => $this->input($payload)];
        foreach (self::SECTIONS as $section) {
            if (isset($options[$section])) {
                if (!\is_array($options[$section])) {
                    throw new InvalidArgumentException(\sprintf('The Reducto "%s" option must be an array, "%s" given.', $section, get_debug_type($options[$section])));
                }
                $body[$section] = $options[$section];
            }
        }
        $body['settings'] = ['model' => $model->getName()] + ($body['settings'] ?? []);

        $async = (bool) ($options['async'] ?? false);
        if ($async && \is_array($options['async'] ?? null)) {
            $body['async'] = $options['async'];
        }

        return new RawHttpResult($this->httpClient->request('POST', $this->baseUrl.($async ? '/parse_async' : '/parse'), [
            'auth_bearer' => $this->apiKey,
            'json' => $body,
            'timeout' => (float) ($options['timeout'] ?? 900),
        ]));
    }

    /**
     * @param array<string, mixed>|string $payload a URL string, or what {@see Contract\InputNormalizer} made
     */
    private function input(array|string $payload): string
    {
        if (\is_string($payload)) {
            return $payload;
        }

        return match ($payload['type'] ?? null) {
            'url' => (string) $payload['url'],
            'file' => $this->upload($payload['file']),
            default => throw new InvalidArgumentException('Reducto takes a DocumentUrl, ImageUrl, Document, Image or a URL string.'),
        };
    }

    /** Uploads a local file and returns its reducto:// reference. */
    private function upload(File $file): string
    {
        $path = $file->asPath();
        $part = null !== $path
            ? DataPart::fromPath($path, $file->getFilename(), $file->getFormat())
            : new DataPart($file->asBinary(), $file->getFilename() ?? 'document', $file->getFormat());
        $form = new FormDataPart(['file' => $part]);

        $response = $this->httpClient->request('POST', $this->baseUrl.'/upload', [
            'auth_bearer' => $this->apiKey,
            'headers' => $form->getPreparedHeaders()->toArray(),
            'body' => $form->bodyToIterable(),
        ]);
        $this->throwOnHttpError($response);
        $fileId = $response->toArray()['file_id'] ?? null;

        return \is_string($fileId) && '' !== $fileId ? $fileId : throw new RuntimeException('Reducto accepted the upload but returned no file_id.');
    }
}
