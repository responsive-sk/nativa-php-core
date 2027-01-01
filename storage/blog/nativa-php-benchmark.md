---
title: "Ako zmerať Nativa PHP proti Laravelu a Symfony: tri cesty, rovnaké podmienky a jedna tabuľka"
date: "2027-01-01"
version: "1.0.0"
series: "Nativa PHP benchmark"
series-part: "1"
tags: ["php", "performance", "nativa", "benchmark", "laravel", "symfony"]
excerpt: "Laravel aj Symfony sú prvá odpoveď na otázku, v čom projekt postaviť. Tento článok ukazuje, ako ich porovnať s Nativa PHP na rovnakom stroji, s rovnakými cestami a rovnakými pravidlami, a prináša jedno také meranie aj s tým, čo neznamená."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: true
---

## Čo tento článok je a čo nie je

Toto je návod na jedno meranie a záznam jeho výsledku.
Nehľadá víťaza, neporovnáva hotové aplikácie a nesľubuje produkčný výkon.
Ukazuje, ako postaviť tri strany na rovnaké podmienky a čo z ich čísel vyčítať.
Proti prvému behu pridáva striedané kolá a štatistiku rozptylu.

## Tri rovnaké cesty

Každá strana obsluhuje tri cesty cez svoj vlastný reťazec spracovania
requestu.
`/api/ping` vráti JSON bez databázy, `/bench` vráti jednu HTML stránku a `/db`
prečíta jeden riadok zo SQLite.
Všetky tri strany čítajú tú istú HTML stránku z jedného súboru.
Pre `/db` používajú PDO, takže cesta meria réžiu requestu a jedného dotazu,
nie ORM.
Takto je každá cesta minimálna.

## Rovnaké podmienky

- Stroj a PHP: AMD Ryzen 9 5900HX, Linux 7.3.9, PHP 8.5.14.
- Runtime: Xdebug vypnutý cez `-d xdebug.mode=off`, OPcache zapnutý cez
  `opcache.enable_cli=1` a bez kontroly časov cez
  `opcache.validate_timestamps=0`.
- Server: `php -S` s `PHP_CLI_SERVER_WORKERS=16` a `CONCURRENCY=16`, rovnaké
  pre všetky strany.
- Nativa: `APP_ENV=production`, `APP_DEBUG=false` a `PAGE_CACHE=false`.
- Scenár s page cache: `PAGE_CACHE=true`, `PAGE_CACHE_TTL=3600` a modul
  `PageCache` v artefakte Nativa.
  Laravel a Symfony používajú v labe jednoduchú súborovú cache pre `/bench`.
- Nativa: produkčný artefakt z `bin/build/build-dist.sh` nad `git archive HEAD`
  s lab modulom `Bench` v `src/Modules/Bench`.
- Laravel: `APP_ENV=production`, `APP_DEBUG=false`, `composer install --no-dev
  --optimize-autoloader`, `config:cache` a `laravel/laravel:13.11.0`
  (`laravel/framework v13.50.0`).
- Symfony: `APP_ENV=prod`, `APP_DEBUG=0`, `composer install --no-dev
  --optimize-autoloader`, `cache:warmup --env=prod` a `symfony/skeleton:8.2.99`
  (`symfony/framework-bundle v8.2.3`).
- Session a cache: Laravel bežal s `SESSION_DRIVER=array`, `CACHE_STORE=array`
  a `QUEUE_CONNECTION=sync`.
  Nativa nemá zapnutú `PAGE_CACHE` a Symfony session nespúšťa, kým ju cesta
  nepoužije.
  Preflight overil, že ani jedna strana nezapísala súbor do session alebo cache
  počas preflight requestov.
- Logy: kernel Nativa píše štyri riadky na request do `error_log`.
  V labe `storage/logs/php-error.log` smeruje do `/dev/null`, aby zápis na disk
  neovplyvnil meranie a veľkosť.
