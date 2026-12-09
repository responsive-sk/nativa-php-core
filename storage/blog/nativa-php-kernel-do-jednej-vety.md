---
title: "Nativa PHP: jadro, ktoré sa zmestí do jednej vety"
date: "2026-12-03"
tags: ["nativa", "php", "architektúra", "moduly", "kernel"]
excerpt: "Všetko mimo jadra je plugin. Tá veta znie ako reklama, kým za ňou nestojí kód. Tu je dôkaz, ktorý za ňou stojí, a cena, ktorú sme zaň zaplatili."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
published: false
---

**Nativa PHP** je jadro a všetko ostatné je modul.
Tá veta znie ako reklama, kým si ju neprečítate v kóde.
Tu je dôkaz, ktorý za ňou stojí, a cena, ktorú sme zaň zaplatili.

## Všetko je plugin

Keď poviete „všetko je plugin", väčšina ľudí počuje Cordis.
Tam naozaj nič nemá pevné jadro a pluginy sa vymieňajú za behu.
Tento strom má jadro a nemá hot-swap.
To nie je slabšia verzia, je to iná vec, a treba to povedať nahlas.

Jadro sú štyri plátky, ktoré cestujú celé.
`Modules\Core` odpovedá na HTTP a `Modules\Database` drží pripojenia.
Dva ďalšie plátky sú nástroje a predvolená prezentácia.
Zvyšok stromu je katalóg v `modules/` a nič z neho v jadre nie je.

## Čo sa dá overiť

Modul sa nainštaluje jedným príkazom a odstráni druhým.
Medzi tým strom odpovedá na požiadavky, ktoré modul obsluhuje.
Po odstránení má ten istý hash ako predtým, a to je celý dôkaz.

```sh
php bin/nativa module:add Blog
php bin/nativa module:remove Blog --force
```

Odstránenie hlási dáta, ktoré necháva na disku.
Databáza modulu zostane a operátor sa rozhodne, čo s ňou.
Odstránenie, ktoré ju ticho zmaže, nie je odstránenie, ale strata.

## Kde si to prečítať po anglicky

Tri anglické príručky držia fakty a tento článok drží príbeh.
`/docs/quickstart` je celá inštalácia a jediné miesto s príkazmi.
`/docs/kernel-edges` je hranica, porty a to, čo odpovie absencia.
`/docs/press` je krátka verzia pre redaktora.

Tri články o Cordise a DSH zostávajú ich vlastníkmi.
`/blog/cordis-hlboky-ponor`, `/blog/deepseek-harness-a-cordis`
a `/blog/capability-seams` vravia, čo je spoločné a čo nie.
Tu tie čísla neopakujeme, iba na ne odkazujeme.

## Čo tento strom netvrdí

Nemá hot-swap a nepredstiera ho.
Nemá Cordis ani DSH ako závislosť a nič z nich nedodáva.
Nemá Composer balík v runtime, a to je celý zmysel.
