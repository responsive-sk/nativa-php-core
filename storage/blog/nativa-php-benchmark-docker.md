---
title: "Docker benchmark Nativa PHP proti Laravelu a Symfony ... diel 2: tri databázy, dva servery a sedem ciest"
date: "2027-01-02"
version: "1.0.0"
series: "Nativa PHP benchmark"
series-part: "2"
tags: ["php", "performance", "nativa", "benchmark", "docker", "laravel", "symfony"]
excerpt: "Prvý diel meral tri cesty cez php -S na hoste. Druhý diel tú istú otázku postaví do Docker kontajnerov s pevnými verziami, PHP-FPM, nginx a Apache a tromi databázami. Prináša jedno úplné meranie aj s tým, čo neznamená."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: true
---

## Čo prináša druhý diel

[Prvý diel](/blog/nativa-php-benchmark) porovnal Nativa PHP s Laravelom
a Symfony na hoste cez `php -S`.
Druhý diel drží rovnakú otázku a mení prostredie.
Celý beh beží v Docker kontajneroch s pevnými verziami PHP, webového servera
a databázy.
Pribudli štyri realistické cesty a tri databázové enginy.
Čísla nižšie sú z jedného plného behu z 2027-01-01 nad commitom `3ff8fd44`.
Hostiteľský lab zostáva ako voľba bez Dockeru a jeho čísla do týchto tabuliek
nevstupujú.

## Sedem ciest

Každá strana obsluhuje rovnakých sedem ciest cez svoj front controller.

- `GET /api/ping` vráti JSON `{"pong":true}` a nič nečíta z databázy.
- `GET /bench` vráti jednu malú HTML stránku zo spoločného súboru.
- `GET /db` prečíta jeden riadok `(id=1, value='one row')` z tabuľky
  `bench_item`.
- `POST /api/echo` prečíta JSON telo a vráti ho späť.
- `GET /session` zapíše a prečíta hodnotu v natívnej session.
- `GET /page` vykreslí spoločnú šablónu cez vrstvu aplikácie.
- `POST /api/items` vloží ďalší riadok do tabuľky `bench_page_item`.

Databázové cesty používajú PDO a rovnaké SQL na všetkých stranách.
Merajú teda réžiu requestu a jedného dotazu, nie ORM.
Manifest `bin/lab/bench/docker/routes.json` vlastní metódu, telo, očakávaný tvar
odpovede aj pravidlo mutácie pre všetkých sedem ciest.

## Rovnaké podmienky

- Hostiteľ: AMD Ryzen 9 5900HX, Linux 7.3.9, 16 logických procesorov.
- Docker Engine s Compose v2, každý prechod beží ako samostatný stack.
- Obrazy: `php:8.5.12-fpm-bookworm`, `nginx:1.27.4-bookworm`,
  `httpd:2.4.63-bookworm`, `mariadb:11.4.5`, `postgres:17.2`,
  `composer:2.8.3` a `php:8.5.12-cli-bookworm` pre `oha`.
- PHP: 8.5.12 FPM s rozšíreniami `curl`, `json`, `mbstring`, `pdo`,
  `pdo_sqlite`, `sqlite3`, `pdo_mysql` a `pdo_pgsql`.
- Webové servery: nginx 1.22.1 a Apache 2.4.72 v Debian obrazoch.
- Databázy: SQLite 3.40.1, MariaDB 11.4.5 a PostgreSQL 17.2.
- Laravel: pin `laravel/laravel:13.11.0` a `laravel/framework v13.50.0`.
- Symfony: pin `symfony/skeleton:8.2.99` a
  `symfony/framework-bundle v8.2.3`.
- Nativa PHP: produkčný artefakt z buildu nad commitom `3ff8fd44` bez
  `vendor/`.
- Limity: aplikačný kontajner 1 CPU a 512 MB, databázový kontajner 512 MB,
  loadgen 1 CPU a 256 MB.
- Pracovníci: PHP-FPM 4 statické procesy, nginx 2 procesy, Apache event MPM
  4 pracovníci a 16 vlákien.
- Vlajky: xdebug vypnutý, OPcache zapnutý s `validate_timestamps=0`
  a `memory_limit=256M`.
- Záťaž: `oha 1.17.0`, 4 súbežné spojenia, 5 s warm-up, 7 kôl po 10 s,
  saturácia a striedané poradie.
- Logy: `storage/logs/php-error.log` v Nativa kontajneri smeruje do
  `/dev/null`, aby zápis na disk neovplyvnil meranie.

