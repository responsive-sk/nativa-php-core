---
title: "Šesť nástrojov a jedna otázka pre každý: mapa toolchainu, ktorá nikde nebola spolu"
date: "2026-10-27"
tags: ["nativa", "tooling", "brány", "ci", "openspec", "lekalo", "mago", "phpstan", "rector", "ai-factory"]
excerpt: "openspec, ai-factory, lekalo, phpstan s rectorom a php-cs-fixerom, mago a PHPUnit : šesť nástrojov, z ktorých každý odpovedá na inú otázku. Mapu dnes drží toolchain.json: 16 CI jobov, 42 make targetov a 355 scénarov, z ktorých každý menuje svoj test."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Nástroje"
published: true
---

Tento strom nemá jeden nástroj.
Má šesť
a každý z nich odpovedá na inú otázku, čo je presne dôvod
prečo sa nedajú porovnávať
a prečo sa nikdy nedostali do jednej vety spolu.
`phpstan` hovorí o typoch, `lekalo` o modeli, `openspec` o tom
čo sa bude stavať, `ai-factory` o tom, ako to vykoná agent, `mago` o tom
čo kód robí proti napísanému pravidlu, a PHPUnit so shell bránami o tom
čo strom naozaj spraví.

Mapa tých nástrojov existovala len po kusoch
rozptýlená v hlavičke `.github/workflows/ci.yml`, v `CONTRIBUTING.md`
v `##@` blokoch `Makefile` a v troch dokumentoch pod `docs/`.
Dnes jej strojovú polovicu drží `toolchain.json`
a `make gates` ju vypíše celú.
Toto je pokus o jednu tabuľku
a zároveň zoznam toho, čo v nej nesedí.

Merané 2026-12-10 na tomto checkout-e:
**16 CI jobov, 42 `make` targetov
42 skillov pod `.agents/skills`
27 kontraktných testov pod `tests/Architecture` (77 testovacích metód)
a 208 testovacích súborov v katalógu.**

---

## Časť I > Čo vlastní ktorý nástroj

| nástroj | otázka, na ktorú odpovedá | kde žije | brána? |
|---|---|---|---|
| `openspec` | **čo** sa bude stavať: requirements + scenarios | `openspec/specs/` commitnuté, `openspec/changes/` lokálne | nie vlastnou bránou, ale `openspec validate` je nástroj pravdy |
| `ai-factory` | **ako** to vykoná agent: plány, pravidlá, skilly | `.ai-factory/`, `.agents/skills/`, `.ai-factory.json` : **lokálne, gitignored** | nie |
| `lekalo` | **čím systém je**: entity, commands, events, policies ako dáta | `lekalo/`, `lekalo.lock` | áno : `make lekalo-check` |
| `phpstan` (level 9) | typy nad jadrom | `phpstan.neon`, 9 ciest | áno : `composer phpstan` |
| `rector` + `php-cs-fixer` | jazykové prepisy a štýl nad jadrom | `rector.php`, `.php-cs-fixer.dist.php` | áno : dry-run |
| `mago` | čo kód robí proti napísanému pravidlu, nad jadrom **aj katalógom** | `mago.toml` | áno, dvakrát: `lint` (limit 0) a `guard` |
| PHPUnit + shell brány | čo strom naozaj spraví: správanie, hranice, distribúcia | `tests/`, `modules/*/tests/`, `bin/build/` | áno, 16 jobov |

Štyri veci na tej tabuľke sú dôležitejšie než zvyšok.

**`openspec` a `ai-factory` nie sú dva workflow.**
`.ai-factory/config.yaml` posiela `paths.plans` na `openspec/changes`
`aifhub.tools.openspec: true`
a `.ai-factory/rules/generated/` je z openspec specov **generovaný**
`index.json` s sha256 odtlačkami vstupov
a pravidlá pre každú zmenu zvlášť.
Skilly (`aif-plan`, `aif-implement`, `aif-verify`
`aif-done`) teda neplánujú do vlastného adresára
plánujú na openspec strom, a pravidlá si z neho čítajú.
Jeden plánovací povrch, dva nástroje.

**`lekalo` drží model a kód mu podáva adaptér.**
`lekalo.lock` stále obsahuje `"adapters":[]`
takže brána `make lekalo-check` číta iba model
a ten musí byť dobre utvorený a vnútorne konzistentný
(každý `ref` sa vyrieši, gramatika sedí, id sú unikátne).
Kód do modelu skladá `adapters/php-nativa/`
a `make lekalo-adapter-test` overí jeho manifesty aj konformnú bateriu.
Že je model aj **pravdivý**, držia adaptér a PHPUnit kontrakty.