- Dáta: rovnaký súbor SQLite s tabuľkou `bench_item` a jedným riadkom
  `(id=1, value='one row')`.

## Ako sa meria

Všetky tri strany bežia súčasne na portoch 8160, 8161 a 8162.
Každá strana a každá cesta dostane warm-up 5 sekúnd.
Nasleduje sedem kôl po 10 sekúnd so 16 súbežnými spojeniami cez `oha 1.17.0`.
V každom kole sa poradie strán aj ciest otočí.
Každá strana a cesta má sedem behov v rôznych častiach behu,
aby poradie nezvýhodnilo ani jednu stranu.
Beh je v režime saturácie, teda bez `RATE`.
Voliteľná `RATE` hodnota prepne `oha` do fixného tempa s korekciou latencie.
Zo siedmich behov berieme medián, minimum, maximum, smerodajnú odchýlku
a variačný koeficient pre requesty za sekundu.
Pre p50, p95 a p99 berieme medián zo siedmich behov.
Variačný koeficient je smerodajná odchýlka vydelená mediánom a v tabuľke je v percentách.
Každý JSON z `oha` zostáva v `$LAB_ROOT/results/<strana>/<cesta>-round-<n>.json`.
Pamäť je najvyšší súčet RSS serverového procesu a jeho pracovných procesov.
Skript ho vzorkuje každých 0,5 sekundy počas behu.
Veľkosť je `du -sb` a počet súborov je `find | wc -l`, aby bolo jasné, čo presne meriame.
Meriame ich pred spustením serverov, aby do veľkosti nevstúpili runtime logy.
Celý beh zopakuje `bin/lab/php-benchmark.sh`.
Skript má `--skip-build` na opakované meranie a `--order=grouped` na ladenie.
Predvolené poradie je `interleaved`.
Druhý beh s page cache používa rovnaký postup a podmienky.

## Výsledky

Tabuľka nižšie je výstup jedného behu z 2027-01-01.
Každé číslo requestov je medián siedmich behov.
Minimum a maximum sú najnižší a najvyšší beh a CV je variačný koeficient v percentách.
Latencie sú medián p50, p95 a p99 zo siedmich behov pre každú stranu v milisekundách.
Čísla sú zaokrúhlené na jedno desatinné miesto.
Rozptyl je viditeľný, CV sa pohybuje od 10,5 do 15,6 percenta.
Preto tabuľka ukazuje minimum, maximum a CV popri mediáne.
Jeden medián bez miery rozptylu by skrýval, ako veľmi sa behy líšili.