Všetky tri strany bežia v jednom prechode súčasne a striedajú poradie strán
aj ciest.
Limit 1 CPU a 512 MB platí pre každý aplikačný kontajner rovnako.
Databázový kontajner má vlastných 512 MB.
Nginx a Apache sú v samostatných prechodoch, takže server nie je skrytá
premenná.

## Ako sa meria

Prechod spúšťa `bin/lab/benchmark-docker.sh`.
Skript najprv postaví čistý kontext z `git archive HEAD` a priloží lab modul
`Bench`, seed súbory a build frontendu.
Potom postaví obrazy z pevných tagov a spustí stack pre vybraný engine
a server.
Preflight overí každú cestu, tvar odpovede, druhú návštevu `/session`
a prírastok riadku v `/api/items`.
Stav sa po preflight resetuje a pred každou cestou aj pred každým warm-upom.
Každá strana a cesta dostane 5 sekúnd warm-up a potom sedem kôl po 10 sekúnd
so štyrmi súbežnými spojeniami.
V každom kole sa poradie strán aj ciest otočí.
Z behov berieme medián, minimum, maximum, smerodajnú odchýlku a variačný
koeficient requestov za sekundu.
Latencie p50, p95 a p99 sú mediánom zo siedmich kôl.
Surové JSONy z každého kola nástroja `oha` zostávajú v spoločnom adresári
`$LAB_ROOT/docker/<engine>/<server>/results/` pre všetky strany a cesty.
Rovnaký adresár nesie `result-table.tsv`, `runs.tsv`, `memory.tsv`,
`sizes.tsv` a `environment.txt`.
Pamäť je špička cgroup kontajnera z `memory.peak` a veľkosť je `du -sb`
pred spustením serverov.
Page cache má samostatný prechod.
Nativa v ňom má `PAGE_CACHE=true` a TTL 3600.
Skript odmietne plný beh nad špinavým worktree a smoke beh označí príznakom
`dirty=true`.

Celý beh tvorí osem prechodov, šesť engine a server prechodov a dva
page-cache prechody.
Prebiehal 2027-01-01 od 20:26 do 22:59 UTC a všetkých osem prechodov skončilo
s exit 0.
Na stroji bez Dockeru zostáva `bin/lab/php-benchmark.sh` ako hostiteľská
alternatíva.
Jeho čísla sú z iného prostredia, a preto sa do tabuliek nižšie nemiešajú.

## Výsledky

Prvá tabuľka je detail prechodu MariaDB a nginx.
Každé číslo requestov je medián siedmich behov a latencie sú mediánom p50, p95
a p99 v milisekundách.
Čísla sú zaokrúhlené na jedno desatinné miesto.
CV je variačný koeficient v percentách.
Rozptyl je nízky na čítacích cestách a vyšší na `/page` a `/api/items`.
CV sa v tomto prechode pohybuje od 1,7 do 77,7 percenta.
Pri `/api/items` dosiahol CV 50,8 až 77,7 percenta, preto treba čítať
aj minimum a maximum.
Laravel na `/session` má p99 140,1 ms pri p50 3,6 ms.

