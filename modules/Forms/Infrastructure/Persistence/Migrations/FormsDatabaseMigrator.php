<?php

declare(strict_types = 1);

namespace Modules\Forms\Infrastructure\Persistence\Migrations;

use Modules\Core\Infrastructure\Attributes\AsMigrator;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\CLI\MigratorInterface;
use Modules\Database\Contracts\ConnectionInterface;
use Modules\Database\Infrastructure\Persistence\PdoConnection;
use Modules\Database\Infrastructure\Persistence\SqlDialect;
use Modules\Forms\Domain\Model\FormSchema;
use Modules\Forms\Infrastructure\Persistence\Statement;

/**
 * Forms Database Migrator — creates the forms.db schema.
 *
 * Two tables:
 *
 *  - `forms` — one definition per `(slug, locale)`. The unique index is over
 *    the PAIR: the same reader-facing name exists once per language.
 *  - `form_submissions` — one row per accepted submission, carrying the
 *    definition id so a rename keeps its answers attached and a delete takes
 *    them with it.
 *
 * `published` is the only flag, and it is the page front matter's own word for
 * the same idea. Submission state is `status` with two named values, not a
 * second boolean, per `docs/boolean-vocabulary.md`.
 *
 * SQLite foreign keys are enabled on the connection, but this module does not
 * rely on `ON DELETE CASCADE` for the destructive path: the repository deletes
 * submissions and the definition inside one transaction, so the behaviour is
 * the same on a connection with foreign keys off (a plain `sqlite3` shell, a
 * test that builds its own PDO).
 *
 * Every statement is idempotent, so re-running never fails or duplicates.
 *
 * The one definition this migrator writes is the contact form a page names in
 * its front matter (`form: contact`). It is a DEPLOYMENT seed, not demo data:
 * a fresh site would otherwise publish a contact page with no box on it, and an
 * update would have to import the definition by hand. It is inserted only when
 * that `(slug, locale)` pair is missing, so an operator's edit survives; a
 * deleted definition comes back, because the page without a box is the failure
 * this seed exists to prevent.
 */
