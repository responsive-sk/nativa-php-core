#!/usr/bin/env node
/**
 * generate-comments-css.mjs — the comment section, one copy per theme.
 *
 * `CommentSection` (the Comments module) builds every class from the ACTIVE
 * THEME'S PREFIX, so `comments.css` has to exist under each prefix: a theme
 * without one renders the thread as unstyled text under its own article.
 * The rules come from the starter; the palette and the tail are per theme.
 * The shared half lives in `theme-css.mjs`, which the form and questions
 * generators use too.
 *
 * Usage:
 *
 *   node bin/generate/generate-comments-css.mjs           # write every copy
 *   node bin/generate/generate-comments-css.mjs --check   # exit 1 on drift
 *
 * Only the themes that inline a critical sheet are listed. Boson, Erik,
 * Griffe, Jednotka and Magazine ship their comment rules in their own
 * bundles and are not touched here.
 */
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { generate } from './theme-css.mjs';

const SCRIPT = 'bin/generate/generate-comments-css.mjs';
const SOURCE = 'Frontend/packages/starter/src/comments.css';

const THEMES = [
    {
        name: 'iskra',
        prefix: 'is-',
        target: 'modules/Themes/Iskra/assets/critical/iskra-comments.css',
        palette: [
            '  --comments-ink: var(--is-ink);',
            '  --comments-muted: var(--is-muted);',
            '  --comments-border: var(--is-line);',
            '  --comments-surface: var(--is-surface);',
            '  --comments-accent: var(--is-accent);',
            '  --comments-accent-bg: var(--is-accent);',
            '  --comments-accent-hover: var(--is-ink);',
            '  --comments-error-bg: rgba(239, 68, 68, 0.12);',
            '  --comments-error-ink: var(--is-ink);',
            '  --comments-accent-ink: var(--is-accent-ink);',
            '  --comments-radius: 0.5rem;',
            '  --comments-width: 720px;',
            '  --comments-form-width: 520px;',
        ],
        tail: [],
    },
    {
        name: 'nativa',
        prefix: 'na-',
        target: 'modules/Themes/Nativa/assets/critical/nativa-comments.css',
        palette: [
            '  --comments-ink: var(--na-ink);',
            '  --comments-muted: var(--na-muted);',
            '  --comments-border: var(--na-line);',
            '  --comments-surface: var(--na-surface);',
            '  --comments-accent: var(--na-accent);',
            '  --comments-accent-bg: var(--na-accent);',
            '  --comments-accent-hover: var(--na-ink);',
            '  --comments-error-bg: rgba(239, 68, 68, 0.12);',
            '  --comments-error-ink: var(--na-ink);',
            '  --comments-accent-ink: var(--na-accent-ink);',
            '  --comments-radius: var(--na-radius);',
            '  --comments-width: 720px;',
            '  --comments-form-width: 520px;',
        ],
        tail: [],
    },
];

generate({
    asset: 'generate-comments-css',
    script: SCRIPT,
    source: SOURCE,
    firstRule: '.st-comments {',
    themes: THEMES,
    check: process.argv.includes('--check'),
    root: resolve(dirname(fileURLToPath(import.meta.url)), '..', '..'),
});