**`mago` je jediný nástroj, ktorý vidí aj katalóg.**
`phpstan`, `rector` a `php-cs-fixer` majú `modules/` vylúčené
každý s vlastným dôvodom napísaným v konfigurácii.
`mago` je preto jediná statická brána nad kódom
ktorý inštalácia naozaj spustí.

**`ai-factory` nie je v git repozitári a `openspec` je v ňom polovicou.**
`.gitignore` má na to vlastný zápis s dôvodom:
`.agents/`, `.ai-factory.json`, `plans/`, `evolutions/`
a `openspec/changes/` zostávajú lokálne (rozhodnutie 2026-10-14).
`openspec/specs/` je odvtedy commitnuté
lebo kánonický scenár musí byť v CI čitateľný, inak sa naň nedá priviazať test.
Nie je to nedopatrenie
interné plánovanie nemá čo robiť v diffe pull requestu
ale má to dôsledok, ktorý stojí za pomenovanie
**deltu z `openspec/changes/` nevidí žiadna CI brána, pretože v CI neexistuje.**
Kto mení spec, ho musí spustiť sám
a to je rozdiel medzi kánonom a konceptom.

---

## Časť II > Ktorá brána môže padnúť a ktorá len meria

16 CI jobov, presne ako sa volajú:

| job | čo tvrdí |
|---|---|
| `analysis` | `make lint`, `composer phpstan`, `catalogue-check`, celý lekalo model a adaptér |
| `kernel-dependency` | `mago guard`: jadro nesmie menovať modul, bez baseline a bez výnimiek |
| `curated-lint` | `mago lint` s limitom 0 nad jadrom aj katalógom |
| `module-quality` | **meranie**: lint + analyze nad katalógom, `continue-on-error` |
| `code-style` | `cs-fix-dry` + `rector-dry` |
| `security-audit` | žiadny tracked `.env`, žiadny literál tvaru secret |
| `dependency-audit` | žiadne high/critical advisory v dvoch lockfile-och |
| `tests` | PHPUnit, dva export-checky a build balíkov pre klientsky strom |
| `modules` | katalóg nainštalovaný plus `theme-gates-no-build` |
| `postgres` | `make test-postgres` proti reálnemu PostgreSQL |
| `mariadb` | `make test-mariadb` proti reálnemu MariaDB |
| `mark-smoke` | panel nabootovaný na temp DB, admin flows po HTTP |
| `clickhouse-smoke` | most proti reálnemu ClickHouse, `continue-on-error` |
| `assets` | pnpm workspace, manifesty tém a galerijný build |
| `boot` | šesť povrchov jadra po HTTP, bez `composer install` |
| `dist` | artefakt z čistého klonu, vrátane katalógu a profilov |

Jeden z tých 16 jobov predsa len číta `openspec/`.
`tests` spúšťa `ScenarioTestBindingContractTest`
ktorý z kánonických specov berie `PINS:` a hľadá test, ktorý scenár drží.
Číta však iba `specs/`, nikdy `changes/`
a `.ai-factory/` nevidí ani jeden job.
Kto teda mení plán alebo deltu, mení niečo
čo uvidí jeho vlastná sada testov (ak ju spustí) a nikto iný.
Je to vedomá cena za to, že plánovacie artefakty nechodia do repozitára.

`make` má k tomu 42 targetov a delia sa na dve jasné polovice.
Brány padajú (`lint`, `test`, `theme-gates-no-build`, `test-postgres`
`test-mariadb`, `migrate-defaults`, `analyze`, `mago-lint`, `mago-guard`
`core-export-check`, `resp-export-check`, `catalogue-check`, `modules-install`
`mark-smoke`, `clickhouse-smoke`, `dist-check`, `dist-modules-check`
`dist-profile-test`, `gallery-build`, `security-audit`, `dependency-audit`
`lekalo-check`, `lekalo-adapter-test`, `lekalo-module`, `workspace-audit`)
merania nikdy (`kernel-size`, `core-export`, `publish-core`, `resp-export`
`publish-resp`, `mago-modules`, `registry`, `assets`, `lekalo-verify`
`lekalo-reports`, `lekalo-doctor`, `impact-report`, `gates`, `help`
`install`, `dev`, `mago-spike`).
To rozdelenie je v tomto strome pravidlo, nie náhoda:
brána
ktorá padá na číslo, ktoré nikto netriedil
padá prvý deň a ignoruje sa na tretí.

---

## Časť III > Tri miesta, kde sa to isté vlastnilo dvakrát

**1.
`mago guard` a `KernelCouplingTest` tvrdia to isté pravidlo.**
Jedno pravidlo, dvaja vlastníci.
Guard je pritom prísnejší
na nezmenenom strome našiel 8 nálezov v `AuthMiddleware.php`
a `RateLimitMiddleware.php`
kde jadro dosiahlo na `Modules\Outbox\…`
cez inline FQCN za `class_exists()`
a test ich nemal, práve preto, že to nie sú `use` riadky.
Test zato drží ledger a klasifikuje hrany (M/C/G).
Guard vidí viac, test si pamätá rozhodnutia.

