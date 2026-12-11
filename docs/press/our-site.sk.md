# Nativa PHP > text našej stránky (SK)

Kópia pre web. Každé číslo v texte má vlastníka v strome a
`tests/Content/SiteCopyFactsTest` ho porovnáva s tým vlastníkom.
Keď sa číslo pohne v kóde, tento text zmeniť v tej istej zmene.

## Hero

Kernel-only PHP CMS

CMS, ktorého jadro je len kernel.

Nativa PHP je modulárny PHP CMS: v základe beží jadro bez modulov,
a všetko ostatné, teda stránky, blog, používatelia a nastavenia,
sa pridáva a odoberá ako modul.

Pre PHP vývojárov a malé agentúry,
ktoré už nechcú lepiť WordPress alebo Drupal z pluginov.

- kernel-only jadro
- SQLite, PostgreSQL, MariaDB
- 8 tém a Moonshine admin

## Absence is an answer > Kernel, ktorý sa dá zmerať

Nativa nie je klasické CMS: jadro je len kernel a všetko ostatné je modul.
Poradie nižšie nie je marketing:
každý panel je meranie s cestou k súboru v repozitári.

### 01 > Naštartuje bez vendor/

Runtime nemá ani jeden Composer balík, len PHP rozšírenia
(composer.json:14-22).
Composer install je vývojový nástroj, nie podmienka behu:
CI job najprv overí, že vendor/ neexistuje
(`test ! -d vendor`, .github/workflows/ci.yml:1091),
a potom ten istý strom obsluhuje cez HTTP.

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

### 02 > Odobratie je meranie, nie tvrdenie

Fixture modules/Scratch: jedna route a nula importov mimo jadra.
Celý cyklus prejde cez HTTP, nie cez internú službu,
a keďže je to fixture, hovorí o mechanizme,
nie o tom, že každý modul je taký jednoduchý.

```sh
php bin/nativa module:add Scratch
curl -s -o /dev/null -w '%{http_code}' localhost:8000/scratch
php bin/nativa module:remove Scratch
curl -s -o /dev/null -w '%{http_code}' localhost:8000/scratch
```

To isté meria test (tests/Modules/ModuleLifecycleTest.php:103):
spočíta md5 každého súboru stromu pred a po cykle add, request, remove
a vyžaduje rovnaký hash („Round trip must leave a byte-identical tree.“).
Odmietnutia sú súčasťou kontraktu:
module:add nekopíruje nič, keď chýba závislosť („Nothing was copied.“).
module:remove nechá slice nedotknutý, kým ho importuje iný modul
(„The slice is untouched.“).
Dáta modulu sa pri odobratí nikdy nemažú, vypíšu sa.

### 03 > 404 je odpoveď, nie 500

Kernel-only strom odpovedá cez HTTP takto
a to je celý zoznam, nič sa nedopočítava
(.github/workflows/ci.yml:1153-1161).
Kernel vlastní port aj registry, ktorý implementácie hľadá.
Keď nie je nainštalovaná žiadna, registry vráti nič
a povrch sa zúži na to, čo kernel vie povedať sám.
`null` tu nie je chyba (src/Modules/Auth/Application/Services/AuthProviderRegistry.php:44).

    /                200
    /sitemap.xml     200
    /robots.txt      200
    /docs            404
    /mark            404

/docs je modul, preto 404.
/mark je 404 a nie 403: admin je modul
a cesta, na ktorú kernel nemá route, je NOT FOUND.

### 04 > Hranica sa vynucuje dvakrát

`KernelCouplingTest` číta každý `use Modules\…` v súbore jadra
a bez klasifikácie zlyhá; jedna položka má dôvod.
`make mago-guard` vidí to isté spojenie v prvých troch plátkoch aj vtedy,
keď príde ako inline FQCN alebo `::class` konštanta, a nemá baseline.
Kedysi hlásil 8 dosahov do `Modules\Outbox`,
tie sa odstránili v zdroji cez port `SecurityEventSink`, ktorý vlastní kernel.
Report je krátky a každá položka má dôvod.
`COUPLING_LEDGER = [` (tests/Architecture/KernelCouplingTest.php:73)
drží výnimku `G` pre štvrtý plátok
a `UNRESOLVED_EDGES_BASELINE = 0`
(tests/Architecture/KernelCouplingTest.php:92).

Štvrtý plátok má vlastnú výnimku

`KernelTheme` volá `ContentLocaleServices` za `class_exists()`,
takže neprítomnosť modulu je odpoveď.
Mago ju nevidí, lebo jeho perimeter je nad namespace
a jednu triedu z modulu povoliť nevie.
Test ju vidí a drží v ledgeri ako `G`.

Výnimka, ktorá patrí k tejto vete

