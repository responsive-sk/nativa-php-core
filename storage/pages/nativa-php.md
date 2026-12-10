---
title: "Nativa PHP"
published: true
translation: "nativa-php"
questions: false
seo_title: "Nativa PHP: modulárny PHP CMS s jadrom len z kernelu"
seo_description: "Modulárny PHP CMS, ktorého jadro je len kernel: štyri moduly, nula Composer balíkov v runtime, osem tém a admin na /mark. Každé tvrdenie má v repozitári súbor a riadok."
---

Nativa PHP je modulárny PHP CMS.
V základe beží jadro bez modulov
a všetko ostatné, teda stránky, blog, používatelia, nastavenia a admin,
sa pridáva príkazom `bin/nativa module:add` a odoberá príkazom
`bin/nativa module:remove`.
Nie je to ďalší framework s vrstvami, ktoré treba obchádzať:
je to strom, ktorý sa dá prečítať celý,
a každé tvrdenie nižšie má v repozitári súbor a riadok.

## Jadro sú štyri moduly

- **Core**: HTTP kernel, routing, middleware, layout, asset resolver, chybové stránky.
- **Database**: connection kontrakt, driver seam, dialekt, migrátor.
- **Tooling**: správa modulov, importuje ju `bin/nativa` a testy, nikdy request.
- **KernelTheme**: predvolená prezentácia, ktorá zostáva v strome ako fallback.

Z toho vyplýva pravidlo, na ktorom celý strom stojí:

> Súbor jadra nesmie importovať modul. Modul môže importovať jadro.

Markdown nie je jeho súčasť: renderer je modul (`modules/Markdown`),
v `src/` nie je žiadny `MarkdownRenderer.php`.

## Čo sa dá overiť, nie len sľúbiť

**Štartuje bez `vendor/`.**
`composer.json:14-22` neuvádza v `require` ani jeden balík, len PHP rozšírenia.
`composer install` je vývojový nástroj, nie podmienka behu.

**Odobratie je meranie.**
Inštalácia sa nedá prepísať
(`src/Modules/Tooling/ModuleInstaller.php:55`)
a bežiaca kópia sa meria proti katalógu hashom po súboroch, nie dojmom
(`src/Modules/Tooling/ModuleCatalog.php:285-297`).

**Neprítomnosť je platná odpoveď.**
Kernel-only strom odpovie 200 na `/`, `/robots.txt` a `/sitemap.xml`
a 404 na `/docs`, `/nope` a `/mark`, pričom `/mark` preto,
že admin je modul, a preto 404 a nie 403 ani 500
(`tests/Boot/KernelOnlyBootTest.php:46-64`).

**Hranica je vynútená dvakrát.**
`tests/Architecture/KernelCouplingTest.php` číta `use` riadky kernelu
a `make mago-guard` chytí aj inline FQCN a `::class`
(`mago.toml:196-211`).
Kompozičný koreň menuje moduly zámerne a za `class_exists()`,
to je jediná výnimka a je pomenovaná.

**Jeden databázový šev, tri enginy.**
`src/Modules/Database/Infrastructure/Persistence/Driver.php:22-26`
je uzavretý enum: SQLite drží súbor na modul,
PostgreSQL schému na modul, MariaDB databázu na modul.

## Modul, nie refaktor

```sh
php bin/nativa module:add Blog
php bin/nativa module:remove Blog
```

Pridanie skopíruje slice do `src/Modules/Blog`, odobratie ho odstráni
a dáta modulu nechá na mieste a vypíše ich.
`module:add` nič nekopíruje, keď chýba závislosť,
a `module:remove` nechá slice nedotknutý, kým ho importuje iný modul.

## Osem tém a jeden admin

Každá téma je kompletný modul: trieda Theme, vlastné CSS a JS, testy.
Boson, Erik, Griffe, Iskra, Jednotka, Mono, Nativa a Ohniva.
Galéria v [nativa-themes](https://evan70.github.io/nativa-themes/)
ukazuje tú istú stránku v každej z nich.
Téma je nastavenie v `/mark` → Settings, nie zásah do kódu.

Admin za `/mark` je Moonshine: dashboard, články, editor a používatelia.

## Spustenie

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
php bin/nativa module:add Pages
php bin/nativa user:operator
```

Prvý request alebo `migrate` postaví databázy prázdne,
preto je prvý administrátor samostatný príkaz.
Nativa vyžaduje PHP 8.5.12+ a testuje sa na 8.5.

## Kam ďalej

- [Dokumentácia](/docs): jadro, moduly a témy.
- [Články](/blog): rozhodnutia s odkazom na konkrétny súbor a commit.
- [GitHub](https://github.com/responsive-sk/nativa-php-core): celý strom je verejný.
- [Kontakt](/contact): otázka alebo projekt.
