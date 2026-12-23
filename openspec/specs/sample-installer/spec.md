# sample-installer Specification

## Purpose

An export of the kernel sample can start from a chosen module set and a chosen
site identity. The choice is made before the export, resolved against the
catalogue the commit carries, and handed to the exporter as one explicit
overlay. The kernel-only export keeps the whole catalogue and the round trip;
an installed export carries only the chosen closure.

## Requirements

### Requirement: The installer chooses before it exports

The installer SHALL collect the module set and the identity before it invokes
the exporter, expand every named module to the closure `modules/catalogue.json`
declares, and refuse a name the catalogue does not carry.

#### Scenario: A chosen module brings its closure

- GIVEN the catalogue and a request that names `Blog`
- WHEN the installer builds the overlay
- THEN the overlay names `Blog` and every module in its closure, once each
- AND a module outside the closure is absent

- PINS: tests/Export/SampleProfileContractTest.php::theClosureIsExpanded

#### Scenario: An unknown name is refused

- GIVEN a request for a module the catalogue does not carry
- WHEN the installer builds the overlay
- THEN it exits non-zero, names the module and exports nothing

- PINS: tests/Export/SampleProfileContractTest.php::anUnknownModuleIsRefused

#### Scenario: The lifecycle fixture is not a choice

- GIVEN the catalogue, which carries `Scratch` as the lifecycle fixture
- WHEN the installer prints its menu
- THEN `Scratch` is not offered and a request for it is refused

- PINS: tests/Export/SampleProfileContractTest.php::theFixtureIsNotOffered

### Requirement: The export carries only the chosen closure

An overlay that names a module set SHALL make the export carry that closure and
no other catalogue entry: the catalogue index, the installed slices and the
pruned `modules/` SHALL name the same set, plus the four kernel slices.

#### Scenario: An installed export holds the chosen set

- GIVEN an overlay naming one closure
- WHEN the exporter assembles the tree
- THEN `modules/` holds that closure only, and `module:list` reports the same
  installed set plus `KernelTheme`
- AND the whole catalogue is absent

- PINS: none — the prune and the install are the exporter's existing
  `install_modules` path; task 4.1 measures them on one dated run, and a second
  assertion would restate the exporter's own checks.

### Requirement: The installed state keeps what its suite reads

When an overlay installs modules, the export SHALL use `prune.installed.txt`
and `.gitignore.installed`: it SHALL keep `docs`, `Frontend`, `themes` and the
three `storage/` content trees, and SHALL NOT ignore `src/Modules/*`.

#### Scenario: The installed export keeps the test material

- GIVEN an overlay with `install_modules: true`
- WHEN the exporter assembles the tree
- THEN `docs/`, `Frontend/`, `themes/` and the three content trees are present

- PINS: tests/Export/KernelProfileContractTest.php::theInstalledStateKeepsWhatItsSuiteReads

#### Scenario: The installed export tracks its slices

- GIVEN an overlay with `install_modules: true`
- WHEN the exported `.gitignore` is read
- THEN it carries no `src/Modules/*` ignore rule
- AND the kernel-only export still carries one

- PINS: tests/Export/KernelProfileContractTest.php::theInstalledStateTracksItsSlices

#### Scenario: A set without the admin exports

- GIVEN a module set whose closure has no `Cardboard`
- WHEN the exporter runs the install step
- THEN the panel-link check prints that it skipped and the export continues

- PINS: none — the skip runs inside a shell step on the assembled tree; the
  `Health` run in task 4.1 is the evidence, and a unit test would have to
  rebuild the export to reach it.

### Requirement: An installed-tree profile keeps its own lists

The installer SHALL require `prune.installed.txt` and `.gitignore.installed`
from a profile that declares `install_modules: false`, because such a profile
prunes the material an installed suite reads. It SHALL NOT require them from a
profile that already declares `install_modules: true`: that profile's
`prune.txt` and `.gitignore` are its installed-state lists, and the exporter
reads them when the named variants are absent.

#### Scenario: The client profile exports without the kernel sample's lists

- GIVEN the client profile, which declares `install_modules: true`
- AND a request that names a module set
- WHEN the installer resolves that request
- THEN it does not demand `prune.installed.txt` or `.gitignore.installed`
- AND the exporter call carries the profile and its overlay

