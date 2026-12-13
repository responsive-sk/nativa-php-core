# first-run-wizard Specification

## Purpose

The tree has a panel that can change everything except the two facts a new
deployment does not have: an account and, on a shared host, an engine file.
The wizard is the one public surface that supplies them, and it exists only
until the first account does.

## Requirements

### Requirement: The wizard is open only while the tree has no account

`GET /setup`, `GET /setup/modules`, `POST /setup/engine`,
`POST /setup/modules` and `POST /setup/account` SHALL answer 404 when `users`
holds a row or `storage/data/setup.lock` exists. A tree without the module SHALL
answer 404 on the same five paths. A missing `users` table SHALL count as no
account.

#### Scenario: An empty tree serves the form

- GIVEN an installed tree with no row in `users`
- WHEN `GET /setup` is requested
- THEN the answer is 200 and carries the engine step
- AND the page is marked noindex
- PINS: modules/Setup/tests/SetupStateTest.php::anEmptyTreeIsOpen

#### Scenario: An account closes the wizard

- GIVEN a tree whose `users` table holds one row
- WHEN `GET /setup`, `GET /setup/modules`, `POST /setup/engine`,
  `POST /setup/modules` and `POST /setup/account` are requested
- THEN each answer is 404
- PINS: modules/Setup/tests/SetupCloseTest.php::everyWizardRouteIsNotFoundOnceTheAccountExists

#### Scenario: A lock closes the wizard without an account

- GIVEN a tree with no account and a `storage/data/setup.lock`
- WHEN `GET /setup` and `GET /setup/modules` are requested
- THEN each answer is 404
- AND deleting the lock while an account exists still answers 404
- PINS: modules/Setup/tests/SetupStateTest.php::aLockClosesTheWizard

#### Scenario: A closed wizard refuses the module step

- GIVEN a tree whose `users` table holds one row
- WHEN `GET /setup/modules` is requested
- THEN the answer is 404
- AND no catalogue entry is read and no slice is copied
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aClaimedTreeRefusesBothModuleRoutes

### Requirement: A server engine is written before the tree boots it

The form SHALL accept `sqlite`, `pgsql` and `mariadb`, and SHALL store the
`mysql` alias as `mariadb`. A server engine SHALL require a DSN and SHALL be
probed before the file is written, and a target that already holds tables
under the prefix SHALL be refused. MariaDB SHALL take a prefix matching
`^[a-z][a-z0-9_]*$`. The write SHALL go through `DatabaseConfigFile::write()`, and the answer SHALL be a 303 to the account step.
SQLite SHALL write no file, and SHALL clear an earlier attempt's.

#### Scenario: A server engine lands and the next request boots it

- GIVEN a reachable PostgreSQL DSN entered in the engine step
- WHEN the form is submitted
- THEN `storage/config/database.json` carries the driver, the DSN and the prefix
- AND the answer is 303 to `/setup?step=account`
- AND the next request answers 200 with the same engine
- PINS: modules/Setup/tests/SetupEngineTest.php::aServerEngineLandsBeforeTheNextRequest

#### Scenario: A refused engine writes nothing

- GIVEN a server engine with an empty DSN, and a second run with an unreachable DSN
- WHEN each is submitted
- THEN both are refused with the field named
- AND no `storage/config/database.json` exists after either run
- PINS: modules/Setup/tests/SetupEngineTest.php::aRefusedEngineWritesNothing

#### Scenario: SQLite keeps the kernel default

- GIVEN an empty tree and `engine=sqlite`
- WHEN the engine step is submitted
- THEN the account step is rendered
- AND no `storage/config/database.json` exists
- PINS: modules/Setup/tests/SetupEngineTest.php::sqliteWritesNoFile

#### Scenario: SQLite clears an engine an earlier attempt wrote

- GIVEN a tree whose `storage/config/database.json` names `pgsql`
- WHEN `engine=sqlite` is submitted
- THEN the file is gone
- AND the next request boots the kernel default
- PINS: modules/Setup/tests/SetupEngineTest.php::sqliteClearsAnEngineAnEarlierAttemptWrote

