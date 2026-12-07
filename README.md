Reducto Platform
================

A [Symfony AI](https://github.com/symfony/ai) platform bridge for [Reducto](https://reducto.ai) Parse:
PDFs and images read into Markdown and typed, located blocks (titles, paragraphs, tables, figures,
key-value fields), with word-level OCR on request.

It is built like the bridges in `symfony/ai` (`Factory`, `ModelCatalog`, `ModelClient`,
`ResultConverter`, and a `JobClient` for queued parses) so it can move there if the project wants it.

```bash
composer require survos/ai-reducto-platform
```

Quick start
-----------

```php
use Survos\Ai\Reducto\Factory;
use Symfony\AI\Platform\Message\Content\Document;
use Symfony\AI\Platform\Message\Content\DocumentUrl;

$platform = Factory::createPlatform($_ENV['REDUCTO_API_KEY']);

// A URL: public, presigned, reducto:// (an upload) or jobid:// (an earlier parse).
$result = $platform->invoke('r-1-mini', new DocumentUrl('https://example.org/report.pdf'))->asObject();

// A local file is uploaded first.
$result = $platform->invoke('r-1', Document::fromFile('tract.pdf'), [
    'formatting' => ['add_page_markers' => true, 'table_output_format' => 'html'],
    'settings' => ['return_ocr_data' => true, 'return_citations' => true],
])->asObject();

echo $result->getMarkdown();           // the whole document
echo $result->getText();               // only text read from the pages: no figure descriptions
foreach ($result->getPages() as $page => $blocks) {
    foreach ($blocks as $block) {
        // $block->type is a BlockType; $block->bbox is in 0–1 page fractions
        [$x, $y] = array_values($block->bbox->toPixels($width, $height));
    }
}
$result->usage->pages;                 // pages billed
$result->ocr['words'] ?? [];           // with settings.return_ocr_data
```

Images work the same way, with `ImageUrl` or `Image::fromFile()`.

Models
------

| Model | |
|---|---|
| `r-1` | the flagship |
| `r-1-mini` | high accuracy at lower cost |
| `r-1-latest`, `r-1-mini-latest` | newest checkpoints, before they reach the stable track |

Options
-------

The invocation options are Reducto's own request sections, passed through unchanged: `settings`,
`formatting`, `enhance`, `retrieval` and `spreadsheet` (see the
[API reference](https://docs.reducto.ai)). The bridge always sets `settings.model` from the model name.

Long documents: async
---------------------

With `async: true` the parse is queued and you get a job handle, which you can wait for or store and
pick up later:

```php
use Symfony\AI\Platform\Job\JobHandle;
use Symfony\AI\Platform\Job\JobRunner;

$handle = $platform->invoke('r-1', Document::fromFile('book.pdf'), ['async' => true])->asJob();

$result = (new JobRunner())->wait(Factory::createJobClient($_ENV['REDUCTO_API_KEY']), $handle)->asObject();

// or later, from storage:
$jobs = Factory::createJobClient($_ENV['REDUCTO_API_KEY']);
$jobs->getStatus(JobHandle::fromString($stored));   // queued, running, succeeded, failed
```

Results too large to inline come back from Reducto as a link; the bridge follows it, so you always get
the whole document.

Errors
------

HTTP errors use the platform's exceptions: `AuthenticationException` (401), `BadRequestException` (400),
`RateLimitExceededException` (429, with the retry delay) and `ServerException` (5xx).

Try it
------

```bash
REDUCTO_API_KEY=... php examples/parse.php tract.pdf r-1-mini
REDUCTO_API_KEY=... php examples/parse.php https://example.org/page.jpg r-1 --async
```

Not yet covered
---------------

Reducto's Extract, Split, Classify and Edit endpoints. The client is laid out so they can be added as
further models without breaking changes.
