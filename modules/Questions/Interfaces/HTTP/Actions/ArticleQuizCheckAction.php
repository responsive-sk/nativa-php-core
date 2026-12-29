<?php

declare(strict_types = 1);

namespace Modules\Questions\Interfaces\HTTP\Actions;

use Modules\Blog\Interfaces\HTTP\Actions\BlogArticleAction;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;

/**
 * ArticleQuizCheckAction: POST /questions/quiz/{subjectType}/{subjectSlug}.
 *
 * Evaluates the submitted quiz choices against the stored quiz rows of the
 * article and locale. The action reads the rows that the operator synced into
 * questions.db and scores the posted option indexes; it writes nothing. The
 * result travels as the `quiz_result` request attribute into
 * `BlogArticleAction`, which re-renders the article page with the score and
 * the correct option per question.
 *
 * Refusals carry NO Location header, the same rule `QuestionSubmitAction`
 * follows: a refusal that also redirects leaves the machine on a 302 with the
 * refusal discarded. CSRF is enforced globally by `CsrfMiddleware`.
 *
 * Security posture:
 *  - Only an article subject is accepted; a page or unknown type answers 400.
 *  - The article must be published, in the request locale or the default
 *    locale fallback `BlogArticleAction` applies, or the answer is 404.
 *  - The article must be published, carry the `test` tag and have stored quiz
 *    rows, else 404.
 *  - Every text is escaped by the renderer; the form carries no answer key.
 */
#[Route(path: '/questions/quiz/{subjectType}/{subjectSlug}', method: 'POST', name: 'questions.quiz')]
final class ArticleQuizCheckAction
{
    /**
     * The Kernel injects the Router; the hand-off to `BlogArticleAction` needs
     * it to resolve the owner-edit link of the re-rendered article.
     */
    public function __construct(private readonly ?RouterInterface $router = null)
    {
    }

    public function handle(Request $request): Response
    {
        $subjectType = $request->routeParam('subjectType') ?? '';
        $subjectSlug = $request->routeParam('subjectSlug') ?? '';

        if (Question::SUBJECT_ARTICLE !== $subjectType) {
            return $this->refusal('Bad request', 'Only articles carry a quiz.', 400);
        }

        if ('' === $subjectSlug || 1 !== preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $subjectSlug)) {
            return $this->refusal('Bad request', 'Invalid subject slug.', 400);
        }

        $locale = $this->resolveLocale($subjectSlug, $this->locale($request));

        if (null === $locale) {
            return $this->refusal('Not found', 'There is nothing published at that address.', 404);
        }

        $questions = QuestionsServices::quizStorage()->questionsForDisplay($subjectSlug, $locale);

        if ([] === $questions) {
            return $this->refusal('Not found', 'This article has no quiz.', 404);
        }

        $rawChoices = $request->body('choice');
        $choices = \is_array($rawChoices) ? $rawChoices : [];
        $score = 0;
        $items = [];

        foreach ($questions as $ordinal => $question) {
            $chosen = self::chosenIndex($choices[$ordinal] ?? null, \count($question->options));
            $isCorrect = null !== $chosen && $question->isCorrect($chosen);

            if ($isCorrect) {
                $score++;
            }

            $items[] = [
                'prompt'    => $question->prompt,
                'chosen'    => null === $chosen ? null : ($question->options[$chosen] ?? ''),
                'correct'   => $question->correctOption(),
                'isCorrect' => $isCorrect,
            ];
        }

        $request->setAttribute('quiz_result', [
            'score' => $score,
            'total' => \count($questions),
            'items' => $items,
        ]);

        // Hand the request to the article action, the same hand-off
        // `QuestionSubmitAction::reRenderWithErrors()` makes, so there is one
        // rendering of an article. The destination reads routeParam('slug')
        // and the locale-stripped path.
        $request->setRouteParams(['slug' => $subjectSlug]);
        $request->setPathInfo('/blog/' . rawurlencode($subjectSlug));

        return (new BlogArticleAction($this->router))->handle($request);
    }

    /**
     * Resolve the article's locale the way `BlogArticleAction::resolveArticle()`
     * does: the request locale first, then the default locale fallback.
     */
    private function resolveLocale(string $slug, string $locale): ?string
    {
        $subjects = QuestionsServices::subjects();

        if ($subjects->isPublished(Question::SUBJECT_ARTICLE, $slug, $locale)) {
            return $locale;
        }

        $default = ContentLocaleServices::mapper()->defaultLocale();

        if ($default !== $locale && $subjects->isPublished(Question::SUBJECT_ARTICLE, $slug, $default)) {
            return $default;
        }

        return null;
    }

    /**
     * The canonical locale code the request carries.
     */
    private function locale(Request $request): string
    {
        $locale = $request->getAttribute('locale');

        return ContentLocaleServices::mapper()->code(\is_string($locale) ? $locale : '');
    }

    /**
     * A posted option index in range, or null for a missing or invalid choice.
     */
    private static function chosenIndex(mixed $value, int $optionCount): ?int
    {
        if (\is_int($value)) {
            $index = $value;
        } elseif (\is_string($value) && 1 === preg_match('/^\d+$/', $value)) {
            $index = (int) $value;
        } else {
            return null;
        }

        return $index >= 0 && $index < $optionCount ? $index : null;
    }

    /**
     * A bare refusal page with no Location header.
     */
    private function refusal(string $title, string $message, int $status): Response
    {
        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>' . $title . '</title></head>'
            . '<body><h1>' . $title . '</h1><p>' . $message . '</p></body></html>',
            $status,
        );
    }
}
