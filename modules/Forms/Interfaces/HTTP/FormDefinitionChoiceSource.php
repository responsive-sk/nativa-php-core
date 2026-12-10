<?php

declare(strict_types = 1);

namespace Modules\Forms\Interfaces\HTTP;

use Modules\Cardboard\Domain\Contracts\FieldChoices;
use Modules\Cardboard\Infrastructure\Attributes\AsFieldChoices;
use Modules\Forms\Application\FormsServices;

/**
 * FormDefinitionChoiceSource — the forms an editor may embed on a page.
 *
 * The list is the definitions of the page's own locale, drafts included: a
 * page is often prepared with its form, and hiding a draft here would make the
 * two edits impossible to do in one sitting. The label carries the state, so a
 * draft is visible as one.
 */
#[AsFieldChoices]
final readonly class FormDefinitionChoiceSource implements FieldChoices
{
    public function field(): string
    {
        return 'form';
    }

    public function choices(string $locale): array
    {
        $choices = [];

        foreach (FormsServices::forms()->listForLocale($locale) as $form) {
            $label = $form->title . ' (' . $form->slug . ')';

            if (!$form->published) {
                $label .= ' (draft)';
            }

            $choices[] = ['value' => $form->slug, 'label' => $label];
        }

        return $choices;
    }
}
