---
term: "Worker"
aliases: ["workery", "workera", "workerov", "workerom", "workeroch", "workermi", "worker proces", "worker PHP-FPM"]
translation: "worker"
---

Worker je jeden proces alebo vlákno, ktoré v službe obsluhuje požiadavky.
V benchmarku majú tri strany rovnaký počet workerov v každom prechode.
PHP-FPM má štyri statické workery a Apache event MPM štyri workery
so šestnástimi vláknami.

Worker nesie stav klientského spojenia, preto počet workerov a vlákien
ovplyvňuje, koľko požiadaviek sa obslúži naraz.

## Príklad

Pool `bin/lab/docker/php/php-fpm.pool.conf` drží štyri statické workery
a entrypoint dosadí počet z premennej `PHP_WORKERS`:

```ini
[www]
pm = static
pm.max_children = __PHP_WORKERS__
```
