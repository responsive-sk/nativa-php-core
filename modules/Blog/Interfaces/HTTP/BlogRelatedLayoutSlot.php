<?php

declare(strict_types = 1);

namespace Modules\Blog\Interfaces\HTTP;

use Modules\Blog\Application\BlogServices;
use Modules\Blog\Application\Services\BlogArticleHelper;
use Modules\Blog\Domain\Entities\Article;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Application\Services\View\InlineCss;
use Modules\Core\Domain\Contracts\LayoutSlotProvider;
use Modules\Core\Domain\LayoutSlot;
use Modules\Core\Domain\PageSurface;
use Modules\Core\Infrastructure\Attributes\AsLayoutSlot;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\LayoutSlotContext;
use Modules\Locales\Interfaces\HTTP\LocalesServices;

/**
 * BlogRelatedLayoutSlot: related articles fill the article's content-after slot.
 *
 * The first real consumer of the public shell's layout slots. Blog owns the
 * article corpus and its tag relation (`BlogArticleHelper::related()`), so the
 * module renders up to three articles that share a tag with the current one
 * after the article content. Discovery finds this file by its name and its
 * attribute, so no kernel or theme file names it.
 *
 * The `surface` and `path` filters narrow discovery to article pages under
 * `/blog`; the render also requires exactly one slug segment, so a listing or
 * any other path returns an empty string. The locale is the active locale the
 * article action set, which keeps the links in the article's own language.
 *
 * The block is theme-neutral: its sheet is inlined with the CSP nonce
 * placeholder the middleware fills per response, and the markup uses inherited
 * colour and a neutral line so no theme needs a rule. A current article with
 * no tags, or one that shares no tag, renders nothing.
 */
#[AsLayoutSlot(slot: LayoutSlot::ContentAfter, surface: PageSurface::ARTICLE, path: '/blog', priority: 50)]
final class BlogRelatedLayoutSlot implements LayoutSlotProvider
{
    public function render(LayoutSlotContext $context): string
    {
        if (1 !== preg_match('#^/blog/([a-z0-9][a-z0-9_-]*)$#i', $context->currentPath, $matched)) {
            return '';
        }

        $slug = $matched[1];
        $locale = LocalesServices::locale()->current()->code();
        $articles = BlogServices::articles()->all($locale);
        $current = self::find($articles, $slug);

        if (null === $current || [] === $current->tags) {
            return '';
        }

        $related = BlogArticleHelper::related($slug, $current->tags, $articles);

        if ([] === $related) {
            return '';
        }

        $labels = ContentLocaleServices::mapper();
        $default = $labels->languageCode($locale) === $labels->languageCode('en_US')
            ? 'Related articles'
            : 'Súvisiace články';
        $heading = LocalesServices::t('blog.related_title', $default, $locale);

        $items = '';

        foreach ($related as $article) {
            $href = BlogArticleHelper::blogPath($locale) . '/' . $article->slug;
            $items .= '<li class="blog-related__item">'
                . '<a class="blog-related__link" href="' . FrontendLayout::e($href) . '">'
                . FrontendLayout::e($article->title) . '</a>'
                . ('' === $article->date
                    ? ''
                    : '<time class="blog-related__date" datetime="' . FrontendLayout::e($article->date) . '">'
                        . FrontendLayout::e($article->date) . '</time>')
                . '</li>';
        }

        $section = '<section class="blog-related" aria-labelledby="blog-related-title">'
            . '<h2 class="blog-related__title" id="blog-related-title">' . FrontendLayout::e($heading) . '</h2>'
            . '<ul class="blog-related__list">' . $items . '</ul>'
            . '</section>';

        $css = InlineCss::file('Modules/Blog/Interfaces/HTTP/assets/styles/related.css');

        if ('' === $css) {
            return $section;
        }

        return '<style nonce="__CSP_NONCE_PLACEHOLDER__">' . "\n" . $css
            . (str_ends_with($css, "\n") ? '' : "\n")
            . '</style>' . "\n" . $section;
    }

    /**
     * @param list<Article> $articles
     */
    private static function find(array $articles, string $slug): ?Article
    {
        foreach ($articles as $article) {
            if ($article->slug === $slug) {
                return $article;
            }
        }

        return null;
    }
}