| strana | cesta | medián requestov/s | min | max | CV (%) | p50 (ms) | p95 (ms) | p99 (ms) |
|---|---|---|---|---|---|---|---|---|
| Nativa PHP | `/api/ping` | 11 363,3 | 10 570,3 | 16 192,2 | 15,6 | 1,2 | 2,2 | 2,9 |
| Nativa PHP | `/bench` | 10 997,5 | 10 659,3 | 14 348,8 | 11,7 | 1,2 | 2,3 | 3,0 |
| Nativa PHP | `/db` | 9 285,6 | 8 943,7 | 11 832,5 | 10,9 | 1,5 | 2,7 | 3,7 |
| Symfony | `/bench` | 6 373,6 | 6 119,9 | 8 537,6 | 13,8 | 2,2 | 4,1 | 5,6 |
| Symfony | `/api/ping` | 6 294,6 | 5 933,6 | 8 873,1 | 15,4 | 2,2 | 4,1 | 5,6 |
| Symfony | `/db` | 5 588,4 | 5 361,0 | 6 778,0 | 10,5 | 2,5 | 4,7 | 6,3 |
| Laravel | `/api/ping` | 2 305,4 | 2 126,1 | 3 117,5 | 13,6 | 6,0 | 11,9 | 16,6 |
| Laravel | `/bench` | 2 272,4 | 2 188,2 | 3 138,4 | 14,4 | 6,1 | 12,1 | 16,9 |
| Laravel | `/db` | 2 123,4 | 2 028,7 | 2 668,9 | 11,8 | 6,3 | 12,9 | 18,4 |

 {{block:chart|bar|Medián /bench|Vyšší počet requestov za sekundu znamená vyššiu priepustnosť, preto je vyššia hodnota lepšia. Meraná je trasa /bench.|Nativa PHP=10 997,5|Symfony=6 373,6|Laravel=2 272,4}}

 {{block:chart|bar|Medián /api/ping|Vyšší počet requestov za sekundu znamená viac obslúžených požiadaviek, preto je vyššia hodnota lepšia. Trasa /api/ping nepoužíva databázu.|Nativa PHP=11 363,3|Symfony=6 294,6|Laravel=2 305,4}}

 {{block:chart|bar|Medián /db|Vyšší počet requestov za sekundu znamená viac obslúžených požiadaviek, preto je vyššia hodnota lepšia. Trasa /db prečíta jeden riadok zo SQLite.|Nativa PHP=9 285,6|Symfony=5 588,4|Laravel=2 123,4}}

 {{block:chart|donut|Podiel /bench requestov|Podiel každej strany na súčte mediánov /bench. Väčší podiel znamená väčšiu časť obsluhy, preto je vyššia hodnota lepšia. Súčet je 100 %.|Nativa PHP=10 997,5|Symfony=6 373,6|Laravel=2 272,4}}

### Scenár s page cache

Druhá tabuľka je výstup samostatného behu z 2027-01-01.
Cache bola zapnutá.
Modul `PageCache` bežal s `PAGE_CACHE=true` a TTL 3600 sekúnd.
Laravel a Symfony nemajú celostránkovú cache v základe.
Lab pre ne preto používa jednoduchú súborovú cache v route a controlleri.
Trasy `/api/ping` a `/db` vracajú JSON.
Page cache ich neovplyvní, a preto v druhej tabuľke nie sú.

| strana | cesta | medián requestov/s | min | max | CV (%) | p50 (ms) | p95 (ms) | p99 (ms) |
|---|---|---|---|---|---|---|---|---|
| Nativa PHP | `/bench` | 8 820,9 | 7 368,9 | 12 192,5 | 18,3 | 1,6 | 2,9 | 3,8 |
| Symfony | `/bench` | 5 980,9 | 4 608,8 | 8 524,4 | 22,7 | 2,3 | 4,5 | 5,9 |
| Laravel | `/bench` | 2 058,8 | 1 802,7 | 3 162,0 | 25,0 | 6,7 | 13,3 | 18,6 |

 {{block:chart|bar|Medián /bench s page cache|Vyšší počet requestov za sekundu znamená vyššiu priepustnosť, preto je vyššia hodnota lepšia. Meraná je trasa /bench so súborovou stránkovou cache.|Nativa PHP=8 820,9|Symfony=5 980,9|Laravel=2 058,8}}

Rozptyl je v tomto behu vyšší.
CV sa pohybuje od 18,3 do 25,0 percenta.
Nativa s page cache dosiahla 8 820,9 requestu za sekundu.
Bez cache mala v prvom behu 10 997,5 requestu za sekundu.

Trasa `/bench` vracia jednu malú statickú stránku.
Render je preto iba čítanie súboru.
Réžia cache je pri takejto trase vyššia ako úspora jedného čítania.
Obidva behy boli samostatné, preto sa čísla medzi tabuľkami porovnávajú opatrne.

Vzorkovaná špička pamäte je najvyšší súčet RSS za serverový proces a jeho pracovné procesy.
Veľkosť je `du -sb` pred spustením serverov.
Pri Native je to artefakt z buildu bez `vendor/`.
Vendor je oddelený stĺpec, aby bolo vidieť, koľko z veľkosti patrí
závislostiam.