- PINS: tests/Export/SampleInstallerTest.php::aProfileThatAlreadyInstallsModulesNeedsNoInstalledLists

### Requirement: The overlay is explicit and limited

The exporter SHALL accept `--profile-overlay <file>` and merge only
`install_modules`, `modules`, `themes`, `deploy` and
`migrate_before_tests` over the profile read from the commit. It SHALL refuse
any other key, any credential, `install_modules: true` without a module list,
and a theme list without an install.

#### Scenario: Five keys merge onto the committed profile

- GIVEN a base profile and an overlay naming a module set and a deploy key
- WHEN the merge runs
- THEN the merged document carries the base facts and both overlay values

- PINS: tests/Export/ExportOverlayContractTest.php::theOverlayMergesOntoTheBaseProfile

#### Scenario: A theme list merges onto the committed profile

- GIVEN an overlay naming a module set and the themes to ship
- WHEN the merge runs
- THEN the merged document carries that list in the order it was given

- PINS: tests/Export/ExportOverlayContractTest.php::theThemeListMergesOntoTheBaseProfile

#### Scenario: Themes without an install are refused

- GIVEN an overlay naming a theme and no module set
- WHEN the merge runs
- THEN it exits non-zero and says the overlay does not install

- PINS: tests/Export/ExportOverlayContractTest.php::aThemeListWithoutAnInstallIsRefused

#### Scenario: An unknown key is refused

- GIVEN an overlay with a key outside the allow-list
- WHEN the merge runs
- THEN it exits non-zero and names the key

- PINS: tests/Export/ExportOverlayContractTest.php::anUnknownKeyIsRefused

#### Scenario: A credential is refused

- GIVEN an overlay whose deploy object carries `mail_api_key`
- WHEN the merge runs
- THEN it exits non-zero and names the key

- PINS: tests/Export/ExportOverlayContractTest.php::aCredentialIsRefused

#### Scenario: An install without a module list is refused

- GIVEN an overlay with `install_modules: true` and no modules
- WHEN the merge runs
- THEN it exits non-zero and names the missing list

- PINS: tests/Export/ExportOverlayContractTest.php::installModulesRequiresAModuleList

### Requirement: The identity is recorded and applied

The installer SHALL record the chosen identity in the profile's `deploy`
object, `locale` included as an `ll_CC` value. It SHALL add the chosen theme
module and its closure, and SHALL add `Settings` and its closure when an
identity key or a non-kernel theme is chosen. `migrate_before_tests` SHALL
follow the presence of `Settings`.

#### Scenario: Identity adds the module that can store it

- GIVEN a chosen site name and no `Settings` in the requested set
- WHEN the installer builds the overlay
- THEN `Settings` and its closure are added
- AND the summary names what was added and why

- PINS: tests/Export/SampleProfileContractTest.php::identityAddsSettingsAndItsClosure

#### Scenario: A theme choice installs the theme

- GIVEN `--theme=boson` and no `Boson` in the requested set
- WHEN the installer builds the overlay
- THEN `Boson` and its closure join the set
- AND `deploy.theme` is `boson`

- PINS: tests/Export/SampleProfileContractTest.php::aThemeChoiceAddsTheThemeModule

#### Scenario: A malformed locale is refused

- GIVEN a locale that is not `ll_CC`
- WHEN the installer validates the identity
- THEN it exits non-zero and names the expected shape

- PINS: tests/Export/SampleProfileContractTest.php::aMalformedLocaleIsRefused

#### Scenario: Migration follows Settings

- GIVEN an overlay whose closure contains `Settings`
- WHEN the overlay is built
- THEN `migrate_before_tests` is true
- AND it is false when `Settings` is absent

- PINS: tests/Export/SampleProfileContractTest.php::settingsPresenceDecidesMigration

### Requirement: The export ships a chosen set of themes

The installer SHALL accept a list of catalogue themes to ship, add each one's
module and closure to the module set, and name one of them as the active theme.
The active theme SHALL be one of the shipped ones, and the first of the list
when none is named. The overlay SHALL carry the shipped list as `themes`, so
the export prunes every other theme's slice, bundle and Frontend package.

