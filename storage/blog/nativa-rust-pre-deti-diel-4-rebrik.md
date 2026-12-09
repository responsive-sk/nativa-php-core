---
title: "Nativa Rust pre deti ... diel 4: rebrík, ktorý sa nedá obísť"
date: "2026-12-06"
version: "1.0.0"
series: "Nativa Rust pre deti"
series-part: "4"
tags: ["rust", "nativa", "architektura", "openspec", "testy"]
excerpt: "Špecifikácia je rebrík, scenár je priečka a PINS je klinec. Prečo sa rebrík nedá obísť, čo drží priečku a prečo sloboda bez frameworku stojí práve toľko."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
translation: "nativa-rust-the-ladder"
published: false
---

> Séria **Nativa Rust pre deti** má štyri diely a toto je posledný z nich.
> [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti) je začiatok.
> [Diel 2, čo putuje celé](/blog/nativa-rust-pre-deti-diel-2-co-putuje-cele) je krabica.
> [Diel 3, štyri dvere domu](/blog/nativa-rust-pre-deti-diel-3-styri-dvere-domu) je dom.

Dom sme postavili a dvere otvorili.
Teraz treba povedať, ako sa doň dostaneš.
Nie je to zadné schodisko ani tajná chodba.
Je to rebrík a nedá sa obísť.

## Rebrík zo špecifikácií

Rebrík je `openspec/specs/`.
Každý scenár je jedna priečka.
A `PINS:` je klinec, ktorý priečku drží.
Bez klinca sa priečka pod nohou vytrhne.

> GIVEN routes `/blog/feed.atom` and `/blog/{slug}`
> WHEN `GET /blog/feed.atom` is requested
> THEN the literal route matches
> AND the pin is `nativa-rust/crates/core/src/router.rs::a_literal_path_wins_over_a_pattern`.

Tento scenár má klinec a test ho drží.
Klinec je riadok `PINS:` v specifikácii.
Ukazuje na test, ktorý scenár naozaj overí.
Bez neho je scenár len text, ktorý nikto nespustí.

Scenár s `PINS: none` je priečka bez klinca.
Nie je to chyba, ak je pri ňom dôvod.
`ScenarioTestBindingContractTest` to číta a počíta.
Preto sa počet scenárov nedá potichu znížiť.

## Dve rebríky, jedna špecifikácia

PHP strom je zdroj pravdy.
Rust strom je druhá ruka, ktorá sa musí držať tej istej specifikácie.
Preto sa v Ruste púšťa `cargo test`.
A v tomto strome `openspec validate nativa-rust-port --type change --strict`.

`make lekalo-check` číta lock file a celý model.
`lekalo/targets/rust-nativa.yaml` je poznámka a nie meranie.
Cieľ hovorí, že PHP strom zostáva zdrojom pravdy.
Rovnaký model teda drží oba stromy a rozdiel povie skôr než test.

## Cena slobody

Sloboda bez frameworku nie je zadarmo.
Nástroje si vyberáš a čísla si meriaš sám.
Mago je toho dôkaz.
Na 123 PHP súboroch beží `mago analyze` 0,19 s.

PHPStan na level 9 potrebuje okolo 3 s.
To je šestnásťkrát viac a je to dôvod, prečo sa dá pustiť pri každej zmene.
`mago lint` má v kurátorovaných pravidlách 0 nálezov.
Preto je z neho brána a nie poradca.

Čísla sa ale nepamätajú.
Keď sa zmení parser alebo pravidlá, meria sa znova.
`docs/mago-evaluation.md` je záznam merania, nie sľub.
A presne to je cena slobody, lebo meranie vlastníš sám.

## Mapa série

Štyri diely sú za nami.
Dva stromy sú pred nami.
PHP strom zostáva zdrojom pravdy a Rust strom je dôkaz.
Tri odkazy sú mapa, nie rozcestník.

- [nativa-rust README](https://github.com/responsive-sk/nativa-rust), príkazy a dvere
- [Kernel shape](/docs/kernel-shape), čo kernel musí a nesmie
- [Kernel status](/docs/kernel-status), merania po kolách

Rebrík sa nedá obísť, len vystúpiť.
Každá priečka má svoj klinec.
Keď klinec chýba, priečka sa vytrhne a ty spadneš.
Preto je test súčasť rebríka a nie jeho dekorácia.

## Zdroje

- [nativa-rust README](https://github.com/responsive-sk/nativa-rust), scope a príkazy
- [Mago evaluation](/docs/mago-evaluation), meranie 0,19 s a 0 nálezov
- [Mago ... Rust v PHP strome](/blog/mago-rust-v-php-strome), 16× a PHPStan

```sh
cd nativa-rust
cargo test
cd ..
make lekalo-check
```

→ [Diel 1, prečo druhá ruka](/blog/nativa-rust-pre-deti)
→ [Diel 2, čo putuje celé](/blog/nativa-rust-pre-deti-diel-2-co-putuje-cele)
→ [Diel 3, štyri dvere domu](/blog/nativa-rust-pre-deti-diel-3-styri-dvere-domu)
