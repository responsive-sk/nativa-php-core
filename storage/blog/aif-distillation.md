---
title: "aif-distillation: z repozitára, ktorý agent nedočíta, skill, ktorý otvorí"
date: "2026-12-01"
version: "1.0.0"
tags: ["ai-factory", "skills", "distillation", "agents", "nativella"]
excerpt: "Nativella je desať podprojektov v štyroch jazykoch a agent má odpovedať na jednu otázku o okne. aif-distillation je skill, ktorý z takéhoto zdroja spraví operačný balík: SKILL.md, references, examples a source map, ktorá prizná, čo zdroj nehovorí."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Nástroje"
published: true
---

Nativella je jeden repozitár
a v ňom desať podprojektov.
Runtime v Ruste, ktorý drží PHP v procese aplikácie
a odpovedá oknu priamo, bez web servera a bez portu.
Tauri shell s oknami, menu, tray ikonou a globálnymi skratkami.
PHP balík s `Nativella\Window`, `Dialog` a `Menu`.
Symfony bundle a Laravel provider.
Tri demá, dve z nich s Doctrine.
Android a iOS build.
`static-php`, kde sa PHP kompiluje ako statická knižnica.

Otázka, ktorú agent dostane, je pritom malá:
„spusti túto PHP aplikáciu ako desktopovú“.
Odpoveď na ňu leží v troch zo štyroch vrstiev
a v zvyšných siedmich podprojektoch neleží vôbec.

Agent, ktorý prečíta celý repozitár, minie kontext na mobilný build
a na `static-php`, aby zistil, že potreboval `nativella:run`
a jednu položku v `Cargo.toml`.
Druhýkrát to prečíta znova, pretože session sa zavrela.

`aif-distillation` je skill, ktorý z tohto zdroja spraví to, čo agent
naozaj potrebuje: operačný balík, ktorý sa načíta v momente,
keď otázka zaznie, a povie mu, čo urobiť, v akom poradí
a čo je chyba.

## Skill, nie výpis

Rozdiel je v tom, komu je text určený.

Zhrnutie hovorí čitateľovi, čo zdroj obsahuje.
Skill hovorí agentovi, čo má spraviť:
kedy sa aktivovať, aký výstup sa od neho čaká, aké rozhodnutie
urobiť pri ktorej situácii a čomu sa vyhnúť.
Preto destilácia nekopíruje odseky, ale prekladá ich
na pravidlá, heuristiky, kontrolné zoznamy a pomenované zlyhania.

Vstupom je súbor, priečinok alebo URL, jeden či viac.
Výstupom je priečinok pod `.agents/skills`,
teda tam, odkiaľ sa skilly načítavajú,
a v tomto strome to je štyridsaťdva priečinkov, ktoré nie sú v gite.
`.agents/` je interný nástroj, nie súčasť produktu,
a `AGENTS.md` to hovorí ako pravidlo osem:
destilovaný skill nevstupuje do commitu ani do pull requestu.
Je to nástroj pre toho, kto pracuje v klone, nie artefakt pre toho,
kto si strom stiahne.

## Jeden skill alebo viac

Predvolený režim je jeden balík.
`--split` povie, že zdroj obsahuje viac samostatných úloh,
a `--split-by` vyberie, podľa čoho sa delia:
`auto`, `goal`, `topic`, `workflow` alebo `audience`.

Pri Nativelle je správna os cieľ, nie kapitola.
Človek, ktorý sem príde, chce jedno zo štyroch:
spustiť aplikáciu v okne, doplniť natívne UI,
zabaliť ju do jedného spustiteľného súboru
alebo skúsiť telefón.
Tomu zodpovedá `--split-by goal` a mená s jedným prefixom,
napríklad `nativella-run-app`, `nativella-native-ui`,
`nativella-build-binary` a `nativella-mobile`.

Delenie podľa kapitol by dalo `nativella-crates`, `nativella-packages`,
`nativella-demos` a to sú názvy priečinkov, nie úlohy.
Dva také skilly by sa aktivovali na tú istú vetu
a robili by tú istú prácu.

