---
title: "Nativa Rust pre deti ... diel 3: štyri dvere domu"
date: "2026-12-05"
version: "1.0.0"
series: "Nativa Rust pre deti"
series-part: "3"
tags: ["rust", "nativa", "architektura", "routing", "cordis"]
excerpt: "Štyri dvere, ktoré musí dom otvoriť aj bez jediného modulu. Čo na to Cordis a jeho vzor „všetko je plugin“? Je to dilema a riešime ju priamo."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
translation: "nativa-rust-four-doors"
published: false
---

> Séria **Nativa Rust pre deti** má štyri diely a toto je tretí z nich.
> [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti) je začiatok série.
> [Diel 2, čo putuje celé](/blog/nativa-rust-pre-deti-diel-2-co-putuje-cele) je krabica.
> Tento diel otvorí štyri dvere a povie, čo za nimi odpovedá.

Kernel, ktorý sme opísali v druhom diele, sa dá spustiť jedným príkazom.
`cargo run -p nativa-server` otvorí `http://127.0.0.1:8000`.
Dom však musí mať dvere, aj keď v ňom ešte nikto nebýva.
Preto má kernel štyri dvere.

## Štyri dvere

| dvere | čo odpovedajú | čo si overíš |
|---|---|---|
| `GET /` | domovská stránka kernel témy | security hlavičky a CSP nonce |
| `GET /robots.txt` | verejný zoznam pre crawlery | `Cache-Control: public, max-age=3600` |
| `GET /sitemap.xml` | domovský riadok bez modulov | `loc` a žiadnu cestu modulu |
| `GET\|HEAD /health` | stav `ok` alebo `degraded` | poradie `database`, `filesystem`, `dist` |

Tieto štyri dvere musia odpovedať na čerstvom strome.
Nikto nič neinštaloval a predsa treba odpoveď.
To je celý rozdiel medzi dverami a izbou.
Dvere sú kontrakt, izby sú moduly.

## Čo na to Cordis

Cordis hovorí, že žiadne pevné jadro neexistuje.
V DeepSeek Harness je plugin aj agent loop.
Profil ani bundle nemajú výnimku.
Všetko sa dá vymeniť z konfigurácie.

Nativa drží štyri dvere a to je jej pevné jadro.
Je to protiklad Cordis vzoru, nie jeho kópia.
Kto chce všetko vymeniť, nech si vyberie Cordis.
Kto chce, aby stránka odpovedala aj bez modulov, nech si vyberie nás.

Dilema nie je, kto má pravdu.
Dilema je, čo má dom vedieť, keď v ňom nikto nie je.
DSH odpovie pluginom, ktorý sa práve načítal.
Nativa odpovie dverami, ktoré sú v kóde od začiatku.

## Kľúče, ktoré sa nedajú zameniť

Routing v Ruste robí to, čo Router v PHP.
Doslovná cesta vyhrá nad vzorom.
`/blog/feed.atom` prejde pred `/blog/{slug}`.
`{param}` zachytí jeden segment a `{param*}` zvyšok cesty.

Lomka na konci cesty vráti 301 a `Location`.
Zlá metóda vráti 405 a `Allow`.
Tieto dve odpovede sú staršie ako moduly.
Router ich pozná ešte predtým, než niekto zavolá modul.

## Zdravie a hlavičky

`/health` neodpovedá z cache.
Hlavička je `no-store` a poradie je `database`, `filesystem`, `dist`.
Bez balíka témy je stav `degraded` a kód 200.
`HEAD /health` prejde rovnako ako `GET`.

Security hlavičky píše kernel ako prvý middleware.
HTML telo dostane čerstvý nonce a v tele nezostane placeholder.
Session, CSRF a rate limiting neportujeme.
Tie prídu s modulmi, ktoré ich vlastnia.
`database` v porte číta SQLite, lebo iný ovládač tam zatiaľ ani nie je.

## Jeden súbor, žiaden runtime

`./scripts/build-dist.sh` vyrobí `dist/nativa-server` a `dist/nativa-cms`.
`cargo run -p nativa-server` ho spustí na `http://127.0.0.1:8000`.
`NATIVA_ROOT` vyberie `storage/` a `NATIVA_BIND` adresu.
`APP_ENV=production` pridá HSTS a `TRUSTED_HOSTS` stráži `Host`.

Dom sa teda nedá pochopiť bez dverí.
Štyri dvere sú malé a presné.
Za nimi je celý strom modulov.
A presne to je rozdiel medzi jadrom a Cordis vzorom.

## Zdroje

- [nativa-rust README](https://github.com/responsive-sk/nativa-rust): štyri dvere a príkazy
- [DeepSeek Harness a Cordis](/blog/deepseek-harness-a-cordis): žiadne pevné jadro
- [Cordis ... hlboký ponor](/blog/cordis-hlboky-ponor): plugin lifecycle

```sh
cargo run -p nativa-server
curl -i http://127.0.0.1:8000/health
curl -i -X POST http://127.0.0.1:8000/
```

→ [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti)
→ [Diel 2, čo putuje celé](/blog/nativa-rust-pre-deti-diel-2-co-putuje-cele)
→ [Diel 4, rebrík, ktorý sa nedá obísť](/blog/nativa-rust-pre-deti-diel-4-rebrik)
→ [DeepSeek Harness a Cordis](/blog/deepseek-harness-a-cordis)
→ [Cordis ... hlboký ponor](/blog/cordis-hlboky-ponor)
