<?php

declare(strict_types=1);

namespace Survos\Ai\Reducto\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Ai\Reducto\Factory;
use Survos\Ai\Reducto\JobClient;
use Survos\Ai\Reducto\Result\BlockType;
use Survos\Ai\Reducto\Result\ParseResult;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Job\JobStateCase;
use Symfony\AI\Platform\Message\Content\Document;
use Symfony\AI\Platform\Message\Content\DocumentUrl;
use Symfony\AI\Platform\Message\Content\ImageUrl;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class PlatformTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    public function testParsesADocumentUrlIntoTypedBlocks(): void
    {
        $platform = Factory::createPlatform('key', $this->client([new JsonMockResponse(self::response())]));

        $result = $platform->invoke('r-1-mini', new DocumentUrl('https://example.org/tract.pdf'), [
            'formatting' => ['add_page_markers' => true, 'table_output_format' => 'html'],
            'settings' => ['return_ocr_data' => true],
        ])->asObject();

        self::assertInstanceOf(ParseResult::class, $result);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://platform.reducto.ai/parse', $this->requests[0]['url']);
        self::assertContains('Authorization: Bearer key', $this->requests[0]['options']['normalized_headers']['authorization']);
        self::assertEquals([
            'input' => 'https://example.org/tract.pdf',
            'formatting' => ['add_page_markers' => true, 'table_output_format' => 'html'],
            'settings' => ['model' => 'r-1-mini', 'return_ocr_data' => true],
        ], json_decode($this->requests[0]['options']['body'], true));

        self::assertSame('job-1', $result->jobId);
        self::assertSame(2, $result->usage->pages);
        self::assertSame("# The Tract\n\nIt begins.", $result->getText(), 'figure descriptions are not read text');
        self::assertSame([1, 2], array_keys($result->getPages()));
        $title = $result->getBlocks()[0];
        self::assertSame(BlockType::Title, $title->type);
        self::assertSame(0.98, $title->parseConfidence);
        self::assertSame(['x' => 250, 'y' => 200, 'width' => 500, 'height' => 100], $title->bbox->toPixels(1000, 2000));
        self::assertSame(BlockType::Other, $result->getBlocks()[3]->type);
        self::assertSame('Marginalia', $result->getBlocks()[3]->rawType);
    }

    public function testTakesAnImageUrlOrAPlainReference(): void
    {
        $platform = Factory::createPlatform('key', $this->client([new JsonMockResponse(self::response()), new JsonMockResponse(self::response())]));

        $platform->invoke('r-1', new ImageUrl('https://example.org/page.jpg'))->asObject();
        $platform->invoke('r-1', 'jobid://job-0')->asObject();

        self::assertSame('https://example.org/page.jpg', json_decode($this->requests[0]['options']['body'], true)['input']);
        self::assertSame('jobid://job-0', json_decode($this->requests[1]['options']['body'], true)['input']);
    }

    public function testUploadsALocalFileFirst(): void
    {
        $platform = Factory::createPlatform('key', $this->client([
            new JsonMockResponse(['file_id' => 'reducto://abc.pdf']),
            new JsonMockResponse(self::response()),
        ]));
        $path = tempnam(sys_get_temp_dir(), 'reducto').'.pdf';
        file_put_contents($path, '%PDF-1.5 test');

        try {
            $platform->invoke('r-1-mini', Document::fromFile($path))->asObject();
        } finally {
            unlink($path);
        }

        self::assertSame('https://platform.reducto.ai/upload', $this->requests[0]['url']);
        self::assertStringContainsString('multipart/form-data', implode("\n", $this->requests[0]['options']['headers']));
        self::assertSame('reducto://abc.pdf', json_decode($this->requests[1]['options']['body'], true)['input']);
    }

    public function testFollowsAResultTooLargeToInline(): void
    {
        $linked = self::response();
        $platform = Factory::createPlatform('key', $this->client([
            new JsonMockResponse(['job_id' => 'job-1', 'duration' => 1, 'usage' => ['num_pages' => 2], 'result' => ['type' => 'url', 'url' => 'https://results.example/job-1', 'result_id' => 'r']]),
            new JsonMockResponse($linked['result']),
        ]));

        $result = $platform->invoke('r-1-mini', 'https://example.org/big.pdf')->asObject(ParseResult::class);

        self::assertSame('https://results.example/job-1', $this->requests[1]['url']);
        self::assertCount(4, $result->getBlocks());
    }

    public function testQueuesAnAsyncParseAndFetchesItThroughTheJobClient(): void
    {
        $client = $this->client([
            new JsonMockResponse(['job_id' => 'job-9']),
            new JsonMockResponse(['status' => 'Pending', 'progress' => 0.5]),
            new JsonMockResponse(['status' => 'Completed', 'result' => self::response()]),
        ]);

        $handle = Factory::createPlatform('key', $client)->invoke('r-1', 'https://example.org/long.pdf', ['async' => true])->asJob();
        $jobs = Factory::createJobClient('key', $client);

        self::assertSame('https://platform.reducto.ai/parse_async', $this->requests[0]['url']);
        self::assertSame('job-9', $handle->getId());
        self::assertTrue($jobs->supports($handle));
        self::assertSame(JobStateCase::RUNNING, $jobs->getStatus($handle)->getCase());
        self::assertSame('https://platform.reducto.ai/job/job-9', $this->requests[1]['url']);
        self::assertInstanceOf(ParseResult::class, $jobs->getResult($handle)->getContent());
        self::assertSame(JobClient::DEFAULT_MAX_DURATION, $handle->getMaxDuration());
    }

    public function testReportsAFailedJob(): void
    {
        $jobs = Factory::createJobClient('key', $this->client([new JsonMockResponse(['status' => 'Failed', 'reason' => 'Unreadable file'])]));

        $status = $jobs->getStatus(JobClient::handle('job-3'));

        self::assertSame(JobStateCase::FAILED, $status->getCase());
        self::assertSame('Unreadable file', $status->getError());
    }

    public function testRejectsABadKey(): void
    {
        $platform = Factory::createPlatform('nope', $this->client([new JsonMockResponse(['detail' => 'Invalid API key'], ['http_code' => 401])]));

        $this->expectException(AuthenticationException::class);
        $platform->invoke('r-1-mini', 'https://example.org/a.pdf')->asObject();
    }

    /** @param list<JsonMockResponse> $responses */
    private function client(array $responses): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): JsonMockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? throw new \LogicException("Unexpected request $method $url");
        });
    }

    /** @return array<string, mixed> */
    private static function response(): array
    {
        $box = static fn (float $l, float $t, float $w, float $h, int $page): array => ['left' => $l, 'top' => $t, 'width' => $w, 'height' => $h, 'page' => $page, 'original_page' => $page];

        return [
            'job_id' => 'job-1',
            'duration' => 1.5,
            'usage' => ['num_pages' => 2, 'credits' => null],
            'studio_link' => 'https://studio.reducto.ai/job/job-1',
            'result' => ['type' => 'full', 'chunks' => [[
                'content' => "# The Tract\n\nA woodcut of a ship.\n\nIt begins.",
                'embed' => 'The Tract. It begins.',
                'enriched' => null,
                'blocks' => [
                    ['type' => 'Title', 'content' => '# The Tract', 'bbox' => $box(0.25, 0.1, 0.5, 0.05, 1), 'confidence' => 'high', 'granular_confidence' => ['parse_confidence' => 0.98]],
                    ['type' => 'Figure', 'content' => 'A woodcut of a ship.', 'bbox' => $box(0.1, 0.2, 0.8, 0.3, 1), 'confidence' => 'high'],
                    ['type' => 'Text', 'content' => 'It begins.', 'bbox' => $box(0.1, 0.1, 0.8, 0.6, 2), 'confidence' => 'low'],
                    ['type' => 'Marginalia', 'content' => '', 'bbox' => $box(0.9, 0.1, 0.05, 0.6, 2)],
                ],
            ]]],
        ];
    }
}
