# Boot 138: Database transaction and connection coverage

New cases close reachable branches in `PdoConnection`, `ReadWriteConnection`,
`TransactionRetry` and `UnitOfWork`. Database coverage rises to 75.50% lines,
70.31% methods and 48.00% fully covered classes. No runtime source changed.

## What changed

- `tests/Database/DriverSeamTest.php`: a bound execute returns the row count
  and last insert id, silent PDO failures become runtime exceptions for exec
  and prepare, and a driver that reports no name is refused.
- `tests/Database/ReadWriteConnectionTest.php`: pass-through contract methods
  delegate to the primary, a prepared read after a write stays on the primary,
  and a transaction returns the callback value and rolls back.
- `tests/Database/TransactionRetryTest.php`: negative integer and closure
  backoffs are refused, and the default jittered backoff retries a conflict.
- `tests/Database/UnitOfWorkTest.php`: a nested scope commits its savepoint and
  returns the callback value, and an outermost rollback closes the transaction.
- `bin/build/core-coverage.php`: the Database floors rise from 7321/6250/4400
  to 7549/7031/4800 basis points.

## Measured clean-tree run

Measured on 2026-12-30 with the full suite without `.env`:

- Database: 1060/1404 lines (75.50%, floor 75.49%), 135/192 methods (70.31%,
  floor 70.31%), 12/25 classes (48.00%, floor 48.00%).
- Other slices stay at their Boot 137 values: Core 99.67%, Tooling 79.52%,
  KernelTheme 97.92% lines.

## Verification

- `vendor/bin/phpunit tests/Database/TransactionRetryTest.php
  tests/Database/UnitOfWorkTest.php tests/Database/DriverSeamTest.php
  tests/Database/ReadWriteConnectionTest.php`: exit 0 (48 tests, 114
  assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/core-now5.xml`: exit 0.
