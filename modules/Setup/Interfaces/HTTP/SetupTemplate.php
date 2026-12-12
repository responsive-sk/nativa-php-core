<?php

declare(strict_types = 1);

namespace Modules\Setup\Interfaces\HTTP;

use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Middleware\CsrfMiddleware;
use Modules\Database\Infrastructure\Persistence\Driver;

/**
 * SetupTemplate — the two steps, rendered inside the site's own shell.
 *
 * `FrontendLayout` with `noindex: true`, because a wizard is not a page of the
 * site and must never be indexed, and no navigation of its own: the site's
 * header and footer stay, the wizard adds one form.
 *
 * Nothing here echoes a password. A failed submission re-renders the fields it
 * can keep, and the password input is always empty, so the HTML of a refusal
 * cannot be the place a credential leaks.
 */
final class SetupTemplate
{
    /**
     * @param array<string, string> $values what the form should keep
     * @param list<string>          $errors
     */
    public static function engineStep(array $values = [], array $errors = []): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $engine = $values['engine'] ?? Driver::Sqlite->value;

        $options = '';

        foreach ([Driver::Sqlite, Driver::Pgsql, Driver::MariaDb] as $driver) {
            $options .= '<option value="' . $e($driver->value) . '"'
                . ($engine === $driver->value ? ' selected' : '') . '>'
                . $e($driver->value) . '</option>';
        }

        return self::page(
            'Set up this site',
            '<p class="setup-lead">Choose where this site keeps its data. '
            . 'SQLite needs nothing; a server needs its connection string.</p>'
            . self::errors($errors)
            . '<form method="post" action="/setup/engine" class="setup-form">'
            . CsrfMiddleware::field()
            . '<div class="setup-field"><label for="engine">Engine</label>'
            . '<select id="engine" name="engine">' . $options . '</select></div>'
            . '<div class="setup-field"><label for="dsn">DSN (server engines only)</label>'
            . '<input type="text" id="dsn" name="dsn" value="' . $e($values['dsn'] ?? '')
            . '" placeholder="host=127.0.0.1;port=5432;dbname=nativa"></div>'
            . '<div class="setup-field"><label for="prefix">Prefix (server engines only)</label>'
            . '<input type="text" id="prefix" name="prefix" value="' . $e($values['prefix'] ?? '')
            . '" placeholder="nativa"></div>'
            . '<button type="submit">Continue</button>'
            . '</form>',
        );
    }

    /**
     * @param array<string, string> $values
     * @param list<string>          $errors
     */
    public static function accountStep(string $engine, array $values = [], array $errors = []): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $field = static function (string $name, string $label, string $type, array $values) use ($e): string {
            $value = 'password' === $type ? '' : $e($values[$name] ?? '');

            return '<div class="setup-field"><label for="' . $e($name) . '">' . $e($label) . '</label>'
                . '<input type="' . $e($type) . '" id="' . $e($name) . '" name="' . $e($name) . '"'
                . ' value="' . $value . '"' . ('password' === $type ? ' autocomplete="new-password"' : '') . '></div>';
        };

        return self::page(
            'Claim this site',
            '<p class="setup-lead">The engine is set to <code>' . $e($engine) . '</code>. '
            . 'One account, one identity, and the wizard closes.</p>'
            . self::errors($errors)
            . '<form method="post" action="/setup/account" class="setup-form">'
            . CsrfMiddleware::field()
            . $field('site_name', 'Site name', 'text', $values)
            . $field('site_description', 'Site description', 'text', $values)
            . $field('timezone', 'Timezone', 'text', $values)
            . $field('locale', 'Locale (ll_CC)', 'text', $values)
            . $field('admin_email', 'Admin e-mail', 'email', $values)
            . $field('mail_from', 'Mail from', 'email', $values)
            . $field('name', 'Your name', 'text', $values)
            . $field('email', 'Sign-in e-mail', 'email', $values)
            . $field('password', 'Password', 'password', $values)
            . '<button type="submit">Create the account</button>'
            . '</form>',
        );
    }

    public static function notFound(): string
    {
        return self::page('Not found', '<p>This page is not available.</p>');
    }

    /**
     * @param list<string> $errors
     */
    private static function errors(array $errors): string
    {
        if ([] === $errors) {
            return '';
        }

        $html = '<ul class="setup-errors">';

        foreach ($errors as $error) {
            $html .= '<li>' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</li>';
        }

        return $html . '</ul>';
    }

    private static function page(string $title, string $content): string
    {
        return FrontendLayout::render(
            $title,
            '<main class="setup"><h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
            . $content . '</main>',
            description: 'First-run setup.',
            currentPath: '/setup',
            noindex: true,
        );
    }
}