| strana | cesta | medián requestov/s | min | max | CV (%) | p50 (ms) | p95 (ms) | p99 (ms) |
|---|---|---|---|---|---|---|---|---|
| Nativa PHP | `/api/ping` | 4 210,4 | 4 138,7 | 4 693,9 | 4,8 | 0,9 | 1,2 | 1,4 |
| Symfony | `/api/ping` | 2 626,2 | 2 578,6 | 3 111,3 | 6,9 | 1,5 | 1,9 | 2,1 |
| Laravel | `/api/ping` | 1 127,6 | 1 081,2 | 1 326,5 | 7,5 | 3,4 | 4,4 | 5,0 |
| Nativa PHP | `/bench` | 4 173,8 | 4 070,8 | 4 601,5 | 4,9 | 0,9 | 1,2 | 1,4 |
| Symfony | `/bench` | 2 639,3 | 2 543,4 | 3 035,5 | 7,3 | 1,5 | 1,9 | 2,1 |
| Laravel | `/bench` | 1 144,5 | 1 096,3 | 1 340,6 | 7,1 | 3,4 | 4,3 | 4,9 |
| Nativa PHP | `/db` | 1 753,4 | 1 699,2 | 1 778,5 | 1,7 | 1,6 | 5,4 | 6,3 |
| Symfony | `/db` | 1 583,4 | 1 459,6 | 1 627,7 | 3,5 | 2,1 | 5,9 | 6,6 |
| Laravel | `/db` | 967,5 | 869,8 | 1 006,9 | 5,3 | 4,0 | 5,2 | 6,1 |
| Nativa PHP | `/api/echo` | 4 422,2 | 4 108,8 | 4 551,5 | 4,0 | 0,9 | 1,1 | 1,2 |
| Symfony | `/api/echo` | 2 788,0 | 2 544,8 | 2 993,8 | 5,9 | 1,4 | 1,7 | 2,0 |
| Laravel | `/api/echo` | 1 228,6 | 1 115,3 | 1 298,2 | 5,9 | 3,2 | 4,0 | 4,5 |
| Nativa PHP | `/session` | 3 886,3 | 3 652,1 | 4 012,2 | 3,7 | 1,0 | 1,3 | 1,4 |
| Symfony | `/session` | 2 385,4 | 2 210,0 | 2 518,4 | 5,1 | 1,7 | 2,0 | 2,3 |
| Laravel | `/session` | 633,6 | 526,1 | 897,6 | 21,3 | 3,6 | 4,6 | 140,1 |
| Nativa PHP | `/page` | 1 746,1 | 650,3 | 1 779,0 | 22,0 | 1,6 | 5,4 | 6,1 |
| Symfony | `/page` | 1 531,6 | 546,7 | 1 565,2 | 28,9 | 2,3 | 6,1 | 6,9 |
| Laravel | `/page` | 904,6 | 690,0 | 961,3 | 9,9 | 4,3 | 5,4 | 5,9 |
| Nativa PHP | `/api/items` | 528,0 | 486,9 | 1 460,3 | 77,7 | 7,5 | 8,9 | 9,7 |
| Symfony | `/api/items` | 605,6 | 495,7 | 1 255,0 | 50,8 | 6,5 | 8,0 | 8,7 |
| Laravel | `/api/items` | 658,6 | 634,6 | 775,8 | 8,3 | 5,0 | 10,0 | 11,1 |

 {{block:chart|bar|Medián /bench (MariaDB + nginx)|Vyšší počet requestov za sekundu znamená vyššiu priepustnosť, preto je vyššia hodnota lepšia. Meraná je trasa /bench v prechode MariaDB a nginx.|Nativa PHP=4 173,8|Symfony=2 639,3|Laravel=1 144,5}}

 {{block:chart|bar|Medián /db (MariaDB + nginx)|Vyšší počet requestov za sekundu znamená viac obslúžených požiadaviek, preto je vyššia hodnota lepšia. Trasa /db prečíta jeden riadok z MariaDB.|Nativa PHP=1 753,4|Symfony=1 583,4|Laravel=967,5}}

 {{block:chart|donut|Podiel /bench requestov (MariaDB + nginx)|Podiel každej strany na súčte mediánov /bench v prechode MariaDB a nginx. Väčší podiel znamená väčšiu časť obsluhy, preto je vyššia hodnota lepšia. Súčet je 100 %.|Nativa PHP=4 173,8|Symfony=2 639,3|Laravel=1 144,5}}

Na čítacích cestách je poradie rovnaké v každom prechode.
Nativa PHP vedie pred Symfony a Symfony pred Laravelom.
Na zápise do `/api/items` je Laravel mierne rýchlejší ako Symfony a Nativa
zaostáva.
Rozdiel je malý a v rámci rozptylu.
Zápisy v MariaDB sa serializujú, takže každá strana čaká na ten istý riadok
a veľká časť kolísania pochádza z databázy.
Na `/api/items` je CV 50,8 % u Symfony a 77,7 % u Nativa PHP.
V kolách 6 a 7 Nativa PHP a Symfony vyskočili na 1 255 až 1 460 requestov
za sekundu a to posunulo medián.
Na PostgreSQL a SQLite je poradie na `/api/items` iné a Nativa PHP je tam
najrýchlejšia.

## Porovnanie databáz a serverov

Tabuľka engine porovnáva mediány `/bench` a `/db` na nginx.
SQLite je na `/db` najrýchlejší, MariaDB je v strede
a PostgreSQL je najpomalší.
Cesta `/bench` databázu nepoužíva, takže rozdiely medzi engine na nej patria
k driftu hosta medzi prechodmi.
Pri `/db` sú mediány PostgreSQL 252,8 až 307,6 requestu za sekundu.