| strana | RSS peak (KB) | spolu (B) | súbory | vendor (B) | vendor súbory | PHP súbory |
|---|---|---|---|---|---|---|
| Nativa PHP | 639136 | 11472318 | 981 | 0 | 0 | 144 |
| Symfony | 664036 | 9712261 | 1942 | 8618609 | 1665 | 1754 |
| Laravel | 782036 | 30341595 | 6803 | 29835422 | 6740 | 6247 |

 {{block:chart|bar|RSS peak (KB)|Špička súčtu RSS serverového procesu a jeho pracovných procesov v kilobajtoch. Nižšia hodnota znamená menšiu spotrebu pamäte, preto je nižšia hodnota lepšia.|Nativa PHP=639 136|Symfony=664 036|Laravel=782 036}}

 {{block:chart|donut|Podiel veľkosti projektu (B)|Podiel každej strany na celkovej veľkosti projektu v bajtoch. Menší podiel znamená menší projekt na disku, preto je nižšia hodnota lepšia.|Nativa PHP=11 472 318|Symfony=9 712 261|Laravel=30 341 595}}

 {{block:chart|bar|Veľkosť vendor/ (B)|Veľkosť adresára vendor/ v bajtoch. Nižšia hodnota znamená menej kódu závislostí, preto je nižšia hodnota lepšia. Nativa beží bez vendor/.|Nativa PHP=0|Symfony=8 618 609|Laravel=29 835 422}}

## Nativa PHP: čo výsledok ovplyvní

- `Bootstrapper::boot()` beží na každom requeste a spúšťa migrátory
  idempotentne, takže aj `/api/ping` nesie celý boot jadra.
- Discovery cache v `storage/cache/discovery.php` zrýchľuje sken ciest a
  middleware po prvom requeste.
- `PAGE_CACHE` je predvolene vypnutá a zapína ju až modul `PageCache`, nie
  kernel.
  V scenári s cache je zapnutá a `/bench` číta hotový záznam zo
  `storage/cache/pages`.
- Pri meraní je `opcache.validate_timestamps=0`; vo vývoji môže starý bytecode
  prežiť úpravu súboru.
- `php -S` je built-in server, nie produkčný server.
  S `PHP_CLI_SERVER_WORKERS=16` má viac pracovných procesov, ale stále nie je
  nginx a php-fpm.
- Kernel píše štyri riadky do `error_log` na request.
  V labe `php-error.log` smeruje do `/dev/null`, aby zápis neovplyvnil meranie
  a veľkosť.

To všetko je súčasť merania, nie chyba.

## Čo to neznamená

Toto meranie nehovorí, ako sa aplikácie chovajú pod produkčnou záťažou.
Tri cesty sú minimálne.
Všetky tri strany boli nové prázdne projekty.
Druhá tabuľka meria `/bench` s page cache.
Laravel a Symfony v nej používajú jednoduchú súborovú cache z labu,
nie celostránkovú cache frameworku.

Jeden beh na jednom stroji nie je štatistický dôkaz, aj keď má sedem kôl
a mieru rozptylu.
Čísla platia pre tento commit, túto verziu PHP a tieto verzie frameworkov.
Laravel bežal na `laravel/framework v13.50.0`
a Symfony na `symfony/framework-bundle v8.2.3`.

Front-end LCP je iná metrika a vlastní ju `bin/lab/psi-speed-index.sh`.
Rovnaký postup zopakuješ skriptom a tabuľku prepíšeš novým behom.

## Zdroje

- [PHP OPcache](https://www.php.net/manual/en/book.opcache.php): prečo je
  `opcache.enable_cli=1` dôležité pre `php -S`
- [oha](https://github.com/hatoo/oha): záťažový nástroj použitý v meraní
- [Laravel documentation](https://laravel.com/docs): produkčný režim a
  optimalizácia
- [Symfony performance](https://symfony.com/doc/current/performance.html):
  cache warmup a produkčný režim
- [Nativa runtime](/docs/runtime): dva profily a odkaz na meranie