#### Scenario: A selection ships every named theme

- GIVEN `--themes=boson,griffe` and `--theme=griffe`
- WHEN the installer builds the overlay
- THEN the overlay names `Boson`, `Griffe` and their closure
- AND the overlay's `themes` carries `boson` and `griffe`
- AND `deploy.theme` is `griffe`

- PINS: tests/Export/SampleProfileContractTest.php::theThemeSelectionShipsEachTheme

#### Scenario: The first shipped theme is active by default

- GIVEN `--themes=griffe,boson` and no `--theme`
- WHEN the installer builds the overlay
- THEN `deploy.theme` is `griffe`

- PINS: tests/Export/SampleProfileContractTest.php::theFirstShippedThemeIsActive

#### Scenario: The active theme has to be shipped

- GIVEN `--themes=boson,griffe` and `--theme=mono`
- WHEN the installer builds the overlay
- THEN it exits non-zero and names the shipped list

- PINS: tests/Export/SampleProfileContractTest.php::theActiveThemeHasToBeShipped

### Requirement: The chosen engine is written into the new tree

The installer SHALL offer the three engines the Database module speaks
(`sqlite`, `pgsql`, `mariadb`) and SHALL write the choice into the NEW tree's
`storage/config/database.json` through `DatabaseConfigFile`, never into the
source checkout.

#### Scenario: The chosen engine is written into the new tree

- GIVEN `--db=pgsql`, a DSN and a prefix
- WHEN the installer records the engine
- THEN the new tree carries `storage/config/database.json` with that driver,
  DSN and prefix, readable only by its owner

- PINS: tests/Export/SampleInstallerTest.php::theChosenEngineIsWrittenIntoTheNewTree

#### Scenario: SQLite is written without a DSN

- GIVEN `--db=sqlite` and no `--db-dsn`
- WHEN the installer records the engine
- THEN the file names `sqlite` and carries no `dsn` key

- PINS: tests/Export/SampleInstallerTest.php::sqliteIsWrittenWithoutADsn

### Requirement: A server engine needs a DSN and SQLite refuses one

A server engine SHALL require a DSN, `sqlite` SHALL refuse one, and `--check`
SHALL refuse a server engine because its temporary tree cannot reach a server.
The rules SHALL hold for the form's answers as well as for the flags: a server
engine picked in the menu whose DSN box is emptied SHALL be refused before the
export.

#### Scenario: A server engine without a DSN is refused

- GIVEN `--db=pgsql` and no `--db-dsn`
- WHEN the installer parses its flags
- THEN it exits non-zero and names `--db-dsn`

- PINS: tests/Export/SampleInstallerTest.php::aServerEngineWithoutADsnIsRefused

#### Scenario: An unknown engine is refused

- GIVEN `--db=postgres`
- WHEN the installer parses its flags
- THEN it exits non-zero and names the three supported engines

- PINS: tests/Export/SampleInstallerTest.php::anUnknownEngineIsRefused

#### Scenario: SQLite refuses a DSN

- GIVEN `--db=sqlite` together with `--db-dsn`
- WHEN the installer parses its flags
- THEN it exits non-zero and says where SQLite keeps its files

- PINS: tests/Export/SampleInstallerTest.php::sqliteRefusesADsn

#### Scenario: The mysql alias names MariaDB

- GIVEN `--db=mysql`, the spelling PDO reports for MariaDB
- WHEN the installer parses its flags
- THEN it is MariaDB: a missing DSN is refused, and a DSN is accepted

- PINS: tests/Export/SampleInstallerTest.php::theMysqlAliasNamesMariaDb

#### Scenario: A malformed prefix is refused

- GIVEN `--db-prefix=Nativa`, which MariaDB cannot spell as a database name
- WHEN the installer parses its flags
- THEN it exits non-zero and states the lowercase rule

- PINS: tests/Export/SampleInstallerTest.php::anInvalidPrefixIsRefused

#### Scenario: The temporary check refuses a server engine

- GIVEN `--check` with `--db=pgsql`
- WHEN the installer runs
- THEN it exits non-zero and names the temporary tree as the reason

