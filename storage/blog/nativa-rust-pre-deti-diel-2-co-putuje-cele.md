---
title: "Nativa Rust pre deti ... diel 2: čo si mravec zbalí do batohu, aby to mal celé"
date: "2026-12-04"
version: "1.0.0"
series: "Nativa Rust pre deti"
series-part: "2"
tags: ["rust", "nativa", "architektura", "workspace", "moduly"]
excerpt: "Štyri plátky putujú celé a moduly zostávajú doma: ako vyzerá workspace v nativa-rust, prečo v ňom nie je Composer a ako sa overuje hranica."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
translation: "nativa-rust-what-travels-whole"
published: true
---

> Séria **Nativa Rust pre deti** má štyri diely a toto je druhý z nich.
> Prvý diel vysvetlil, prečo druhá ruka existuje.
> [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti) je mapa série.
> Tento diel otvorí krabicu a ukáže, čo je vnútri.

V minulom diele sme povedali, že kernel sa dá napísať dvakrát.
Dnes ukážeme, čo z PHP stromu prejde celé.
A čo zostane doma, aj keď sa to volá rovnako.

## Štyri plátky

Kernel má štyri plátky a tie putujú celé.
`nativa-core` drží routing, hlavičky a odpovede.
`nativa-database` drží SQLite, MariaDB a PostgreSQL a migrácie.
`nativa-tooling` drží inštaláciu modulov.

`nativa-kernel-theme` drží domovskú stránku bez modulu.
K nim pribudli dva binárne balíky.
`nativa-server` je HTTP server a `nativa-cms` je konzola.
To je celý zoznam šiestich členov.

V PHP strome je v PostgreSQL hranicou modulu schéma a v MariaDB databáza.
Z databázovej vrstvy prejde do Rust portu zatiaľ len SQLite a rovnaké rozloženie úložiska.

## Čo zostáva doma

Moduly sú to, čo v tejto verzii neputuje.
`src/Modules/<Name>` je nainštalovaná kópia a je gitignored.
Zdroj modulu je `modules/<Name>/` a ten sa commituje.
Mapu modulov vlastní `docs/modules.md`.

Inštalácia je prevádzkový stav, nie zdroj.
Preto sa `src/Modules/` necommituje a `modules/` áno.
Rovnaké pravidlo drží aj témy.
Modul sa inštaluje príkazom `php bin/nativa module:add <Name>`.

## Hranica, ktorá sa dá overiť

V PHP strome platí jedna veta.
Súbor kernelu nesmie menovať modul.
`make mago-guard` tú vetu overí a zlyhá na každej takej hrane.
V Ruste taká brána ešte nie je.

Port preto menuje hranice balíkov ako náhradu, ktorú treba postaviť.
Dovtedy je hranica v Ruste dohoda, nie test.
A to je dôležitý rozdiel.
Dohoda, ktorú nikto nemeria, sa nedodrží.

## Bez Composeru

V Ruste nie je `vendor/` a nie je ani Composer.
Závislosti drží `Cargo.toml` a jediný `Cargo.lock`.
Zoznam je krátky a čitateľný.
`serde`, `tokio`, `axum`, `tower`, `rusqlite` a `tracing`.

Každý z nich je závislosť, ktorú vidíš v lock file.
Žiadny z nich nie je framework.
To je celý rozdiel medzi knižnicou a rámcom.
Knižnicu si vyberáš, rámec si vyberá teba.

## Vývoz do dvoch stromov

Tento strom nie je jediný, kde nativa-rust žije.
`bin/build/export-core.sh` vyrobí verejný profil.
Druhý profil v `bin/export/resp/` drží klientský port.
Profil drží každý fakt, ktorým sa dva stromy líšia.

Oba profily overujú `make core-export-check` a `make resp-export-check`.
Zelený check znamená, že export sedí s týmto stromom.
Nie že je publikovaný.
Publikovanie je samostatný krok a samostatné rozhodnutie.

Takto vyzerá „čo putuje celé“.
Štyri plátky, dva binárne balíky a žiadny modul.
Zvyšok zostáva doma, kde ho `docs/modules.md` pozná.
Tretí diel otvorí štyri dvere domu a ukáže, čo za nimi odpovedá.

```sh
cd nativa-rust
cargo test
cargo run -p nativa-cms -- module:list
```

→ [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti)
→ [Diel 3, štyri dvere domu](/blog/nativa-rust-pre-deti-diel-3-styri-dvere-domu)
→ [Moduly](/docs/modules), čo tento strom vie o moduloch
