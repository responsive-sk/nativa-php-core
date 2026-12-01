---
title: "Nativella v nativa PHP: okno, ktoré odpovedá 204"
date: "2026-12-01"
version: "1.0.0"
tags: ["nativella", "desktop", "modules", "csrf", "kernel"]
excerpt: "Nativella pustí nativa PHP strom do natívneho okna. Runtime nemá session ani CSRF token, a predsa musí dostať odpoveď. Preto v strome existuje jeden modul, jedna route a jedna metóda v jadre, ktorá mimo okna nič nerobí."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: true
---

Nativella je Rust runtime,
ktorý drží PHP v procese aplikácie a ukáže ho v natívnom okne.
Bez web servera a bez portu, na ktorý by sa dalo pripojiť.
Aplikácia v okne je pritom ten istý nativa PHP strom:
route, middleware, session, CSRF token, téma a články v `storage/`.

Otázka teda nie je, či sa taký strom dá spustiť v okne.
Otázka je, čo musí vedieť vo chvíli,
keď ho volá proces, ktorý nemá session.

## Čo runtime od stromu chce

Runtime pošle každú natívnu udalosť na jedno miesto:
`POST /_nativella/event`.
`app.booted`, `window.focused`, `menu.itemClicked`, `timer.fired`
a zvyšok jeho slovnej zásoby.
Na strane aplikácie je to celý protokol, ktorý dnes strom pozná.

Runtime nemá session, z ktorej by vyrobil token,
ani cookie, ktorú by poslal.
Má request, telo a očakávanie, že mu niekto odpovie.

## Jeden modul, jedna route

Integrácia nie je v jadre.
`modules/Nativella` je katalógový modul a inštaluje sa príkazom
`php bin/cms module:add Nativella`.
Inštalovaná kópia je `src/Modules/Nativella`
a je to stav inštalácie, ktorý sa necommituje.

Modul nemá `Domain` ani `Application`,
lebo nemá čo vlastniť.
Má jednu triedu, `NativellaEventAction`,
a v nej celú deklaráciu cesty:

```php
#[Route(path: '/_nativella/event', method: 'POST', name: 'nativella.event')]
```

`handle()` má dve vetvy.
Request bez markeru runtime dostane `404`.
Request s markerom dostane `204` a prázdne telo.

## 403, ktoré príde prvé

Prvý beh nestál na chýbajúcej route.
Stál na bráne, ktorá beží skôr:
`CsrfMiddleware` vyhodnotí každý state-changing request
a runtime nemá token, ktorým by sa preukázal.
Každá udalosť skončila na `403` a runtime si to zapísal do logu.

Route samotná by nepomohla.
Middleware beží pred dispečingom,
takže akcia sa vôbec nespustí, keď ju brána odmietne.
Poradie je dôležité: najprv musí byť jasné, že request patrí runtime,
a až potom sa hľadá trieda, ktorá ho obslúži.

## Jedna metóda v jadre

Jadro nesmie importovať modul, stráži to `make mago-guard`.
Brána však beží pre každý request bez ohľadu na to,
ktorý modul je nainštalovaný,
a potrebuje runtime rozpoznať skôr, než sa dostane k route.
Preto jadro drží jednu metódu na vlastnom type:

```php
public function isNativellaInternalRequest(): bool
{
    return '1' === ($this->server['NATIVELLA_INTERNAL'] ?? null);
}
```

Marker je serverová premenná, nie hlavička.
Hlavička `NATIVELLA_INTERNAL` príde do PHP
ako `HTTP_NATIVELLA_INTERNAL` a na holé meno sa nikdy nedostane.
Tomuto markeru sa preto dá veriť:
nastaviť ho vie len ten, kto request vytvára, teda runtime.

Mimo NATIVELLA metóda vracia `false`.
Prehliadač, proxy ani `php -S` sa nezmenia.
Vetva v middleware sa nespustí, keď strom v okne nebeží.

## Prečo 204 a prečo 404

`204` je potvrdenie, ktoré protokol očakáva.
Runtime nechce odpoveď, chce vedieť, že udalosť došla,
a prázdne telo je najmenšia správa, ktorá to povie.

`404` drží cestu zavretú.
Stránka sem môže poslať POST,
ale brána ju pustí len s platným tokenom
a akcia jej aj tak vráti `404`,
lebo marker nastaví len runtime.
Obe odmietnutia sú úmyselné:
`/_nativella/event` nesmie byť druhý vchod do aplikácie,
ktorý obchádza bránu.

Prázdne telo má aj druhý dôvod.
Dnes sa nedekóduje.
Strom nemá event bus, do ktorého by runtime posielal `menu.itemClicked`,
takže endpoint udalosť potvrdí a telo nechá tak.
Poslucháč, cez ktorý by modul na klik v menu reagoval,
je samostatná zmena s vlastným kontraktom.
Kým neexistuje, modul nemá odkiaľ udalosť čítať
a runtime nemá dôvod učiť sa druhý formát.

## Test, ktorý to drží

`modules/Nativella/tests/NativellaEventActionTest.php` pinuje štyri veci:
cesta a metóda sú presne tie, ktoré runtime posiela,
marker `1` vráti `204` bez tela,
chýbajúci marker aj hodnota `true` vrátia `404`
a hlavička nemôže zastúpiť serverovú premennú.

Test sa preskakuje, keď modul nie je nainštalovaný.
Katalógový modul musí prejsť aj v strome, ktorý ho nikdy neinštaloval,
a `make modules-install` inštaluje všetky.
Preto test stráži `setUp()` aj `tearDown()`:
PHPUnit spustí `tearDown()` aj po preskočenom `setUp()`,
a odtiaľ by inak prišla chyba namiesto skipu.

## Prakticky

1. Nainštaluj modul, keď má build bežať v okne:
   `php bin/cms module:add Nativella`.
2. Nechaj marker na runtime. Nepridávaj hlavičku ani query parameter,
   ktorý by cestu otvoril pre stránku.
3. Nedávaj do akcie biznis logiku.
   Cesta je potvrdenie, nie druhý controller.
4. Keď potrebuješ udalosť spracovať, pridaj port a poslucháča,
   nie nový endpoint.

## Jedna veta

Desktopové okno nie je druhá aplikácia.
Je to ten istý strom s jedným volajúcim navyše,
ktorý nemá session, a s jedným miestom, kde mu aplikácia odpovie.

→ [Moduly a témy](/blog/moduly-vs-temy): kto vlastní markup
→ [Modulová izolácia pre deti](/blog/modulova-izolacia-pre-deti):
prečo `Domain` neimportuje cudzie `Infrastructure`