- PINS: tests/Export/SampleInstallerTest.php::checkRefusesAServerEngine

### Requirement: The export builds the bundles its set renders

An installed export SHALL build the asset bundles inside the NEW tree, for the
themes and modules that tree carries and for no others, and SHALL leave a
tree without `Frontend/packages` alone because a kernel-only export prunes it.
`--no-assets` SHALL skip the build, and `--check` SHALL not run it because the
suite does not read the bundles.

#### Scenario: Only the chosen themes and modules are built

- GIVEN a tree carrying two themes and one module bundle package
- WHEN the asset selection runs
- THEN those packages are the ones it builds
- AND a package for a theme the tree does not carry is not built

- PINS: tests/Assets/BuildAssetsSelectionTest.php::onlyTheThemesAndModulesInTheTreeAreBuilt

#### Scenario: A tree with nothing to build refuses

- GIVEN a tree with no theme under `modules/Themes/`
- WHEN the asset selection runs
- THEN it exits non-zero and names the missing directory

- PINS: tests/Assets/BuildAssetsSelectionTest.php::aTreeWithNoBundleToBuildRefusesRatherThanPasses

### Requirement: An export leaves the new tree with an operator account

After an export whose slices include `Cardboard` and `Users`, the installer
SHALL run `php bin/nativa migrate` and `php bin/nativa user:operator` inside
the resolved target, whether it came from `--to` or from the profile's
`default_target`. It SHALL take the address and password from
`--operator-email` and `--operator-password` or the terminal, and SHALL print
the command's state with the tree's `storage/data/users.db`. `--no-operator`
SHALL skip the step and `--check` SHALL not run it.

#### Scenario: A skip and a password are mutually exclusive

- GIVEN `--no-operator` together with `--operator-password`
- WHEN the installer parses its flags
- THEN it exits non-zero and names both flags
- PINS: tests/Export/SampleInstallerTest.php::noOperatorAndAPasswordAreRefused

#### Scenario: The account step runs on the resolved tree

- GIVEN an export whose target came from the profile default
- WHEN the run reaches its end
- THEN `user:operator` runs inside that tree
- AND the printed state names the tree's own `storage/data/users.db`
- PINS: none — the step needs a completed export and the suite drives only the
  print modes; the guide records one measured run.

#### Scenario: A tree without the panel skips the step

- GIVEN an export whose slices carry no `Cardboard` or no `Users`
- WHEN the run reaches its end
- THEN no account is created
- AND the skip prints which slice the tree lacks
- PINS: none — the guard needs an exported tree; the print-mode run in task 3.1
  names the reason and the guide records the measured skip.

### Requirement: The installer never falls back to a development credential

The installer SHALL generate and print a password once when the run carries
none, and SHALL NOT fall back to the command's development default. A password
under eight characters SHALL be refused before the export.

#### Scenario: A password too short to be useful is refused

- GIVEN `--operator-password=short`
- WHEN the installer parses its flags
- THEN it exits non-zero and names the eight-character floor

- PINS: tests/Export/SampleInstallerTest.php::aShortOperatorPasswordIsRefused

### Requirement: The installer shows a form when it can

On a terminal with `dialog` or `whiptail`, the installer SHALL offer the module
set as a checklist and the theme and the engine as menus, and SHALL keep its
plain prompts when neither tool is present or `--no-form` is given.

#### Scenario: A terminal with a dialog tool gets the form

- GIVEN a TTY and `whiptail` or `dialog` on `PATH`
- WHEN the installer collects the choice
- THEN the module set is a checklist and the engine is a menu
- AND a cancelled module checklist exports nothing

- PINS: tests/Export/SampleInstallerTest.php::theFormCarriesTheChosenThemesAndEngine
- PINS: tests/Export/SampleInstallerTest.php::aCancelledChecklistExportsNothing

### Requirement: The shell installer refuses rather than guesses

The installer SHALL prompt on a TTY and SHALL require explicit flags otherwise.
A non-interactive run without a module choice SHALL exit non-zero and name the
flags, and `--print-profile` SHALL stop before the export.

#### Scenario: A silent pipe is not an answer

