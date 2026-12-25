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
use Modules\Core\Interfaces\HTTP\ThemeKernel;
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
 * The cards follow the active theme's blog index idiom through
 * `ThemeModule::relatedArticles()`: cards with covers where the listing uses
 * them, a ruled list where it does not. A theme with no idiom of its own
 * returns null, and the provider falls back to a neutral ruled card grid with
 * a cover image, a meta line, the title, the excerpt and a read link. The
 * fallback sheet is inlined with the CSP nonce placeholder the middleware fills
 * per response; it reads the theme's own colour, font and spacing tokens when
 * they are present and keeps neutral fallbacks for a theme that defines none
 * of them. A current article with no tags, or one that shares no tag, renders
 * nothing.
 */
#[AsLayoutSlot(slot: LayoutSlot::ContentAfter, surface: PageSurface::ARTICLE, path: '/blog', priority: 50)]
final class BlogRelatedLayoutSlot implements LayoutSlotProvider
{
    public function render(LayoutSlotContext $context): string
    {
        $matched = [];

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

        $defaultMore = $labels->languageCode($locale) === $labels->languageCode('en_US')
            ? 'Read article'
            : 'Čítať článok';
        $moreLabel = LocalesServices::t('home.read_article', $defaultMore, $locale);
        $rendered = ThemeKernel::for($context->theme)->relatedArticles($related, $heading, $moreLabel, $locale);

        if (null !== $rendered) {
            return $rendered;
        }

        $base = BlogArticleHelper::blogPath($locale);
        $cards = '';

        foreach ($related as $article) {
            $href = $base . '/' . $article->slug;
            $metaBits = array_values(array_filter([
                '' !== $article->date ? FrontendLayout::e($article->date) : '',
                '' !== $article->category ? FrontendLayout::e($article->category) : '',
                '' !== $article->author ? FrontendLayout::e($article->author) : '',
            ], static fn (string $bit): bool => '' !== $bit));
            $meta = [] === $metaBits
                ? ''
                : '<p class="blog-related__meta">' . implode(' &middot; ', $metaBits) . '</p>';
            $cover = '' === $article->image
                ? ''
                : '<img class="blog-related__cover" src="' . FrontendLayout::e($article->image)
                    . '" alt="' . FrontendLayout::e($article->title)
                    . '" loading="lazy" decoding="async" width="720" height="360">';
            $cards .= '<article class="blog-related__card">'
                . $cover
                . $meta
                . '<h3 class="blog-related__card-title"><a href="' . FrontendLayout::e($href) . '">'
                . FrontendLayout::e($article->title) . '</a></h3>'
                . ('' === $article->excerpt
                    ? ''
                    : '<p class="blog-related__text">' . FrontendLayout::e($article->excerpt) . '</p>')
                . '<a class="blog-related__more" href="' . FrontendLayout::e($href) . '">'
                . FrontendLayout::e($moreLabel) . ' &rarr;</a>'
                . '</article>';
        }

        $section = '<section class="blog-related" aria-labelledby="blog-related-title">'
            . '<h2 class="blog-related__heading" id="blog-related-title">' . FrontendLayout::e($heading) . '</h2>'
            . '<div class="blog-related__grid">' . $cards . '</div>'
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