Skill preto musí mať vlastný spúšťač.
Keď by dva deti reagovali na jednu požiadavku rovnako,
patria do jedného balíka.
Keď je sada veľká, môže pribudnúť rozcestník,
ktorý deti vymenuje, ale ich referencie nezdvojuje.

Formát je daný: deti sú priamymi deťmi výstupného priečinka,
nie vnútri spoločného rodiča.
Runtime objavuje skilly ako susedov, nie ako strom.

## Čo v balíku je

```text
<output-root>/<skill-name>/
├── SKILL.md
├── references/
│   ├── SOURCE-MAP.md
│   ├── CORE-PRINCIPLES.md
│   ├── WORKFLOW.md
│   └── CHECKLISTS.md
├── examples/
│   ├── REQUESTS.md
│   └── code-patterns.md
└── scripts/
    └── <helper>
```

Nie každý balík má všetkých sedem súborov.
Malý zdroj má menej, prázdne priečinky sa nezakladajú,
skript pribudne len vtedy, keď workflow potrebuje opakovateľné
spracovanie.

`SKILL.md` je krátky a odpovedá na tri otázky:
čo skill robí, kedy sa použije a aký výstup má vzniknúť.
To musí byť pri vrchu súboru,
ktorý si človek prečíta bez toho, aby otvoril zdroj.
Popis začína slovesom a hovorí, čo skill kontroluje,
vylepšuje, generuje alebo overuje.

Referencie nesú hustotu.
`WORKFLOW.md` má poradie krokov, `CHECKLISTS.md` to, čo sa dá
odškrtnúť, `CORE-PRINCIPLES.md` dôvody, prečo je poradie také.

Príklady nesú rozhodnutia.
Ak zdroj učí programovať, balík má vlastné ukážky pred zmenou
a po nej, nie odkopírované riadky zo zdroja.
Originálny príklad je povinný, nie dekorácia:
chýbajúce adaptované ukážky sú chyba, ktorá sa opravuje
pred dokončením, a to aj vtedy, keď sa zdroj citovať nedá.

## Výstup na Nativelle

Zdroj sa destiloval raz, do štyroch priečinkov.
Šestnásť súborov, 1638 riadkov a ani jeden skript.

- `nativella-run-app`: aplikácia má bežať v okne,
  pravidlá v `RUNTIME-CONTRACT.md`, ukážka v `requests.md`.
- `nativella-native-ui`: pribudne okno, menu alebo súborový dialóg,
  pravidlá v `API-SURFACE.md`, ukážka v `menus-and-windows.md`.
- `nativella-build-binary`: z aplikácie má byť jeden spustiteľný súbor,
  pravidlá v `SHIPPING.md`, ukážka v `build-and-release.md`.
- `nativella-mobile`: aplikácia má ísť na telefón,
  pravidlá v `MOBILE-CONTRACT.md`, ukážka v `apk-and-ios.md`.

Skript nemá ani jeden z nich a je to rozhodnutie:
práca je poradie príkazov, nie transformácia súborov.
`static-php` sa v balíkoch nespomína vôbec,
lebo `nativella build` je hotový príkaz
a kompilácia PHP patrí údržbe runtime.

Source mapy nesú revíziu `485ef68` a licenciu MIT.
Pokrytie v nich je zároveň hranica medzi deťmi:
`nativella-run-app` necháva `mobile.md`, `updates.md` a `building.md`
susedom a `comparison.md`, `development.md` a `custom-php.md`
označí ako nepokryté, lebo na spustenie aplikácie netreba.

## Source map, ktorá prizná diery

`references/SOURCE-MAP.md` je miesto, kde destilácia hovorí o sebe.
Zapisuje druh zdroja, kde sa dá nájsť, revíziu či digest,
a licenčné podmienky v jednej zo štyroch hodnôt:
`known`, `unknown`, `not-applicable`, `redacted`.
Rozporné podmienky sa zapíšu, nie rozhodnú.

