<?php

declare(strict_types = 1);

namespace Modules\Questions\Interfaces\HTTP;

use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Middleware\CsrfMiddleware;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Domain\Entities\QuizQuestion;

/**
 * QuizBlockRenderer: renders the article self-check quiz block.
 *
 * The quiz rides the questions block: it renders inside its own section for an
 * article whose front matter tags include `test`, and renders nothing for a
 * page, an untagged article, or an article whose text yields fewer than three
 * questions. Every class comes from the ACTIVE THEME'S PREFIX and from the
 * existing questions block classes, so no stylesheet changes.
 *
 * Security posture:
 *  - CSRF token via CsrfMiddleware::field() (enforced globally on POST).
 *  - Prompt, options and feedback render as ESCAPED plain text.
 *  - The form carries option indexes only; the correct index is never written
 *    before the submit.
 */
final class QuizBlockRenderer
{
    /**
     * Render the quiz section, or '' when the article has no quiz.
     *
     * @param array<mixed> $result the `quiz_result` request attribute
     */
    public static function render(
        string $slug,
        string $locale,
        string $prefix,
        array $result = [],
    ): string {
        $generator = QuestionsServices::quizGenerator();
        $questions = $generator->forArticle($slug, $locale);

        if (!$generator->isQuiz($questions)) {
            return '';
        }

        return '<section id="article-quiz" class="' . $prefix . '-questions">'
            . self::heading($prefix)
            . self::result($result, $prefix)
            . self::form($slug, $locale, $questions, $prefix)
            . '</section>';
    }

    private static function heading(string $prefix): string
    {
        return '<h2 class="' . $prefix . '-questions__title">Check what you learned</h2>'
            . '<p class="' . $prefix . '-questions__hint">Answer the questions to check what you remember from this article.</p>';
    }

    /**
     * The score and per-question feedback after a submit.
     *
     * @param array<mixed> $result
     */
    private static function result(array $result, string $prefix): string
    {
        $score = is_int($result['score'] ?? null) ? $result['score'] : null;
        $total = is_int($result['total'] ?? null) ? $result['total'] : null;
        $items = is_array($result['items'] ?? null) ? $result['items'] : [];

        if (null === $score || null === $total || [] === $items) {
            return '';
        }

        $html = '<p class="' . $prefix . '-questions__sent" role="status">Score: '
            . $score . ' of ' . $total . ' correct.</p>';

        $rows = '';

        foreach ($items as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $prompt = self::text($item['prompt'] ?? '');
            $chosen = self::text($item['chosen'] ?? null);
            $correct = self::text($item['correct'] ?? '');
            $isCorrect = true === ($item['isCorrect'] ?? false);
            $status = $isCorrect ? 'Correct' : 'Not correct';
            $given = '' === $chosen ? 'No answer' : $chosen;

            $rows .= '<li class="' . $prefix . '-questions__item">'
                . '<p class="' . $prefix . '-questions__body">' . FrontendLayout::e($prompt) . '</p>'
                . '<p class="' . $prefix . '-questions__answer">' . $status
                . '. Your answer: ' . FrontendLayout::e($given)
                . '. Correct answer: ' . FrontendLayout::e($correct) . '.</p>'
                . '</li>';
        }

        return $html . '<ul class="' . $prefix . '-questions__list">' . $rows . '</ul>';
    }

    /**
     * @param list<QuizQuestion> $questions
     */
    private static function form(string $slug, string $locale, array $questions, string $prefix): string
    {
        $csrf = CsrfMiddleware::field();
        $action = ContentLocaleServices::mapper()->urlPrefix($locale)
            . '/questions/quiz/' . Question::SUBJECT_ARTICLE . '/' . rawurlencode($slug);

        $items = '';

        foreach ($questions as $ordinal => $question) {
            $items .= '<li class="' . $prefix . '-questions__item">'
                . '<p class="' . $prefix . '-questions__body">' . ($ordinal + 1) . '. '
                . FrontendLayout::e($question->prompt) . '</p>';

            foreach ($question->options as $index => $option) {
                $id = $prefix . '-quiz-' . $ordinal . '-' . $index;

                $items .= '<label class="' . $prefix . '-questions__label" for="'
                    . FrontendLayout::e($id) . '">'
                    . '<input type="radio" id="' . FrontendLayout::e($id)
                    . '" name="choice[' . $ordinal . ']" value="' . $index . '"> '
                    . FrontendLayout::e($option)
                    . '</label>';
            }

            $items .= '</li>';
        }

        return '<form class="' . $prefix . '-questions__form" method="post" action="'
            . FrontendLayout::e($action) . '">'
            . $csrf
            . '<ol class="' . $prefix . '-questions__list">' . $items . '</ol>'
            . '<button class="' . $prefix . '-questions__button" type="submit">Check answers</button>'
            . '</form>';
    }

    private static function text(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
