# Closing gate — last recorded run

The rules are in `.opencode/rules/rules.md` (closing gate, "When tests run"). This file only holds the
record.

## Last gate

The baseline for the next task: read it instead of running the suite. Replace the `Last gate:` line
after every gate run, pass or fail, and commit it with the work it verified. Format: date, base commit,
command, result.

Last gate: 2027-01-01, base `eb3cd15` + uncommitted claim numbering and dates, `AQ-` number on documents, customer cell phone and sign-out confirmation, `npm run module:codegen` — **PASSED** (exit 0): Vitest 1,087 passed; build; doctor; PHPStan 0 errors; Pint; `composer audit` clean; `php artisan test --parallel` 3,521 passed, 8 skipped.

The record **covers the current code** only when all of these hold:

1. It says the gate passed.
2. `git log -1 --format=%h -G"^Last gate:" -- docs/agent/gate.md` gives the commit that recorded it.
3. `git diff --stat <commit> -- app src routes database config bootstrap resources tests composer.lock package-lock.json`
   is empty, and `git status --short` lists no untracked file in those paths.