Ten súbor je aj zoznam pokrytia.
Ku každej téme, ktorú zdroj učí, patrí ukážka,
alebo veta, prečo ukážku nepotrebuje.
Bez toho sa dá balík, ktorý prešiel cez tri kapitoly z dvadsiatich,
vydávať za celý.

Chýbajúce podmienky neblokujú lokálnu destiláciu
a nič neudeľujú.
Lokálna práca nie je publikovanie,
publikovanie je samostatné rozhodnutie vlastníka zdroja,
a destilácia ho neurobí za neho.

Keď sa identifikátory do výstupu nesmú dostať,
`--redact-source-map` vynechá source mapu
a všetky sekcie s ňou:
presné názvy, URL, lokálne cesty ani odkazové definície sa nepíšu,
pokrytie sa overí interne.
Pri `--update` sa existujúca neprázdna mapa nechá tak,
pokiaľ ju človek nechce odstrániť sám.

## Dve strany jednej hranice

Tento strom už Nativellu pozná zvnútra.
`modules/Nativella` je modul, ktorý drží endpoint `/_nativella/event`,
prijíma udalosti runtime a odpovedá `204`,
lebo to je potvrdenie, ktoré protokol očakáva.
Jadro si nechalo jediné: `Request::isNativellaInternalRequest()`.

Je to presne ten druh faktu, ktorý patrí do skillu.
Runtime nemá session, z ktorej by vyrobil CSRF token,
a stránka, ktorá token má, nemá marker `NATIVELLA_INTERNAL`.
Bez tejto vety každý pokus skončí na `403`
a runtime to zapíše do logu.
Kto to raz zažil, ten to už nehľadá v zdrojáku.

Skill preto nemá opisovať Nativellu,
má povedať, kde je hranica medzi runtime a aplikáciou,
ktorá v ňom beží.
Na jednej strane je okno a udalosť, na druhej route a odpoveď.
Aplikácia nemá mintovať token pre cudzí proces
a runtime nemá volať chránenú cestu.

## Čo destilácia odmieta

Odmieta päť vecí a je to v skille napísané, nie domyslené.
Nepublikuje zdroj ani skill, neinštaluje skill inam,
netrénuje model, nekopíruje celú knihu
a nerobí právne rozhodnutie o opakovanom použití.
Nezavádza ani novú povinnú právnu bránu:
nerozhodnutá licencia zostáva vlastníkovi.

V neinteraktívnom behu, teda v subagentovi alebo s `HANDOFF_MODE=1`,
sa nepýta. Predvolené hodnoty použije len na voliteľné veci
a potrebnú voľbu vráti ako zablokovanú,
nie ako domnienku.
Ticho zvolený rozsah je horší než zastavená práca.

## Kedy je balík hotový

Overenie nie je čítanie. Je to zoznam.

Meno sedí na `^[a-z0-9]+(?:-[a-z0-9]+)*$`, bez bodky, bez cesty,
bez vyhradeného prefixu `aif-`.
Popis sa dá vložiť do odpovede na otázku „čo robíš“.
`SKILL.md` hovorí, čo, kedy a aký výstup, a to pri vrchu.
Referencie sú husté a dajú sa prelistovať.
Príklady demonštrujú rozhodnutie, nie náladu.
Pokrytie je zapísané v source mape.
Každé dieťa v split sade má vlastný spúšťač.

Najčastejšia chyba, ktorú to zachytí, je `code-patterns.md`,
ktorý ukáže päť tém a referencie tvrdia dvadsať.
Vtedy sa balík nerozširuje o ďalšiu vetu, ale o ďalší súbor.

Na Nativelle by to bol súbor o okne, o menu, o súborovom dialógu,
o skratkách a o tom, čo sa deje pri `nativella build`.
Nie preto, že zdroj je veľký, ale preto, že tie veci sa robia inak.

## Jedna veta

Skill je tvrdenie o tom, kedy má agent konať.
Destilácia je miesto, kde si to tvrdenie zaslúži zdroj,
revíziu a priznanú medzeru.