| strana | cesta | SQLite | MariaDB | PostgreSQL |
|---|---|---|---|---|
| Nativa PHP | `/bench` | 4 677,2 | 4 173,8 | 4 354,9 |
| Symfony | `/bench` | 3 117,4 | 2 639,3 | 2 721,8 |
| Laravel | `/bench` | 1 343,6 | 1 144,5 | 1 202,6 |
| Nativa PHP | `/db` | 3 722,2 | 1 753,4 | 307,6 |
| Symfony | `/db` | 2 614,6 | 1 583,4 | 288,0 |
| Laravel | `/db` | 1 221,8 | 967,5 | 252,8 |

 {{block:chart|bar|Medián /db podľa databázy (nginx, Nativa PHP)|Vyšší počet requestov za sekundu znamená viac obslúžených požiadaviek, preto je vyššia hodnota lepšia. Meraná je trasa /db pre Nativa PHP na serveri nginx pre každú databázu.|SQLite=3 722,2|MariaDB=1 753,4|PostgreSQL=307,6}}

Porovnanie nginx a Apache na MariaDB dáva takmer rovnaké čísla na `/db`
a `/session`.
Väčší rozdiel je na `/bench` pri Nativa PHP, 4 173,8 na nginx
a 3 634,4 na Apache.
Laravel je na Apache na `/bench` mierne rýchlejší.
Jeden pár prechodov neizoluje všetok šum, preto je to pozorovaný rozdiel
tohto behu.

| strana | cesta | nginx | Apache |
|---|---|---|---|
| Nativa PHP | `/bench` | 4 173,8 | 3 634,4 |
| Symfony | `/bench` | 2 639,3 | 2 534,0 |
| Laravel | `/bench` | 1 144,5 | 1 191,5 |
| Nativa PHP | `/db` | 1 753,4 | 1 725,7 |
| Symfony | `/db` | 1 583,4 | 1 565,3 |
| Laravel | `/db` | 967,5 | 986,6 |

## Scenár s page cache

Page cache beží pre `/bench` bez databázy.
Nativa má zapnutý modul `PageCache` s `PAGE_CACHE=true` a TTL 3600.
Laravel a Symfony používajú jednoduchú súborovú cache v route a controlleri.
Trasy `/api/ping` a `/db` vracajú JSON a page cache ich neovplyvní.
Preto v tabuľke nie sú.
CV je v oboch prechodoch nízke, od 1,3 do 2,8 percenta.
Nativa na nginx dosiahla 3 681,7 requestu za sekundu a na Apache 3 037,3.

| server | strana | medián requestov/s | min | max | CV (%) | p50 (ms) | p95 (ms) | p99 (ms) |
|---|---|---|---|---|---|---|---|---|
| nginx | Nativa PHP | 3 681,7 | 3 663,9 | 3 802,9 | 1,3 | 1,1 | 1,3 | 1,4 |
| nginx | Symfony | 2 906,0 | 2 870,3 | 2 993,7 | 1,4 | 1,4 | 1,6 | 1,9 |
| nginx | Laravel | 1 266,6 | 1 249,7 | 1 321,9 | 1,9 | 3,1 | 3,8 | 4,2 |
| apache | Nativa PHP | 3 037,3 | 3 006,5 | 3 184,4 | 1,9 | 1,3 | 1,5 | 1,6 |
| apache | Symfony | 2 490,1 | 2 442,9 | 2 591,2 | 2,0 | 1,6 | 1,8 | 2,0 |
| apache | Laravel | 1 157,6 | 1 130,1 | 1 222,9 | 2,8 | 3,4 | 4,0 | 4,4 |

 {{block:chart|bar|Medián /bench s page cache (nginx)|Vyšší počet requestov za sekundu znamená vyššiu priepustnosť, preto je vyššia hodnota lepšia. Meraná je trasa /bench so súborovou stránkovou cache na serveri nginx.|Nativa PHP=3 681,7|Symfony=2 906,0|Laravel=1 266,6}}

V prechode MariaDB a nginx bez cache mala Nativa na `/bench` 4 173,8
requestu za sekundu.
Trasa `/bench` vracia jednu malú statickú stránku, takže render je iba
čítanie súboru.
Réžia cache je pri takejto trase vyššia ako úspora jedného čítania.
Prechody sú samostatné, preto sa čísla medzi tabuľkami porovnávajú opatrne.

## Pamäť a veľkosť