Composition root src/http.php:216 menuje
`Modules\Security\…\RateLimiter` vedome, za `class_exists()`,
a obe brány tento súbor podľa dizajnu vylučujú.
Presná veta preto znie: jadro nemá importy modulov,
composition root menuje moduly vedome.

### 05 > Tri databázy, jeden enum

Driver je enum s tromi prípadmi: `sqlite`, `pgsql`, `mariadb`
(src/Modules/Database/Infrastructure/Persistence/Driver.php:20-26).
Zvyšok stromu driver nečíta.

- SQLite: jeden súbor na modul
- PostgreSQL: jedna schéma na modul, cez `search_path`
- MariaDB: jedna databáza na modul, prefix `nativa_`

Kernel sú štyri moduly

- Core: HTTP kernel, routing, middleware, layout, asset resolver, chybové stránky
- Database: connection contract, driver seam, dialekt, migrator
- Tooling: správa modulov, importuje ju bin/nativa a testy, nikdy request
- KernelTheme: predvolená prezentácia, ktorá zostáva v strome ako fallback

Markdown je modul: renderer je modules/Markdown,
v src/ žiadny MarkdownRenderer.php nie je.
Kernel markdown nevykresľuje, modul áno.

Nativa vyžaduje PHP 8.5.12+ (composer.json:14-22)
a testuje sa na 8.5 (.github/workflows/ci.yml:143).

## Spustenie, moduly, prvá databáza

Prvý request alebo migrate postaví databázy prázdne,
preto je prvý administrátor samostatný príkaz.

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
php bin/nativa module:add Pages
php bin/nativa module:remove Pages
php bin/nativa user:operator
```

Tá istá voľba sa dá zapísať aj do storage/config/database.json,
ktorý píše panel Nastavenia.
Prednosť má prostredie, potom .env, potom súbor.

## Osem tém a jeden admin

Každá téma je kompletný kernel modul: trieda Theme,
vlastné CSS a JS, testy.
Inštaluje sa cez `php bin/nativa module:add Názov`.

Boson, Erik, Griffe, Iskra, Jednotka, Mono, Nativa, Ohniva.

Iskra je téma so Svelte: PHP vykreslí stránku,
Svelte dostane jednu interaktívnu vrstvu nad hotovým HTML,
a stránka funguje aj bez JavaScriptu.

Moonshine admin za /mark

Admin rozhranie za /mark: dashboard, články, editor a používatelia.
V galérii je z neho statické design demo:
bez session, bez dát, každý ovládač nečinný.

## Frontend a výkon

Backend je PHP.
Témy v repozitári sú HTML, CSS a TypeScript postavené cez Vite.

- Backend je PHP: kernel aj moduly sú PHP,
  runtime nepotrebuje ani vendor/, ani Node.
- Nástroje, nie runtime: toolchain.json pripína mago 1.60.2 a lekalo v1.2.0.
  Sú to brány kvality nad stromom, nie súčasť behu aplikácie.
- Témy bez frameworku: balíky tém majú v package.json build nástroje
  (vite, typescript, pri Griffe aj lit a chart.js) ako devDependencies.
  Runtime závislosť má jediná téma: mermaid v téme Boson.
- Jedna výnimka, a je to Iskra: tá nesie Svelte ako runtime
  jednej interaktívnej vrstvy, zkompilovaný do jedného súboru.
  Ostatné témy Svelte, React ani Vue nepoužívajú.

## Smer, nie hotový stav > Kam to ide

Toto je plán, nie dodaná funkcia.
Dnes taká téma neexistuje a cieľové skóre ešte nie je namerané,
namerať sa dá až na hotovej téme.

- React: plán
- Vue: plán
- Google PageSpeed 99-100: plán
- Svelte: hotová téma Iskra

## Odkazy

- GitHub: responsive-sk/nativa-php-core
  Zdrojový kód jadra, modulov a tém.
- Dokumentácia: docs/kernel-status.md
  Nameraný stav jadra: čo odpovedá 200 a čo je modul.
- Galéria tém: themes/gallery
  Témy vykreslené naozajstnými štýlmi.

## Kto za tým stojí

Vývoj webov od roku 2012

Nativa PHP vzniká pod responsive.sk.
Rovnaké jadro, na ktorom beží naša vlastná stránka,
dostanete aj s návrhom, nasadením a údržbou,
od jedného modulu po celý web.

- Weby a aplikácie postavené na Nativa PHP
- Vývoj na mieru, od roku 2012
- Nasadenie, migrácie a údržba

## Kontakt

Napíš priamo, na e-mail alebo cez GitHub.
Issues a pull requesty v repozitári čítame priebežne.

Nativa PHP
Modulárny PHP CMS s kernel-only jadrom.
