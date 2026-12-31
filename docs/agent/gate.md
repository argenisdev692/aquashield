# Closing gate — last recorded run

The rules are in `.opencode/rules/rules.md` (closing gate, "When tests run"). This file only holds the
record.

## Last gate

The baseline for the next task: read it instead of running the suite. Replace the `Last gate:` line
after every gate run, pass or fail, and commit it with the work it verified. Format: date, base commit,
command, result.

Last gate: 2026-12-31, base `4effedd` + uncommitted image lightbox, PHPStan and Pint fixes, openspout 5.21.0 and cbor-php 3.5.2, `npm run module:done` — **PASSED** (exit 0): Vitest 1,083 passed; build; doctor; PHPStan 0 errors; Pint; `composer audit` clean; `php artisan test --parallel` 3,512 passed, 8 skipped.

The record **covers the current code** only when all of these hold:

1. It says the gate passed.
2. `git log -1 --format=%h -G"^Last gate:" -- docs/agent/gate.md` gives the commit that recorded it.
3. `git diff --stat <commit> -- app src routes database config bootstrap resources tests composer.lock package-lock.json`
   is empty, and `git status --short` lists no untracked file in those paths.