#### Scenario: The SQLite choice survives the redirect

- GIVEN `engine=sqlite` submitted on an empty tree
- WHEN the 303 target is followed
- THEN the account step is rendered, not the engine form again
- AND a request without the session's choice renders the engine step
- PINS: modules/Setup/tests/SetupActionTest.php::theSqliteChoiceSurvivesTheRedirect

#### Scenario: A server target that already holds tables is refused

- GIVEN a reachable PostgreSQL target holding tables under the prefix
- WHEN the engine step is submitted
- THEN it is refused with the prefix named
- AND no `storage/config/database.json` is written
- PINS: modules/Setup/tests/SetupEngineTest.php::aTargetThatHoldsTablesIsRefused

### Requirement: The identity lands through the settings owner

The wizard SHALL store `site_name`, `site_description`, `timezone`, `locale`,
`admin_email` and `mail_from` through `SettingsRepository::set()` in one
transaction. A locale SHALL be `ll_CC`, a timezone SHALL parse as
`DateTimeZone`, and an address SHALL pass `FILTER_VALIDATE_EMAIL`. A refusal
SHALL write none of the six keys.

#### Scenario: The identity is stored

- GIVEN a valid identity in the account step
- WHEN the form is submitted
- THEN all six keys read back from `SettingsRepository::all()`
- AND `locale` is the `ll_CC` code the form named
- PINS: modules/Setup/tests/SetupIdentityTest.php::theIdentityLandsInSettings

#### Scenario: A malformed field writes nothing

- GIVEN `locale` set to `sk-SK` and a valid rest
- WHEN the account step is submitted
- THEN the run is refused with the field named
- AND `SettingsRepository::all()` is unchanged
- PINS: modules/Setup/tests/SetupIdentityTest.php::aMalformedLocaleWritesNothing

### Requirement: One owner creates the first operator

`Modules\Users\Application\Services\OperatorAccountProvisioner` SHALL create
the account, and `user:operator` SHALL delegate to it. The password SHALL meet
`PasswordPolicy::MIN_LENGTH`, SHALL never reach a log, a URL or the lock, and
the role and its permissions SHALL come from `Permissions::all()`. The wizard
SHALL ship no default credential.

#### Scenario: The provisioner and the command agree

- GIVEN an empty `users` table
- WHEN the provisioner runs and, on a second tree, `user:operator` runs
- THEN both trees hold one `admin` account with the same permission count
- AND a second run of either adds no row
- PINS: modules/Users/tests/OperatorAccountProvisionerTest.php::theProvisionerAndTheCommandAgree

#### Scenario: A short password is refused

- GIVEN a password under `PasswordPolicy::MIN_LENGTH`
- WHEN the account step is submitted
- THEN the run is refused with the policy named
- AND no user row and no lock are written
- PINS: modules/Setup/tests/SetupIdentityTest.php::aShortPasswordCreatesNoAccount

### Requirement: A successful run closes the wizard

A successful run SHALL write `storage/data/setup.lock` with `created_at` and
the engine name only, and SHALL answer 303 to `/login`. Both POST routes SHALL
carry a CSRF token from `CsrfMiddleware::field()` and SHALL answer 403 without
one. A failed run SHALL write nothing and SHALL keep the form open.

#### Scenario: The run closes the tree

- GIVEN a valid engine, identity and password on an empty tree
- WHEN the account step is submitted
- THEN `storage/data/setup.lock` holds `created_at` and `engine`, and nothing else
- AND the answer is 303 to `/login`
- AND a later `GET /setup` answers 404
- PINS: modules/Setup/tests/SetupCloseTest.php::aSuccessfulRunClosesTheWizard

#### Scenario: The page catch-all does not swallow the wizard

