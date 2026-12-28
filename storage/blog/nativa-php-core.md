---
title: "Nativa PHP Core: jadro, ktoré dokáže, že je odstrániteľné"
date: "2026-10-12"
tags: ["nativa", "php", "architektúra", "moduly", "kernel", "test"]
excerpt: "Kernel-only strom, ktorý drží dve veci naraz: runtime bez jedinej Composer závislosti a moduly, ktoré sa dajú pridať aj preukázateľne odobrať. Čo z toho vyplýva a čo sme museli najprv vyvrátiť."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: true
---

**Nativa PHP Core** je kernel-only strom:
štyri plátky cestujú celé
`Modules\Core`, `Modules\Database`, `Modules\Tooling` a `Modules\KernelTheme`.
Všetko ostatné je modul
ktorý sa do stromu **skopíruje** (`bin/nativa module:add`)
a dá sa **preukázateľne odstrániť** (`bin/nativa module:remove`).
Tento článok je o tom, čo z toho vyplýva:
o pravidlách
ktoré držia hranicu, o meraniach, ktoré ich overujú, a o dvoch veciach
ktoré sme museli najprv vyvrátiť, aby sme im mohli veriť.

## Prečo existuje samostatný strom

Showcase je plná stránka a plná stránka **nemôže** demonštrovať
že niečo je odstrániteľné:
to, na čom by to demonštrovala
je vždy nainštalované.
Tvrdiť „modul je voliteľný"
a mať ho pritom napevno prepojený v jadre je presne tá chyba
ktorá sa v produkcii prejaví ako 500 na každej stránke po tom
čo niekto vypne modul, ktorý „sa predsa nepoužíva".

Kernel-only strom je preto testovacia pomôcka aj architektonické tvrdenie.
Import z 2026-10-11 doň priniesol `src/Modules/Core`
a `src/Modules/Database` **verbatim**
nič sa neupravovalo.
Import, ktorý začne „opravovať veci", je fork a fork už nevie povedať
čo robil originál.
Spolu s kódom tak prišlo aj celé prepojenie showcase
desiatky `use Modules\<X>\…` v jadrových súboroch.

Zvyšok práce je odstraňovanie tých hrán
a zapisovanie každej z nich, vrátane tej, ktorá sa neodstráni
ale prevedie na kontrakt.

## Pravidlo hranice

> Súbor jadra nesmie importovať modul. Modul smie importovať jadro.

Znie triviálne, ale je to jediné pravidlo, ktoré drží celý model pokope.
Rozhranie, ktoré potrebuje modul, patrí modulu
nie jadru.
Jadro vlastní routing, dvojicu request/response
middleware pipeline aj jeho discovery, migrátor runner
SQLite connection manager, resolver assetov
chybové stránky a textové SEO plochy (`/robots.txt`, `/sitemap.xml`)
degradované na to, čo dokážu odpovedať s **ničím** nainštalovaným.

Jadro dnes vlastní aj jednu tému, ktorá má jediný ručne písaný list.
`kernel.css` sa inlinuje a žiadny build k nemu netreba.
Stránka, ktorú vykreslí, je platná a jednoduchá.
To je rozdiel medzi „funguje" a „je navrhnutá"
a je čestnejšie ho priznať než zamaskovať.

## Porty: neprítomnosť je platná odpoveď

Prvá z hrán, ktorá sa neodstranila, ale prevedela, je shell port.
Meno stránky, aktívna téma, predvolené locale
zoznam jazykov a navigačné menu už nechodia z modulov
prichádzajú z portu `ShellContextProvider`
ktorý jadro **objaví** cez atribút `#[AsShellContextProvider]`.
Ak nie je nainštalovaný **žiadny** provider, strom sa aj tak vykreslí.

To je najdôležitejšia časť návrhu:
`null` nie je chyba, je to odpoveď.
Tá istá schéma sa opakuje pri autentifikácii
rate limitera a prekladaní locales
port vlastní jadro, implementácia prichádza s modulom.

## Katalóg modulov a životný cyklus

Dva adresáre, dva rôzne svety:

- `modules/` je **katalóg** : commitnutý, 43 slices, text;
- `src/Modules/<Name>` (okrem štyroch jadrových) je **nainštalovaná kópia**
  operatorský stav, ktorý je v `.gitignore`, presne ako databázový súbor.

