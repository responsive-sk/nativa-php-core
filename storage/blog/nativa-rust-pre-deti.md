---
title: "Nativa Rust pre deti ... diel 1: prečo druhá ruka"
date: "2026-12-03"
version: "1.0.0"
series: "Nativa Rust pre deti"
series-part: "1"
tags: ["rust", "nativa", "architektura", "kernel", "zaciatocnici"]
excerpt: "Dve ruky a jedna kresba: prečo má tento strom druhú implementáciu v Ruste, prečo PHP zostáva zdrojom pravdy a prečo to nie je framework."
author: "Nativa Dev"
author_email: "nativa.dev@example.test"
category: "Architecture"
translation: "nativa-rust-why-a-second-hand"
published: false
---

> Séria **Nativa Rust pre deti** má štyri diely a toto je prvý z nich.
> Keď sa stratíš, začni pri [Rust a Lekalo pre deti](/blog/preco-rust-pre-deti),
> tam je jazyk, o ktorý sa tu opierame.

Tento strom má dnes druhú implementáciu.
Napísali sme ju v Ruste.
A nebude to náhrada.
Je to druhý zápis tej istej veci, a presne o tom je tento diel.

Prečo?
Lebo kernel je malý.
A malý kernel sa dá napísať dvakrát, ak sa najprv opíše.

## Prečo druhá ruka

V roku 2026 ukázal Laravel, že framework sa dá postaviť na Rust runtime.
Bol to veľký krok a my sme ho sledovali.
Lenže my sme šli opačne.
Zobrali sme malý kernel a pridali mu druhú ruku.

Rozdiel nie je v jazyku.
`composer.json` nežiada ani jeden balík, len PHP a jeho rozšírenia.
`src/init.php` nabootuje aplikáciu aj bez `vendor/`.
A `docs/kernel-shape.md` opíše kernel na jednu obrazovku.

Malý strom sa dá prečítať za večer.
Keď sa vec dá opísať, dá sa aj overiť.
A keď sa dá overiť, dá sa napísať druhý raz.
Druhá ruka je teda skúška kresby, nie nový dom.

## Jedna kresba, dve stavby

Kresba, o ktorú ide, je `openspec/specs/`.
Sú to scenáre, ktoré kernel musí splniť.
Nezáleží na tom, či ich plní PHP alebo Rust.
Záleží len na tom, že ich plní rovnako.

Preto PHP strom zostáva zdrojom pravdy.
Rust strom je svedok.
Keď sa Rust od spec odchýli, najprv sa opraví spec a až potom Rust.
Toto pravidlo drží obe ruky pri sebe.

Naša implementácia Nativella je tá istá kresba v druhom ráme.
Ten istý `public/index.php` beží pod `php -S` aj v natívnom okne.
Runtime nepridáva druhú implementáciu, len druhého volajúceho.
Preto Nativella nie je tretia ruka, ale tá istá ruka v okne.

## Kde to býva

| strom | čo to je | kto to vlastní |
|---|---|---|
| tento strom | PHP kernel a moduly | `responsive-sk/nativa-php-core` |
| `nativa-rust/` | pracovná kópia | gitignored v tomto strome |
| `responsive-sk/nativa-rust` | samostatný repozitár | vlastné súbory a dejiny |
| `bin/export/core/` | verejný export | `responsive-sk/nativa-core` |
| `bin/export/resp/` | klientský export | súkromný port |

Sused má vlastný kľúč a vlastné dvere.
Preto môže mať vlastný release a vlastné tempo.
A preto sa doň necommituje odtiaľto.
Bývať vedľa nie je to isté ako byť tou istou vecou.

## Čo z toho má čitateľ

Sloboda v tomto strome nie je slogan.
Je to dôvod, prečo tu Mago a Lekalo existujú.
Oba sú nástroje, ktoré strom vlastní, nie požičiava.
Keď framework vyberá vzory za teba, nástroje si vyberáš sám.

To je viac práce.
Ale je to tvoja práca a tvoje vzory.
Druhá ruka je to isté rozhodnutie v kóde.
Keby sme mali framework, port by bol len jeho vetva.

Nemáme, tak je to druhý zápis tej istej specifikácie.
Jedna kresba, dve stavby, a nikto nič nepredstiera.

```sh
cd nativa-rust
cargo test
cargo run -p nativa-server
```

→ [Diel 2, čo putuje celé](/blog/nativa-rust-pre-deti-diel-2-co-putuje-cele)
→ [Rust a Lekalo pre deti](/blog/preco-rust-pre-deti)
→ [Nativella v nativa PHP](/blog/nativella-v-nativa-php)
→ [Kernel shape](/docs/kernel-shape)
