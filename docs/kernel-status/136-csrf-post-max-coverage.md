# Boot 136: CsrfMiddleware post_max_size coverage

`CsrfMiddleware::postMaxBytes()` had three uncovered lines: an empty
`post_max_size` value and the `g` and `k` unit branches. The four new cases
close all three and raise Core coverage to 99.67% lines, 98.38% methods and
89.86% fully covered classes. No runtime source changed.

## What changed

- `tests/Support/Fakes/MiddlewareIni.php`: a namespaced `ini_get()` proxy for
  `Modules\Core\Interfaces\HTTP\Middleware`, loaded from `tests/bootstrap.php`
  before the first test. `post_max_size` is `PHP_INI_PERDIR`, so the override
  is scoped to one call and delegates to the real `ini_get()` outside it.
- `tests/Http/CsrfMiddlewareTest.php`: four cases cover an empty value (no
  limit), `1G` (a 999999999 B header fits), `1K` (the refusal names 1024 B)
  and a bare `2048` byte count (the refusal names 2048 B).
- `bin/build/core-coverage.php`: the three floors ratchet from 9955, 9814 and
  8840 basis points to 9966, 9837 and 8985.

## Measured per class

Measured on 2026-12-30 with the full suite without `.env`:

- `Interfaces/HTTP/Middleware/CsrfMiddleware.php`: 68/68 lines, 13/13
  methods, class fully covered.

Core totals on that report:

- Lines: 2715 of 2724, 99.67%, floor 9966 bp (99.66%).
- Methods: 425 of 432, 98.38%, floor 9837 bp (98.37%).
- Fully covered classes: 62 of 69, 89.86%, floor 8985 bp (89.85%).

The remaining 9 lines in 7 classes are the reviewed defensive waivers from
Boot 122, 123 and 125.

## Verification

- `vendor/bin/phpunit tests/Http/CsrfMiddlewareTest.php`: exit 0 (21 tests,
  46 assertions).
- Full suite with Xdebug coverage: 2744 tests, 20399 assertions, 2 skipped.
- `php bin/build/core-coverage.php --clover /tmp/core-now2.xml`: exit 0.