Pamäť je špička cgroup kontajnera v prechode MariaDB.
Číslo platí osobitne pre nginx a Apache, pretože kontajner obsahuje PHP-FPM
aj webový server.
Veľkosť je `du -sb` pred spustením serverov v prechode SQLite a nginx.
Vendor je oddelený stĺpec, aby bolo vidieť, koľko z veľkosti patrí
závislostiam.

| strana | cgroup peak nginx (KB) | cgroup peak Apache (KB) | spolu (B) | súbory | vendor (B) | vendor súbory | PHP súbory |
|---|---|---|---|---|---|---|---|
| Nativa PHP | 38400 | 44224 | 8578008 | 362 | 0 | 0 | 145 |
| Symfony | 43204 | 47748 | 11740705 | 2507 | 10205855 | 2079 | 2279 |
| Laravel | 327192 | 312232 | 30676557 | 6805 | 30072825 | 6740 | 6248 |

 {{block:chart|bar|Cgroup peak pamäte (KB, MariaDB + nginx)|Špička pamäte cgroup kontajnera v kilobajtoch počas prechodu MariaDB a nginx. Nižšia hodnota znamená menšiu spotrebu pamäte, preto je nižšia hodnota lepšia.|Nativa PHP=38 400|Symfony=43 204|Laravel=327 192}}

 {{block:chart|bar|Veľkosť projektu (B)|Veľkosť adresára projektu v bajtoch pred spustením serverov. Nižšia hodnota znamená menší projekt na disku, preto je nižšia hodnota lepšia.|Nativa PHP=8 578 008|Symfony=11 740 705|Laravel=30 676 557}}

 {{block:chart|bar|Veľkosť vendor/ (B)|Veľkosť adresára vendor/ v bajtoch. Nižšia hodnota znamená menej kódu závislostí, preto je nižšia hodnota lepšia. Nativa beží bez vendor/.|Nativa PHP=0|Symfony=10 205 855|Laravel=30 072 825}}

Artefakt Nativa v page-cache prechode má navyše dva moduly a 8 611 971
bajtov v 367 súboroch.
Veľkosti Laravelu a Symfony sa medzi prechodmi nemenia.

## Nativa PHP: čo výsledok ovplyvní

- `Bootstrapper::boot()` beží na každom requeste a spúšťa migrátory
  idempotentne, takže aj `/api/ping` nesie celý boot jadra.
- Discovery cache v `storage/cache/discovery.php` zrýchľuje sken ciest
  a middleware po prvom requeste.
- `PAGE_CACHE` je predvolene vypnutá a zapína ju až modul `PageCache`, nie
  kernel.
- Pri meraní je `opcache.validate_timestamps=0`; vo vývoji môže starý bytecode
  prežiť úpravu súboru.
- PHP-FPM má 4 statických pracovníkov, nginx 2 procesy a Apache event MPM
  4 pracovníkov a 16 vlákien.
- Kernel píše štyri riadky do `error_log` na request.
  V labe `storage/logs/php-error.log` smeruje do `/dev/null`, aby zápis
  neovplyvnil meranie a veľkosť.
- Všetky databázové cesty idú cez PDO a Nativa artefakt nemá `vendor/`.

To všetko je súčasť merania, nie chyba.

## Čo to neznamená

Toto meranie nehovorí o produkčnej záťaži.
Cesty sú minimálne.
Databázové cesty merajú PDO a jeden dotaz, nie ORM ani zložité dopytovanie.
Laravel a Symfony v page-cache scenári používajú jednoduchú súborovú cache
z labu, nie celostránkovú cache frameworku.
Čísla platia pre nové prázdne projekty, commit `3ff8fd44`, PHP 8.5.12
a presné verzie obrazov vyššie.
Jeden beh na jednom stroji nie je štatistický dôkaz, aj keď má sedem kôl
a mieru rozptylu.
Hostiteľský lab bez Dockeru a jeho čísla sú v [prvom diele](/blog/nativa-php-benchmark).
Rovnaký postup zopakuješ skriptom a tabuľky prepíšeš novým behom.

## Zdroje

- [PHP OPcache](https://www.php.net/manual/en/book.opcache.php) a
  [PHP-FPM](https://www.php.net/manual/en/install.fpm.php)
- [oha](https://github.com/hatoo/oha): záťažový nástroj použitý v meraní
- [Docker Compose](https://docs.docker.com/compose/): definícia stacku
- [Laravel documentation](https://laravel.com/docs) a
  [Symfony performance](https://symfony.com/doc/current/performance.html)
- [Nativa runtime](/docs/runtime): dva profily a odkaz na meranie