#[AsMigrator(module: 'forms', table: 'forms')]
final readonly class FormsDatabaseMigrator implements MigratorInterface
{
    private ConnectionInterface $connection;

    private SqlDialect $dialect;

    private string $timestamp;

    public function __construct(private \PDO $pdo)
    {
        $this->connection = new PdoConnection($pdo, 'forms');
        $this->dialect = SqlDialect::forPdo($pdo);
        $this->timestamp = $this->dialect->timestampType();
    }

    public function run(CliOutput $output): void
    {
        $output->writeln('<info>Migrating forms.db...</info>');

        $this->createFormsTable();
        $rebuilt = $this->upgradeSubmissionsTable();
        $this->createIndexes();
        $seeded = $this->seedDeploymentForms();

        $output->writeln('<info>  ✓ Created table: forms</info>');

        if ($rebuilt) {
            $output->writeln('<info>  ✓ Rebuilt table: form_submissions (spam status and derivation columns)</info>');
        } else {
            $output->writeln('<info>  ✓ Created table: form_submissions</info>');
        }

        if ($seeded > 0) {
            $output->writeln(sprintf('<info>  ✓ Seeded %d deployment form(s)</info>', $seeded));
        }
    }

    private function createFormsTable(): void
    {
        $this->pdo->exec(<<<SQL
                CREATE TABLE IF NOT EXISTS forms (
                    id              VARCHAR(32) PRIMARY KEY,
                    slug            VARCHAR(80) NOT NULL,
                    locale          VARCHAR(10) NOT NULL,
                    title           VARCHAR(120) NOT NULL,
                    intro           VARCHAR(500) NOT NULL DEFAULT '',
                    success_message VARCHAR(300) NOT NULL DEFAULT '',
                    fields          TEXT NOT NULL,
                    published       INTEGER NOT NULL DEFAULT 0 CHECK (published IN (0, 1)),
                    created_at      {$this->timestamp} DEFAULT CURRENT_TIMESTAMP,
                    updated_at      {$this->timestamp} DEFAULT CURRENT_TIMESTAMP
                )
            SQL);
    }

    /**
     * Create the submissions table, or rebuild it once into the current shape.
     *
     * `CREATE TABLE IF NOT EXISTS` never alters a live table, and the status
     * CHECK is the part that cannot be altered in place: SQLite 3.54 accepts
     * `ADD CONSTRAINT`, but the original CHECK stays and keeps refusing `spam`,
     * so the only portable answer is a rebuild. The copy names every column and
     * fills a column the old table did not have with NULL, which is also how a
     * row stored before derivation tracking keeps its "not tracked" state.
     *
     * The rebuild runs only when the live schema is short of the target, so a
     * second `migrate` is a no-op. It is one transaction on the drivers whose
     * DDL is transactional (SQLite, PostgreSQL); MySQL commits DDL implicitly,
     * and the copy is ordered so a failure before the rename leaves the
     * original table untouched.
     */
    private function upgradeSubmissionsTable(): bool
    {
        if (!$this->tableExists('form_submissions')) {
            $this->pdo->exec($this->submissionsTableSql('form_submissions'));

            return false;
        }

        if ($this->statusAllowsSpam() && [] === $this->missingColumns()) {
            return false;
        }

        $columns = $this->columns('form_submissions');
        $source = static fn (string $column, string $fallback = 'NULL'): string => \in_array($column, $columns, true) ? $column : $fallback;

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($this->submissionsTableSql('form_submissions_rebuild'));
            $this->pdo->exec(
                'INSERT INTO form_submissions_rebuild'
                . ' (id, form_id, form_slug, locale, payload, status, ip_address, created_at, handled_at,'
                . ' payload_hash, derivation, derivation_error, derivation_at)'
                . ' SELECT ' . implode(', ', [
                    $source('id'),
                    $source('form_id'),
                    $source('form_slug'),
                    $source('locale'),
                    $source('payload'),
                    $source('status'),
                    $source('ip_address'),
                    $source('created_at'),
                    $source('handled_at'),
                    $source('payload_hash'),
                    $source('derivation'),
                    $source('derivation_error'),
                    $source('derivation_at'),
                ])
                . ' FROM form_submissions',
            );
            $this->pdo->exec('DROP TABLE form_submissions');
            $this->pdo->exec($this->renameTableSql('form_submissions_rebuild', 'form_submissions'));
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }

        return true;
    }

    private function submissionsTableSql(string $table): string
    {
        return <<<SQL
                CREATE TABLE {$table} (
                    id               VARCHAR(32) PRIMARY KEY,
                    form_id          VARCHAR(32) NOT NULL,
                    form_slug        VARCHAR(80) NOT NULL,
                    locale           VARCHAR(10) NOT NULL,
                    payload          TEXT NOT NULL,
                    status           VARCHAR(12) NOT NULL DEFAULT 'new'
                                     CHECK (status IN ('new', 'handled', 'spam')),
                    ip_address       VARCHAR(45) DEFAULT NULL,
                    payload_hash     VARCHAR(64) DEFAULT NULL,
                    derivation       VARCHAR(10) DEFAULT NULL
                                     CHECK (derivation IS NULL OR derivation IN ('pending', 'done', 'failed', 'skipped')),
                    derivation_error TEXT DEFAULT NULL,
                    derivation_at    {$this->timestamp} DEFAULT NULL,
                    created_at       {$this->timestamp} DEFAULT CURRENT_TIMESTAMP,
                    handled_at       {$this->timestamp} DEFAULT NULL
                )
            SQL;
    }

    private function tableExists(string $table): bool
    {
        try {
            Statement::query($this->connection, 'SELECT 1 FROM ' . $table . ' WHERE 1 = 0')->execute();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return list<string>
     */
    private function columns(string $table): array
    {
        $columns = [];

        try {
            if ('sqlite' === $this->driver()) {
                $rows = Statement::query($this->connection, 'PRAGMA table_info(' . $table . ')')->fetchAll();

                foreach ($rows as $row) {
                    if (is_array($row) && is_string($row['name'] ?? null)) {
                        $columns[] = $row['name'];
                    }
                }

                return $columns;
            }

            $stmt = Statement::prepare($this->connection,
                'SELECT column_name FROM information_schema.columns WHERE table_name = ?'
                . (('pgsql' === $this->driver()) ? ' AND table_schema = current_schema()' : ' AND table_schema = DATABASE()'),
            );
            $stmt->execute([$table]);

            foreach ($stmt->fetchAll() as $row) {
                $name = is_array($row) ? ($row['column_name'] ?? $row['COLUMN_NAME'] ?? null) : null;

                if (is_string($name)) {
                    $columns[] = $name;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $columns;
    }

    /**
     * The columns this release adds, in the order the messages name them.
     *
     * @return list<string>
     */
    private function missingColumns(): array
    {
        $columns = $this->columns('form_submissions');
        $missing = [];

        foreach (['payload_hash', 'derivation', 'derivation_error', 'derivation_at'] as $column) {
            if (!\in_array($column, $columns, true)) {
                $missing[] = $column;
            }
        }

        return $missing;
    }

    private function statusAllowsSpam(): bool
    {
        try {
            $sql = match ($this->driver()) {
                'sqlite' => (string) Statement::query($this->connection,
                    "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'form_submissions'",
                )->fetchColumn(),
                'pgsql' => (string) Statement::query($this->connection,
                    "SELECT COALESCE(string_agg(pg_get_constraintdef(c.oid), ' '), '')"
                    . ' FROM pg_constraint c JOIN pg_class t ON c.conrelid = t.oid'
                    . " WHERE t.relname = 'form_submissions'",
                )->fetchColumn(),
                default => (string) (Statement::query($this->connection, 'SHOW CREATE TABLE form_submissions')->fetchAll()[0]['Create Table'] ?? ''),
            };
        } catch (\Throwable) {
            return false;
        }

        return str_contains($sql, 'spam');
    }

    private function renameTableSql(string $from, string $to): string
    {
        return 'mysql' === $this->driver()
            ? 'RENAME TABLE ' . $from . ' TO ' . $to
            : 'ALTER TABLE ' . $from . ' RENAME TO ' . $to;
    }

    private function driver(): string
    {
        return (string) $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
    }

    private function createIndexes(): void
    {
        $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_forms_slug_locale ON forms(slug, locale)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_forms_locale ON forms(locale, published)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_submissions_form ON form_submissions(form_id, status, created_at)');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_submissions_payload ON form_submissions(form_id, payload_hash, created_at)');
    }

    /**
     * Insert the definitions a fresh deployment needs, one per missing pair.
     *
     * The pair is the check, not the table: a site whose `contact` form an
     * editor renamed keeps that definition, because the seed never writes over
     * a row that exists.
     */
    private function seedDeploymentForms(): int
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM forms WHERE slug = ? AND locale = ?');
        $insert = $this->pdo->prepare(
            'INSERT INTO forms (id, slug, locale, title, intro, success_message, fields, published)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
        );

        $seeded = 0;

        foreach ($this->deploymentForms() as $slug => $definition) {
            $exists->execute([$slug, 'sk_SK']);

            if (false !== $exists->fetchColumn()) {
                continue;
            }

            $insert->execute([
                bin2hex(random_bytes(16)),
                $slug,
                'sk_SK',
                $definition['title'],
                $definition['intro'],
                $definition['success_message'],
                FormSchema::fromRows($definition['fields'])->toJson(),
            ]);

            $seeded++;
        }

        return $seeded;
    }

    /**
     * Definitions the site ships with, keyed by slug.
     *
     * The field rows are the shape the admin editor posts, so the seed runs
     * through the same `FormSchema::fromRows()` normalisation an editor's save
     * does and cannot declare a schema the editor would refuse. `options` is a
     * newline-separated string for the same reason: that is one textarea, not a
     * list.
     *
     * @return array<string, array{title: string, intro: string, success_message: string, fields: list<array<string, mixed>>}>
     */
    private function deploymentForms(): array
    {
        return [
            'contact' => [
                'title'           => 'Kontaktný formulár',
                'intro'           => 'Napíšte nám. Odpovieme na e-mail, ktorý zadáte, verejne sa nezobrazí.',
                'success_message' => 'Ďakujeme, správa dorazila. Ozveme sa na e-mail, ktorý ste nechali.',
                'fields'          => [
                    ['key' => 'name', 'label' => 'Meno', 'type' => 'text', 'required' => true, 'max' => 120],
                    ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true, 'max' => 200],
                    [
                        'key'      => 'topic',
                        'label'    => 'Téma otázky',
                        'type'     => 'select',
                        'required' => true,
                        'options'  => "Otázka k článku\nChyba v kóde\nSpolupráca\nNiečo iné",
                    ],
                    ['key' => 'message', 'label' => 'Správa', 'type' => 'textarea', 'required' => true, 'max' => 5000],
                    [
                        'key'      => 'consent',
                        'label'    => 'Súhlasím, aby ste moje meno a e-mail použili len na odpoveď.',
                        'type'     => 'checkbox',
                        'required' => true,
                    ],
                ],
            ],
        ];
    }
}
