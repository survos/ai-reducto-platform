<?php

declare(strict_types=1);

// Parse a local file or a URL with Reducto and print what came back.
//
//   REDUCTO_API_KEY=... php examples/parse.php <file-or-url> [model] [--async]

use Survos\Ai\Reducto\Factory;
use Survos\Ai\Reducto\Result\ParseResult;
use Symfony\AI\Platform\Job\JobRunner;
use Symfony\AI\Platform\Message\Content\Document;
use Symfony\AI\Platform\Message\Content\Image;

require __DIR__.'/../vendor/autoload.php';

$apiKey = getenv('REDUCTO_API_KEY') ?: exit("Set REDUCTO_API_KEY.\n");
$source = $argv[1] ?? exit("Usage: php examples/parse.php <file-or-url> [model] [--async]\n");
$model = $argv[2] ?? 'r-1-mini';
$async = in_array('--async', $argv, true);

$input = match (true) {
    1 === preg_match('#^(https?|reducto|jobid)://#', $source) => $source,
    str_ends_with(strtolower($source), '.pdf') => Document::fromFile($source),
    default => Image::fromFile($source),
};

$options = [
    'formatting' => ['add_page_markers' => true, 'table_output_format' => 'html'],
    'settings' => ['return_ocr_data' => true],
    'async' => $async,
];
$deferred = Factory::createPlatform($apiKey)->invoke($model, $input, $options);

$start = microtime(true);
if ($async) {
    $handle = $deferred->asJob();
    printf("queued %s, waiting...\n", $handle->getId());
    $result = (new JobRunner())->wait(Factory::createJobClient($apiKey), $handle)->asObject();
} else {
    $result = $deferred->asObject();
}
assert($result instanceof ParseResult);

printf("%s: %d pages, %d chunks, %d blocks, %.1fs (Reducto %.1fs)\n", $model, $result->usage->pages, count($result->chunks), count($result->getBlocks()), microtime(true) - $start, $result->duration);
foreach ($result->getPages() as $page => $blocks) {
    $types = array_count_values(array_map(static fn ($b): string => $b->type->value, $blocks));
    printf("  page %d: %s\n", $page, implode(', ', array_map(static fn ($t, $n) => "{$t}×{$n}", array_keys($types), $types)));
}
printf("OCR words: %d\n", count($result->ocr['words'] ?? []));
echo "\n", mb_substr($result->getText(), 0, 600), "\n";
