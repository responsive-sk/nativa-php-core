<?php

declare(strict_types = 1);

namespace Modules\Blog\Tests;

use Modules\Blog\Interfaces\HTTP\Actions\ArticleFormPayload;
use Modules\Core\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ArticleFormGuardTest — the hosting-WAF body guard, pinned.
 *
 * The panel forms and the public inline editor both post an article body that
 * routinely holds shell, SQL and server-config snippets. Hosting-level WAF
 * rules reject such a POST before PHP reads it, so the form guard encodes the
 * body into "body_b64" and ArticleFormPayload decodes it. These cases pin the
 * decode order and the no-JavaScript fallback; the script-side half is pinned
 * by the two substrings the guard must carry.
 *
 * Like every module test it drives the INSTALLED copy and skips when the
 * module is absent.
 */
final class ArticleFormGuardTest extends TestCase
{
    private const string MODULE = 'Blog';

    private bool $installed = false;

    protected function setUp(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/' . self::MODULE)) {
            $this->markTestSkipped(self::MODULE . ' is not installed — the article form guard is a Blog concern.');
        }

        $this->installed = true;
    }

    protected function tearDown(): void
    {
        if (!$this->installed) {
            return;
        }
    }

    #[Test]
    public function base64BodyWinsOverPlainBody(): void
    {
        $request = Request::create('POST', '/mark/articles/x/edit', [], [
            'body' => 'plain body',
            'body_b64' => base64_encode("FROM base\nRUN apt-get update\n"),
        ]);

        self::assertSame("FROM base\nRUN apt-get update\n", ArticleFormPayload::guardedBody($request));
    }

    #[Test]
    public function malformedBase64FallsBackToPlainBody(): void
    {
        $request = Request::create('POST', '/blog/x/inline', [], [
            'body' => 'plain body',
            'body_b64' => '***not base64***',
        ]);

        self::assertSame('plain body', ArticleFormPayload::guardedBody($request));
    }

    #[Test]
    public function missingBodyIsNull(): void
    {
        $request = Request::create('POST', '/blog/x/inline', [], ['locale' => 'sk_SK']);

        self::assertNull(ArticleFormPayload::guardedBody($request));
    }

    #[Test]
    public function guardScriptTargetsEveryBodyTextarea(): void
    {
        $script = (string) file_get_contents(
            APP_BASE_PATH . '/src/Modules/Blog/Interfaces/HTTP/assets/scripts/article-form-guard.js',
        );

        self::assertStringContainsString('textarea[name="body"]', $script);
        self::assertStringContainsString("encoded.name = 'body_b64'", $script);
    }
}