- GIVEN a tree with Pages installed and its `/{slug}` route registered
- WHEN `GET /setup` is requested
- THEN the wizard answers
- AND `PageViewAction` does not
- PINS: modules/Setup/tests/SetupActionTest.php::pagesDoesNotSwallowTheWizard

#### Scenario: A post without a token writes nothing

- GIVEN both POST routes and a request with no token
- WHEN each is submitted
- THEN each answers 403
- AND no account, no setting and no lock is written
- PINS: modules/Setup/tests/SetupActionTest.php::aPostWithoutATokenWritesNothing

### Requirement: The kernel-only tree carries no wizard

`bin/export/kernel/prune.txt` SHALL name `modules/Setup`, so the kernel-only
sample keeps its six surfaces. `bin/build/build-dist.sh` SHALL copy the slice
into `dist/src/Modules/Setup`, because the artifact carries installed slices
and prunes the catalogue, and a shared host has no shell for
`php bin/nativa user:operator`.

#### Scenario: A kernel-only export answers 404

- GIVEN an export made with `bin/export/kernel`
- WHEN `GET /setup` is requested
- THEN the answer is 404
- AND `src/Modules/Setup` does not exist in that tree
- PINS: modules/Setup/tests/SetupAbsenceTest.php::aKernelOnlyTreeHasNoWizard

#### Scenario: The dist artifact carries the wizard

- GIVEN an artifact built by `bin/build/build-dist.sh`
- WHEN its module slices are listed
- THEN `src/Modules/Setup` exists
- AND its action class is present
- PINS: modules/Setup/tests/SetupAbsenceTest.php::theDistArtifactCarriesTheWizard

### Requirement: The module step lists the catalogue and its closure

`GET /setup/modules` SHALL list every catalogued module with its name, whether
its slice is installed, and its direct dependencies. A module whose closure
would copy further slices SHALL say so. A theme SHALL be marked as a theme. A
tree without a `modules/` directory SHALL say so instead of rendering an empty
form. The page SHALL be marked noindex and every answer SHALL carry
`Cache-Control: no-store`.

#### Scenario: The catalogue is rendered

- GIVEN an installed tree with no account
- WHEN `GET /setup/modules` is requested
- THEN the answer is 200 and lists every catalogued module
- AND an installed module reads as installed and an absent one as absent
- AND a module with dependencies names them on its row
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theCatalogueRendersWithCheckboxesAndNoStore

#### Scenario: A tree without a catalogue says so

- GIVEN a tree whose `modules/` directory is absent, as a default
  `build-dist.sh` artifact is
- WHEN `GET /setup/modules` is requested
- THEN the answer is 200 and the page says this tree carries no catalogue
- AND no checkbox is rendered
- AND the link onward to the account step is still rendered
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aTreeWithoutACatalogueSaysSoInsteadOfRenderingAnEmptyForm

#### Scenario: A theme is offered as a theme

- GIVEN the catalogue carries the theme group
- WHEN the module step is rendered
- THEN each theme entry is marked as a theme
- AND installing it does not change the active theme
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theCatalogueRendersWithCheckboxesAndNoStore

#### Scenario: The page is never cached

- GIVEN any successful module step response
- WHEN its headers are read
- THEN the response carries `Cache-Control: no-store`
- AND the document carries the noindex robots meta
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theCatalogueRendersWithCheckboxesAndNoStore

### Requirement: A selection installs its closure or nothing

`POST /setup/modules` SHALL install the ticked catalogued modules and their
catalogued closure in dependency order. A ticked name that is already installed
SHALL be skipped, not refused. An uncatalogued name, an uncatalogued dependency
or a cycle SHALL refuse the whole selection before any slice is copied. A copy
that fails after an earlier one SHALL remove the slices that call created. An
empty selection SHALL copy nothing and continue.

#### Scenario: A selection installs its closure

- GIVEN an uninstalled catalogued module whose closure is incomplete
- WHEN the step is submitted with that module ticked
- THEN every missing closure member and the module are installed
- AND the answer is 303 to `/setup?step=account`
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aTickedModuleInstallsItsClosureAndAnswersTheAccountStep

