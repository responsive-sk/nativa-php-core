---
term: "Worker"
aliases: ["workers", "worker process", "PHP-FPM worker"]
translation: "worker"
---

A worker is one process or thread that serves requests in a service.
In the benchmark all three sides have the same number of workers in every
pass.
PHP-FPM has four static workers and Apache event MPM has four workers with
sixteen threads.

A worker carries the state of a client connection, so the worker and thread
count affects how many requests are served at once.

## Example

The pool in `bin/lab/docker/php/php-fpm.pool.conf` holds four static workers
and the entrypoint fills the count from the `PHP_WORKERS` variable:

```ini
[www]
pm = static
pm.max_children = __PHP_WORKERS__
```