- GIVEN no TTY and no module choice
- WHEN the installer runs
- THEN it exits non-zero, names `--modules`, `--all` and `--none`, and writes
  no tree

- PINS: tests/Export/SampleInstallerTest.php::aNonInteractiveRunRefusesWithoutAChoice

#### Scenario: Conflicting export flags are refused

- GIVEN `--check` and `--to` together
- WHEN the installer parses its flags
- THEN it exits non-zero and names the conflict

- PINS: tests/Export/SampleInstallerTest.php::checkAndToAreRefused

#### Scenario: Printing the profile exports nothing

- GIVEN a complete non-interactive request
- WHEN the installer runs with `--print-profile`
- THEN it prints the overlay JSON and no export target is created

- PINS: tests/Export/SampleInstallerTest.php::printProfileStopsBeforeTheExport

#### Scenario: The exporter receives the overlay

- GIVEN a complete non-interactive request
- WHEN the installer reaches the exporter
- THEN the call carries `--profile-overlay` and the chosen profile

- PINS: tests/Export/SampleInstallerTest.php::theExporterReceivesTheOverlay

### Requirement: The guide documents both paths

The sample guide SHALL document the kernel-only path and the installed path,
with the module set each carries and the measured counts, and SHALL say that
the round-trip fixture exists only on the kernel-only path.

#### Scenario: The guide states the two paths

- GIVEN the published guide
- WHEN it is read
- THEN it names both commands and the counts of one measured run
- AND it says which path keeps `Scratch`

- PINS: none — the guide is a dated prose record of one run; the behaviour it
  describes is owned by the tests above and by the exporter, and a second
  assertion here would repeat them.

### Requirement: The installer resolves and offers one target path

The installer SHALL resolve its export target once, from `--to` when given and
otherwise from `dist/<profile slug>`, and SHALL offer that value in its form
and in its plain prompt. The resolved value SHALL be the directory the
exporter writes to and the tree the account step reports, and
`--print-command` SHALL carry it as `--to`. The installer SHALL pass `--force`
to the exporter when the run names it, and SHALL refuse `--force` beside
`--check`, because a temporary tree has no target to replace.

#### Scenario: A run without --to names the dist target

- GIVEN a complete non-interactive request without `--to`
- WHEN the installer prints the exporter command
- THEN the command carries `--to` and `dist/<profile slug>`
- AND the run summary prints the same path
- PINS: tests/Export/SampleInstallerTest.php::aRunWithoutToUsesTheDistTarget

#### Scenario: An explicit --to wins

- GIVEN `--to=/tmp/nativa-install-target` beside a profile default
- WHEN the installer prints the exporter command
- THEN the command carries that path and not the profile default
- PINS: tests/Export/SampleInstallerTest.php::anExplicitToWinsOverTheProfileDefault

#### Scenario: The force flag reaches the exporter

- GIVEN `--force` and a complete non-interactive request
- WHEN the installer prints the exporter command
- THEN the command carries `--force`
- AND the exporter keeps the target's `.git` and runtime state when it
  replaces the tree

- PINS: tests/Export/SampleInstallerTest.php::forceReachesTheExporter

#### Scenario: Force without a target is refused

- GIVEN `--force` together with `--check`
- WHEN the installer parses its flags
- THEN it exits non-zero and names `--force`

- PINS: tests/Export/SampleInstallerTest.php::forceAndCheckAreRefused

#### Scenario: The form asks where the tree goes

- GIVEN a TTY and a dialog tool
- WHEN the installer collects its choice
- THEN a target-directory box carries the resolved default
- AND the answer replaces that default
- PINS: tests/Export/SampleInstallerTest.php::theFormAsksForTheTargetPath

### Requirement: A set that carries the account owner carries the wizard

The installer SHALL add `Setup` and its closure to a resolved set that carries
`Users`, and SHALL leave it out of a set that does not. The slice SHALL reach the
export as an installed one, so a tree built with `--no-operator` still answers
`/setup` and can create its first account without a shell.

#### Scenario: The wizard travels with the account owner

- GIVEN a request for `Users` and a catalogue that carries `Setup`
- WHEN the installer builds the overlay
- THEN the overlay names `Setup` and its closure
- AND the summary says why it was added
- PINS: tests/Export/SampleProfileContractTest.php::theWizardTravelsWithTheAccountOwner

