---
title: "Sen ako kernel ... abstrakcia, ktorá sa zatiaľ láme na meranej realite"
date: "2026-12-22"
tags: ["dsh-series", "vision", "cordis", "p2p", "sny", "entropia"]
excerpt: "Kernel je miesto, kde sa sen musí zmenšiť. DSH drží jadro malé a sieť chce veľkú. To je dilema, ktorú Cordis nerieši za nás."
author: "evanmcdan@yandex.com"
author_email: "evanmcdan@yandex.com"
category: "Vision"
translation: "a-dream-as-a-kernel"
published: true
---

> Video: [Cooperation, Entropy-Driven Altruism and Systemic Fragility](https://www.youtube.com/watch?v=Vbiu_i3Dt30),
> kanál Prop Jerry De Villa, 8:09, 22. novembra 2026.

## Sen je motor, nie dôkaz

Sen nie je dôkaz.
Je to motor, ktorý tlačí nápad dopredu, kým meranie ešte mlčí.
Motor však nie je mapa.
Preto ho držíme krátko a neberieme ho ako odpoveď.

## Mravenisko je obraz

Mravenisko prežije aj vtedy, keď jednotlivý mravec neprežije.
Video to nazýva entropickou geometriou a všetko meria na škále od nuly po jednotku.
To je silný obraz.
Nie je to meranie.

## Jadro a sieť

DeepSeek Harness drží jadro malé.
Jadro cestuje celé, a preto sa nesmie naťahovať o funkcie, ktoré patria inam.
Sen o freeNet chce pravý opak.
Veľká sieť potrebuje veľa uzlov a veľa ciest medzi nimi.

Tu je celý rozpor.
Jadro musí zostať malé, aby sieť mohla byť veľká.
Kto si vezme polovicu z každého, stratí obe.
Malé jadro unesie veľkú sieť len vtedy, keď zvyšok drží na dohode.

Malé jadro sa dá overiť aj strojom.
Stačí sa pozrieť, čo runtime naozaj vyžaduje.
Túto kontrolu drží `tests/Content/SiteCopyFactsTest.php`.

```php
$require = self::requireSection();

foreach (array_keys($require) as $package) {
    self::assertMatchesRegularExpression(
        '/^(php|ext-[a-z0-9_]+)$/',
        $package,
        $package . ' is a runtime dependency in composer.json; the kernel-only claim ends where a package begins.',
    );
}
```

Kód je z tohto stromu a nič v ňom nie je skryté.
Závislosť pribudne iba vtedy, keď ju niekto prepíše do zoznamu.
To je dôvod, prečo malé jadro zostáva malé.

## Spolupráca je dohoda

Spolupráca v sieti nie je vlastnosť jedného uzla.
Je to súbor pravidiel, ktorý sa dá napísať, otestovať a pokaziť.
DSH na to má miesto a to miesto je súčasťou návrhu.

Capability seam je dohoda medzi časťami, nie kód.
Cordis drží pluginy, ktoré sa dajú vymeniť za behu.
Kým táto dohoda platí, uzol sa dá vymeniť a sieť nepadne.

Skica nižšie ukazuje dohodu ako rozhranie a držiak pluginov.
Nie je to hotový Cordis, len jeho najmenšia kostra.
Stačí vidieť, čo sa dá vymeniť bez zásahu do jadra.

```php
interface Capability
{
    public function name(): string;

    public function run(string $input): string;
}

final class Cordis
{
    /** @var array<string, Capability> */
    private array $plugins = [];

    public function register(Capability $plugin): void
    {
        $this->plugins[$plugin->name()] = $plugin;
    }

    public function replace(string $name, Capability $plugin): void
    {
        $this->plugins[$name] = $plugin;
    }
}

$cordis = new Cordis();
$cordis->register(new CacheV1());
$cordis->replace('cache', new CacheV2());
```

Vymeniť sa dá len to, čo sedí na rovnaké rozhranie.
Zvyšok siete o výmene ani nevie.
Preto sieť nepadne, keď sa jeden uzol rozhodne odísť.

## Altruizmus sa meria

Pomoc v sieti nie je dobrota.
Je to výmena, ktorá sa musí vyplatiť aspoň raz.
Ak sa nevyplatí, uzol vypadne a nikto si to nevšimne.

Dá sa to zapísať ako jednoduchú knihu výmen.
Každý riadok drží, kto koľko dal a kto koľko dostal.
Uzol, ktorý dostal menej, než dal, v sieti neostane.

```php
$ledger = [
    ['node' => 'A', 'gave' => 3, 'got' => 3],
    ['node' => 'B', 'gave' => 1, 'got' => 0],
    ['node' => 'C', 'gave' => 2, 'got' => 5],
];

$staying = array_filter(
    $ledger,
    static fn (array $row): bool => $row['got'] >= $row['gave'],
);
```

Kniha výmen nesúdi charaktery, iba počíta.
Preto sa altruizmus dá zmerať aj bez morálneho apelu.

## Malý prvý krok

Jedna chladnička, dvaja susedia, jeden chunk.
To je celý prvý krok a nič viac k nemu netreba.

Chunk sa dá zapísať štyrmi poľami.
Dvaja susedia sa potom vedia dohodnúť do minúty.

```php
$chunk = [
    'from' => 'sused A',
    'to' => 'sused B',
    'resource' => 'chladnicka',
    'window' => '18:00-19:00',
];

$agreed = $chunk['from'] !== $chunk['to']
    && $chunk['resource'] !== ''
    && $chunk['window'] !== '';
```

Toľko stačí na prvý prenos.
Zvyšok siete sa postaví až potom, keď prvé dva uzly prežijú ráno.

## Kde sa to láme

Video hovorí, že spolupráca je nutná, akoby ju žiadal fyzikálny zákon.
To je silná veta a slabý dôkaz.
Použiť ju ako motor je dovolené.
Použiť ju ako meranie nie je.

Meraná realita v DSH je číslo, ktoré niekto odčítal.
Nie je to plán, ktorý niekto napísal.

Rozdiel sa dá vidieť aj ako dva riadky kódu.
Prvý riadok tvrdí, druhý meria.

```php
// silná veta
$claim = 'Spolupráca je nevyhnutná';

// ilustračné čísla, nie meranie z DSH
$trials = 20;
$runs = ['with-help' => 18, 'alone' => 9];
$survivalRate = array_sum($runs) / (count($runs) * $trials);
```

Čísla v ukážke sú ilustračné, nie odčítané z DSH.
Tvrdenie sa nedá overiť samo sebou.
Potrebuje meranie, ktoré sa dá skontrolovať a zopakovať.