**2.
`mago analyze`
a `phpstan` sa pýtajú na to isté a odpovedajú rôzne silno.**
Analyzér je dnes čítanie:
nad katalógom vydá stovky nálezov a väčšina z toho je konfigurácia
a inferencia, ktorú `phpstan` s `bootstrapFiles` rieši.
Jeho obhajobou je pritom niečo, čo `phpstan` nevie
auto-vivifikácia poľa v teste, ktorú level 9 prehliadne.
Cenou je druhý scope, ktorý sa musí držať v zhode
`MagoScopeContractTest` existuje presne preto
aby cesty `mago.toml` a `phpstan.neon` nemohli ticho odísť od seba.

**3.
Veci, ktoré boli doslova skopírované, dnes vlastní registrári.**
`toolchain.json` drží verziu, target a sha256 pre mago `1.60.2`
lekalo `v1.2.0` a ClickHouse `26.10.6.18`.
`ToolchainRegistryContractTest` porovnáva tie hodnoty s `needles`
v súboroch, ktoré ich naozaj používajú
a `make gates` vypíše celý registrári.
Zoznam brán tak už nežije na štyroch miestach
má jedného vlastníka a test, ktorý skontroluje obe strany.

---

## Časť IV > Dve diery, ktoré mapa ukázala a ktoré sa medzitým zavreli

Prvá:
**model a kód porovnáva adaptér, nie už len test.**
`lekalo.lock` stále nemá zapísaný adaptér
ale `adapters/php-nativa/` model z kódu skladá
a `make lekalo-adapter-test` overí jeho manifesty aj konformnú bateriu.
Kontrakty `ModelPayloadContractTest`, `ModelReferenceContractTest`
a `SecurityEventPayloadContractTest` zostávajú druhý pohľad na tú istú väzbu.

Druhá:
**openspec má cestu ku kódu.**
`ScenarioTestBindingContractTest` číta z kánonických specov `PINS:`
a každý scenár buď menuje test, alebo povie, prečo test nemá.
Dnes je v `openspec/specs/` 355 scénarov, všetky s tou väzbou.
Scénar tak prestal byť textom pre človeka
a stal sa z neho záznam o tom, kde je pravda.

Obe diery sú jedna téma:
**dátové vrstvy
ktoré sa porovnávajú s kódom.**
Mapa ich našla a strom ich zavrel.
To, čo zostáva, je cena dvoch pohľadov na tú istú väzbu.

---

## Časť V > Čo z toho vyplýva pre prispievateľa

Lokálne prejde päť príkazov a v CI ich beží šestnásť.
`boot`, `dist`, `test-postgres`, `test-mariadb` a `mark-smoke`
sa lokálne púšťajú len vtedy, keď máš dôvod:
bootovaný panel na temp databázach,
klon z `HEAD`
a dve reálne databázy sa nedajú skrátiť na `make test`.

Praktická mapa:

```
make lint && composer phpstan     # typy a syntax nad jadrom
composer test                     # správanie, aj katalógové testy
composer cs-fix-dry && composer rector-dry
openspec validate --all           # scénare a zmeny
make lekalo-check                 # model, celý a po moduloch
make mago-lint && make mago-guard # katalóg + hranica jadra
```

Keď padne niečo z toho, je to jedna z otázok z Časti I.
Keď padne niečo v CI, čo lokálne nebeží, je to jedna z tých piatich
ktoré treba pustiť vedome.

---

## Reprodukcia

```
openspec list && openspec validate --all
openspec list --specs
make lekalo-check
make mago-lint && make mago-guard && make mago-modules
sed -n '/^jobs:/,$p' .github/workflows/ci.yml | grep -c '^  [a-z][a-z0-9_-]*:$'  # 16
ls .agents/skills | wc -l                                   # 42
ls tests/Architecture/*.php | wc -l                         # 27
grep -h '^#### Scenario:' openspec/specs/*/spec.md | wc -l  # 355
```

---

## Záver

Šesť nástrojov, každý s jednou otázkou, vyzerá ako šesť nástrojov navyše.
Lenže keď sa napíšu pod seba, ukáže sa, že tri z nich (openspec
ai-factory, lekalo) hovoria o **dátach** a tri (`phpstan`, `rector`
`php-cs-fixer`, `mago`) o **kóde**
a jediné, čo spája prvú trojicu s druhou, sú PHPUnit kontrakty.
To nie je prebytok nástrojov.
To je jedna väzba a šesť miest, odkiaľ sa na ňu dá pozerať.
Dnes ju drží adaptér na jednej strane a `PINS:` na druhej.