#### Scenario: A set without the account owner stays wizard-free

- GIVEN a request whose closure carries no `Users`
- WHEN the installer builds the overlay
- THEN the overlay does not name `Setup`
- AND the kernel-only shape is unchanged
- PINS: tests/Export/SampleProfileContractTest.php::theWizardTravelsWithTheAccountOwner

### Requirement: The installer asks its choices in one order

On a terminal with a dialog tool, the installer SHALL ask the target directory
first, then the module set, then the themes to ship and the active theme, then
the settings it will write, and SHALL print the chosen settings in its summary
before the confirmation. The plain path SHALL ask the same questions in the
same order. `--print-profile` and `--print-command` SHALL ask nothing: those
modes export nothing.

#### Scenario: The form's questions arrive in order

- GIVEN a terminal with `whiptail` or `dialog` and no flags
- WHEN the form runs
- THEN the target-directory box is drawn before the module checklist
- AND the module checklist before the theme checklist
- AND the theme checklist and the active-theme menu before the settings boxes
- AND the settings boxes before the engine menu

- PINS: tests/Export/SampleInstallerTest.php::theFormAsksItsQuestionsInOrder

#### Scenario: The summary names the settings

- GIVEN the form answered with the default settings
- WHEN the run reaches its confirmation
- THEN the summary prints the site name, the locale and the timezone the
  export will write
- AND it prints no settings line whose value is empty

- PINS: tests/Export/SampleInstallerTest.php::theSummaryNamesTheSettingsItWillWrite

#### Scenario: A refused setting stops the run before the export

- GIVEN a timezone the kernel cannot read, typed in the form or passed as a
  flag
- WHEN the installer builds the overlay
- THEN it exits non-zero naming the timezone
- AND no tree is written

- PINS: tests/Export/SampleProfileContractTest.php::aMalformedTimezoneIsRefused

#### Scenario: The settings screen skips the account nobody creates

- GIVEN `--no-operator` and a dialog tool
- WHEN the form runs
- THEN the settings boxes stop at the mail sender
- AND no operator address is asked

- PINS: tests/Export/SampleInstallerTest.php::theFormAsksItsQuestionsInOrder

#### Scenario: A print mode asks nothing

- GIVEN `--print-profile` on a terminal with a dialog tool
- WHEN the installer runs
- THEN no box is drawn
- AND the printed overlay carries the identity the flags named

- PINS: tests/Export/SampleInstallerTest.php::aPrintModeDrawsNoForm

### Requirement: A profile covers the modules its content needs

For a profile with `install_modules: true`, the profile contract SHALL require
the module that owns each carried content family, each database named by its
database seed manifest and any catalogue route matched by an internal link in
carried markdown content. A missing owner SHALL fail naming the module. A
profile with `install_modules: false` SHALL skip this contract. An unmatched
internal link SHALL NOT fail.

#### Scenario: A carried content family requires its module

- GIVEN a profile that installs modules and carries `storage/glossary`
- WHEN the profile contract checks carried content families
- THEN the profile requires `Glossary` in its `modules` list
- AND removing `Glossary` fails the contract naming `Glossary`

- PINS: tests/Export/ExportProfileContractTest.php::everyCarriedContentFamilyHasItsModule

#### Scenario: A seed database requires its module

- GIVEN a profile whose database seed manifest names the `config` database
- WHEN the profile contract checks seeded databases
- THEN the profile requires `Settings` in its `modules` list
- AND removing `Settings` fails the contract naming `Settings`

- PINS: tests/Export/ExportProfileContractTest.php::everySeedDatabaseHasItsModule

#### Scenario: An internal content link requires its module

- GIVEN carried markdown content with an internal link to `/slovnik/adr`
- WHEN the profile contract resolves the link against the catalogue routes
- THEN the link is owned by `Glossary`
- AND the profile requires `Glossary` in its `modules` list
- AND an internal link that matches no catalogue module route imposes no
  module

- PINS: tests/Export/ExportProfileContractTest.php::everyInternalContentLinkHasItsModule