Bez tohto rozlíšenia by každé `module:add` stage-ovalo runtime stav
do histórie jadra a tvrdenie „kernel-only strom" by zhnilo jeden commit
za druhým.

Nástroj `bin/nativa` je naschvál čisté PHP bez závislostí
to, čo spravuje moduly, musí bežať aj tam, kde `vendor/` nemusí existovať.
A práve tam sme našli prvú skutočnú chybu
`ModuleInstaller::copyTree()` nikdy nevytvoril cieľový adresár
a iterátor vydáva obsah slice v poradí **readdir**.
Slice, ktorého koreň obsahuje súbor skôr než adresár
teda odovzdal ten súbor vo chvíli, keď cieľ ešte neexistoval.
Na jednej stanici test prešiel, v CI padol
a to je definícia chyby, ktorá sa nedá odchytiť testom
ktorý beží len na jednom súborovom systéme.
Opravené v kontrakte:
`copyTree()` najprv vytvorí cieľ, potom kopíruje.

## Inštalácia modulu

Inštalácia nie je `composer require`.
Katalóg je súčasť stromu a `module:add` z neho kopíruje slice
do `src/Modules/<Name>/`, kde ho runtime objaví pri ďalšom requeste.
Preto funguje aj v exporte bez `vendor/`,
a preto sa nedá nainštalovať modul, ktorý v katalógu nie je.

```sh
php bin/nativa module:list          # katalóg a nainštalované slices
php bin/nativa module:add Blog      # skopíruje slice, vyčistí page cache
php bin/nativa migrate              # založí tabuľky a seedované riadky
```

Poradie je dôležité.
`module:add` nespúšťa migrácie, takže tabuľky modulu vzniknú až druhým krokom.
Web medzitým odpovedá, ale stránky, ktoré potrebujú databázu,
narazia na chýbajúcu tabuľku.

Závislosti sa neriešia otázkou.
`module:add` najprv prečíta `use` riadky kandidáta
a zloží zoznam závislostí.
Ak v ňom chýba modul, ktorý nie je nainštalovaný ani v katalógu,
príkaz skončí s exit 1 a neskopíruje nič.
To isté pravidlo platí v paneli na `/mark/settings/modules`,
kde neúplný zoznam ponúkne **Install with dependencies**.
Na CLI ten istý plán vystaví prepínač:

```sh
php bin/nativa module:add Blog --with-dependencies
```

Závislosti sa skopírujú pred modulom, ktorý ich importuje.
Ak neskoršia kópia zlyhá,
odstránia sa slices, ktoré vytvoril tento príkaz,
a chyba ostane tá pôvodná.

Odobrať modul je rovnako explicitné:

```sh
php bin/nativa module:remove Blog          # odmietne, ak ho iný modul importuje
php bin/nativa module:remove Blog --force  # odstráni slice, dáta ostanú
```

`module:remove` zmaže kód, nie dáta.
Databáza v `storage/data/` a nahraté súbory ostanú na mieste
a príkaz vypíše, čo ponechal.

Úprava modulu sa testuje z katalógu, nie z nainštalovanej kópie.
`module:add` totiž neprepíše existujúci slice,
takže bez obnovenia by test bežal nad starou kópiou.
Na to slúži jeden príkaz:

```sh
php bin/nativa module:reinstall Blog
```

Nová kópia sa najprv pripraví vedľa slices
a až potom sa nainštalovaná kópia premenuje bokom.
Keď sa výmena nepodarí,
predchádzajúci slice ostane alebo sa vráti späť.
Importujúci modul reinstal neblokuje,
pretože sa nahrádza ten istý namespace.
Odstránenie naďalej blokuje,
lebo po ňom jeho cieľ naozaj zmizne.

## Nulová závislosť runtime > a ako sme ju vyvrátili

Hlavné tvrdenie jadra je, že runtime má **nula** Composer balíkov.
`src/init.php` preto inštaluje vlastný PSR-4 fallback autoloader
pre strom bez `vendor/`.
Aby to nebolo len tvrdenie, má CI job
ktorý naschvál **nerobí** `composer install`:
keby ho robil
nikdy by tú vlastnosť neotestoval.

