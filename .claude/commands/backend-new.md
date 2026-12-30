---
description: Builds a Laravel backend module that the CRUD generator does not cover. FLAT or PROGRESSIVE is decided by the documented escalation triggers. Writes code, tests it and closes the gate. For simple CRUD use /backend-new-crud; for unclear scope use /ssd-artifact.
---

# BACKEND NEW

**Request:** `$ARGUMENTS`. If empty, ask for the module scope. Do not invent a feature.

**Mode: WRITE.** This command implements. Rules live in `rules.md` and the skills; this file is only
the order of work.

## 1. Preconditions

- Orient from the graph before opening source: `.opencode/rules/rules.md` §E1–E5 (mandatory).
- Pick the right tool. Simple CRUD → `/backend-new-crud`. Scope not agreed → `/ssd-artifact`.
- Ask only blocking questions: authorisation, ownership or tenancy, destructive behaviour, data
  meaning, external side effects. Never guess these.

## 2. Read

| Always                                               | Why                            |
| ---------------------------------------------------- | ------------------------------ |
| `.opencode/rules/rules.md`                           | stack, index workflow, gate    |
| `.opencode/skills/backend-php/SKILL.md`              | PHP 8.6 + Laravel 13 contracts |
| `.opencode/skills/backend-php/SKILL-ARCHITECTURE.md` | modes, triggers, boundaries    |
| `.opencode/skills/owasp/SKILL.md` + `owasp/STACK.md` | security, both halves          |
| `.opencode/skills/PRINCIPLES/SKILL.md`               | before any abstraction         |

Read `.opencode/skills/performance-debugging/SKILL.md` when the module has queues, cache,
concurrency, large datasets or exports.

## 3. Decide the mode

PROGRESSIVE needs **at least 2 of the 4 triggers** in `SKILL-ARCHITECTURE.md` §4, each with
evidence. Otherwise FLAT. Declare it in the module's `ARCHITECTURE.md`, copied from
`stubs/architecture/`.

## 4. Plan

Before writing, state in a few lines: mode and evidence, invariants with where each is enforced and
tested, files to create, schema or API changes, and affected modules.

## 5. Build

Schema and constraints → domain or business rules → persistence and adapters → HTTP, validation and
authorisation → routes and provider → tests alongside each step. Reuse the closest existing module.
Touch nothing unrelated.

## 6. Close

Test order: `.opencode/rules/rules.md`, "When tests run". No test before the change; only the module's
tests while iterating.

Review the final diff first. Then, last, one of these, once:

```bash
npm run module:codegen   # a Data class, enum, model or controller changed (includes module:done)
npm run module:done      # otherwise
```

Update the "Last gate" record in `docs/agent/gate.md`, then re-index and run `check_index_coverage` on
the changed paths (`rules.md`, closing gate).

## 7. Report

Mode and trigger evidence · files changed · security and invariants with their tests · database and
concurrency decisions · exact commands and results (say what was not run) · graph tier and tools
used · accepted debt.
