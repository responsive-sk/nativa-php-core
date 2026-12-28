---
title: "Nativa PHP Flow a ADR mindset"
date: "2026-08-04"
tags: ["php", "architecture", "openspec", "adr", "workflow", "test"]
excerpt: "OpenSpec-native workflow, zero-dependency runtime a ADR mindset za stavbou minimal PHP 8.5 starter kitu from scratch."
author: "evan.mcdan@yandex.com"
author_email: "evan.mcdan@yandex.com"
category: "Architecture"
translation: "flow-and-adr-mindset"
published: true
---

Keď staviate dom od základov, nepýtate sa „akú farbu má mať stena?“,
pýtate sa „kde bude nosná stena, kde okno a kde dvere?“.
Architektonické rozhodnutia prichádzajú pred farbou.

S web appkami je to rovnaké.
Pred prvým riadkom kódu sme urobili päť rozhodnutí, ktoré definovali celý
projekt.
Každé z nich má v tomto článku záznam v tvare [ADR](/slovnik/adr): kontext, voľba a dôvod.

## Päť rozhodnutí

| # | Rozhodnutie | Voľba | Prečo |
|---|-------------|-------|-------|
| 1 | From-scratch vs fork | **From scratch** | Žiadna legacy záťaž, auditovateľný riadok po riadku |
| 2 | Jedna DB vs per-module | **Per-module SQLite** | Izolácia modelu, prirodzené pridávanie modulov |
| 3 | Framework vs zero-dep | **Zero-dependency** | Produkcia bez vendor/, plná kontrola |
| 4 | Routing | **`#[Route]` atribúty** | Sken akcií, route-name → URL generovanie |
| 5 | Frontend baseline | **Chrome 70 + fallbacky** | Rovnaká stratégia ako cascade téma |

## From scratch: prečo nie fork

Keď forknete existujúci projekt, zdedíte všetky jeho rozhodnutia, dobré aj zlé.
Nevidíte, prečo boli urobené.
Nevidíte, kde sú kompromisy.

Keď staviate from scratch, každý riadok je vedomé rozhodnutie.
Auditujete každú líniu.
Nič nie je „tak to bolo predtým“.

## Per-module SQLite: izolácia ako filozofia

Jedna veľká databáza = jeden veľký problém.
Keď zmeníte schému v users module, môžete rozbiť blog module.

Každý [modul](/slovnik/modul) má svoj vlastný `.db` súbor.
Žiadne cross-database JOINs.
Žiadne zdieľané tabuľky.
Izolácia, ktorá sa nedá porušiť.

Takto znelo pôvodné rozhodnutie.
Neskôr sa ukázalo, že podstatná je hranica, nie súbor.
Strom dnes beží na SQLite, PostgreSQL aj MariaDB.
Rozhodnutie sa preto needitovalo.
Dostalo nástupcu v [ADR 0002](/docs/adr/0002-database-engines): hranicou zostáva
jedna databáza na modul a engine si vyberá nasadenie.

## Zero-dependency: produkcia bez vendor/

V produkcii nie je Composer.
Žiadny `vendor/` adresár.
Len PHP triedy a vlastný PSR-4 autoloader v `init.php`.

Prečo? Pretože každá závislosť je zmluva.
A zmluva s niekým, koho nepoznáte, môže byť nebezpečná.

## Security by default

Bezpečnosť nie je feature, je to základ:

- Strict CSP s per-request nonce
- DB-backed rate limiting
- CSRF na všetkých state-changing POSToch
- Admin role gate na `/mark/*`

Stavanie from scratch nie je o tom, že všetko robíte sami.
Je o tom, že **každé rozhodnutie je vedomé**.
ADR je záznam toho, prečo ste sa rozhodli tak, ako ste sa rozhodli.
O pol roka sa vrátite a viete, prečo.

Tento strom si také záznamy drží v `docs/adr/`.
Číslujú sa od 0001, číslo sa nikdy nepoužije dvakrát a prijaté rozhodnutie
sa needituje na mieste: mení sa novým ADR, ktoré pomenuje to staré.

Ďalej: [moduly, ktoré sa dajú odobrať](/docs/modules)
a [filozofia jadra](/docs/core-philosophy).

## Zdroje

- [PHP Manual](https://www.php.net/manual/): oficiálna PHP dokumentácia
- [PHP-FIG, PSR Standards](https://www.php-fig.org/): PHP štandardy
- [OWASP Cheat Sheet Series](https://cheatsheetseries.owasp.org/): bezpečnostné
  best practices
- [Dokumentácia jadra](/docs/intro): úvod do tohto stromu
- [W3C, Web Standards](https://www.w3.org/standards/): web štandardy