Ten job tvrdenie vyvrátil.
`Router::scanDirectory()` volal `class_exists()`
na každý súbor v action adresároch
čím sa **rodič** každej triedy stal load-time závislosťou *routingu*.
Jadro vtedy viezlo `MigrateCommand` a `ServeCommand`
ktoré dedili z `symfony/console`
čo je **dev** závislosť.
Tie dve triedy sú dnes preč ako mŕtvy kód
ale modulový `GenerateImagesCommand` je živý dôvod, prečo guard zostáva.
Checkout bez `vendor/` vtedy odpovedal **500 na každú požiadavku**, vrátane `/`.

Riešenie je prevzaté z upstreamu
`Router::mayDeclareRoute()` prečíta súbor **ako text** a preskočí ho
ak v ňom nie je token `#[Route(`
skôr než sa nejaká trieda načíta.
Je naschvál zhovievavý
v smere vynechania (falošný pozitív stojí jedno reflexné čítanie
falošný negatív by ticho zahodil reálnu routu).
Namerané po oprave, v stromoch bez `vendor/`:
`/`, `/sitemap.xml`
`/robots.txt`, `/docs` → **200**; `/nope` a `/mark` → **404** (nikdy 403
admin je modul); `module:add` → `200` → `module:remove` → `404`
a to aj so **42 nainštalovanými modulmi**.

## Export a profil

Strom nie je fork showcase
je jeho **zdroj pravdy** pre jadro.
Dve exportované kópie z neho skladá `bin/build/export-core.sh`
a každá má vlastný profil, ktorý hovorí, čo vezie a čo zahodí.
`bin/export/core/` stavia verejný `nativa-core`
a `make core-export-check` ho zostaví, načíta jeho registry
spustí lint a jeho vlastnú PHPUnit suitu.
`bin/export/resp/` stavia klientsky `nativa-resp`
a `make resp-export-check` ho overí rovnako, aj s migráciami.
Profil je jediné miesto, kde sa rozhoduje, čo z jadra odíde
a export sa reže z commitu, nikdy z pracovného stromu.
Ručná úprava v exportovanom strome sa stratí pri ďalšom exporte.
To je vlastnosť, nie náhoda.

## Čo dnes meriame

| plocha | stav |
|---|---|
| súbory PHP v jadre | 85 v `Core` (10 750 riadkov), 28 v `Database` |
| katalóg / nainštalované | 43 slices / 42 nainštalovaných |
| veľkosť jadra | 541 750 B / 113 súborov (`make kernel-size`) |
| brány | 42 `make` targetov, z toho 25 padá |
| CI | 16 jobov |
| build tém | 15 bundle v `public/dist` |

Kernel-only suita si pritom zaslúži vlastnú poznámku
je to **iný strom** (žiadne nainštalované slices), takže testy
ktoré menujú triedu voliteľného modulu, patria k modulu
nie do `tests/`.
`tests/` je totiž v scope PHPStanu a `modules/` nie je.
Presne táto hranica raz zhodila CI na piatich chybách `unknown class`
ktoré neboli chybou v kóde, ale chybou v umiestnení testu.

## Poučenia, ktoré stáli za to

Tri veci, ktoré sme si museli namerať, nie vymyslieť:

1. **Gate, ktorý nemôže zlyhať, je horší než žiadny.** `make lint` končil
   `|| true`
     vypísal každú syntaktickú chybu a skončil s `exit 0`. A
   `cs-fix-dry` bez konfiguráku si config *vytvoril* a zapísal do
   `.gitignore`: „dry run", ktorý mení strom.
2. **Predvolená odpoveď nie je dôkaz.** `php -S` s opcache (CLI SAPI ju má
   zapnutú) obsluhoval kód, ktorý už na disku nebol
     oprava vyzerala ako
   no-op, kým sa server nereštartoval.
3. **Lokálne zelené meranie je výpoveď o lokálnom prostredí.** „Anonymné"
   `git ls-remote` na privátny repozitár u nás uspelo
     lebo git config niesol
   `credential.helper = store` a hovor bol autentifikovaný uloženým tokenom.
   S vypnutými helpermi je odpoveď jednoznačná: `Repository not found`.

## Kde to beží

Dnes jadro stojí na šiestich plochách
ktoré odpovedajú bez jedinej Composer závislosti, s katalógom modulov
ktoré sa dajú pridať aj odobrať, a s CI
ktoré to všetko skúša na **čerstvom** checkout-e
teda v tom tvare, ktorý je naozaj kernel-only.
Zdrojový strom je malý, čitateľný a jeho najzaujímavejšia časť nie je to
čo obsahuje, ale to, čo dokáže **neobsahovať**.