#### Scenario: A refused selection copies nothing

- GIVEN a step submission naming a module that is not catalogued
- WHEN the form is submitted
- THEN the answer is 422 and names the refused value
- AND `src/Modules` gains no directory
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aNameTheCatalogueDoesNotCarryIsRefusedWithTheValueNamed

#### Scenario: A refusal keeps the ticks

- GIVEN a submission whose closure is refused by the installer
- WHEN the refusal is rendered
- THEN the modules the operator ticked are still ticked
- AND the installer's own message is the one shown
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aRefusedClosureKeepsTheTicksAndTheInstallerMessage

#### Scenario: An installed tick changes nothing

- GIVEN an open wizard and a module whose slice is already installed
- WHEN the step is submitted with that module ticked
- THEN the answer is 303 to `/setup?step=account`
- AND the installed slice is untouched
- PINS: modules/Setup/tests/SetupModulesActionTest.php::anInstalledTickChangesNothing

#### Scenario: An empty selection continues

- GIVEN an open wizard and no module ticked
- WHEN the step is submitted with a valid token
- THEN the answer is 303 to `/setup?step=account`
- AND no slice is copied
- PINS: modules/Setup/tests/SetupModulesActionTest.php::anEmptySelectionContinues

#### Scenario: A post without a token copies nothing

- GIVEN the module route and a request with no token
- WHEN it is submitted with a ticked module
- THEN the answer is 403
- AND no slice is copied
- PINS: modules/Setup/tests/SetupActionTest.php::aPostWithoutATokenWritesNothing

### Requirement: The preselection has one owner

The module step SHALL preselect the names under `modules` in `config/setup.php`,
filtered to names that are catalogued and not installed, in the file's order. A
tree without that file SHALL render every box unticked. The file SHALL never
install anything on its own.

#### Scenario: The file preselects

- GIVEN `config/setup.php` naming one catalogued, absent module
- WHEN `GET /setup/modules` is rendered
- THEN that module is ticked
- AND no other module is ticked
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theFileTicksOnlyTheNamesTheCatalogueCarriesAndTheTreeLacks

#### Scenario: No file, no ticks

- GIVEN a tree without `config/setup.php`
- WHEN the module step is rendered
- THEN every box is unticked
- AND the page still lists every catalogued module
- PINS: modules/Setup/tests/SetupModulesTest.php::aTreeWithoutTheFileProposesNothing

#### Scenario: A name the catalogue does not know is not a tick

- GIVEN `config/setup.php` naming a module the catalogue does not carry
- WHEN the module step is rendered
- THEN the name renders no row and no tick
- AND submitting the form installs nothing for it
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theFileTicksOnlyTheNamesTheCatalogueCarriesAndTheTreeLacks

### Requirement: The module step offers only what it can install

`GET /setup/modules` SHALL render a checkbox only for a catalogued module whose
slice this tree lacks. An installed entry SHALL be printed as state with its
notes and no box. When every catalogued entry is installed, the page SHALL say
there is nothing to tick and SHALL render no form, keeping the link to the
account step.

#### Scenario: An installed entry is state, not a choice

- GIVEN a catalogue with one installed entry and two absent ones
- WHEN `GET /setup/modules` is requested
- THEN only the two absent entries carry a checkbox
- AND the installed one is printed with its notes and no box
- PINS: modules/Setup/tests/SetupModulesActionTest.php::theCatalogueRendersWithCheckboxesAndNoStore

#### Scenario: A tree that runs its whole catalogue draws no form

- GIVEN a catalogue whose every entry has an installed slice
- WHEN `GET /setup/modules` is requested
- THEN the answer is 200 and says the catalogue is already installed
- AND no checkbox and no form are drawn
- AND the link to the account step is still rendered
- PINS: modules/Setup/tests/SetupModulesActionTest.php::aTreeThatRunsTheWholeCatalogueSaysThereIsNothingToAdd
