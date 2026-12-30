---
description: Read-only audit of a backend module or the whole backend against the architecture, security, performance, audit-trail and test rules. Produces a PASS/FAIL/WARN checklist with file:line and a prioritised plan. Never modifies project files.
---

# BACKEND AUDIT

**Target:** `$ARGUMENTS`. If empty, audit `src/`, `app/`, `routes/`, `database/`, `config/` and
`tests/`.

**Mode: READ-ONLY.** Follow the audit contract in `.opencode/rules/rules.md` (allowed commands,
finding format, severity). Do not fix anything, even if the fix looks obvious.

## 1. Orient

Follow `.opencode/rules/rules.md` §E1–E5 (mandatory). List the modules in scope from the disk and
the graph, not from a document.

## 2. Read — the checklist is generated from these, not from memory

| Scope                         | Source                                               |
| ----------------------------- | ---------------------------------------------------- |
| Language and framework        | `.opencode/skills/backend-php/SKILL.md`              |
| Layers, invariants, triggers  | `.opencode/skills/backend-php/SKILL-ARCHITECTURE.md` |
| Security                      | `.opencode/skills/owasp/SKILL.md` + `owasp/STACK.md` |
| Performance, concurrency, ops | `.opencode/skills/performance-debugging/SKILL.md`    |
| Abstraction and clean code    | `.opencode/skills/PRINCIPLES/SKILL.md`               |

A rule that is in no skill is not a checklist item. Report it separately as `PROPOSED`.

## 3. Check, in this order

1. **Security** — authorisation (object, function, property), mass assignment, raw SQL and sort or
   filter allowlists, uploads, exports, secrets and PII in logs.
2. **Data integrity and concurrency** — constraints, transaction scope, races, idempotency,
   after-commit side effects.
3. **Performance** — N+1, indexes against real queries, unbounded datasets, queues, cache.
4. **Architecture** — declared mode against the tree, boundary matrix, invariant registry rows
   (a `review` row nobody reviewed is a `FAIL`).
5. **Tests** — 401, 403, 422, happy path, DB-free handler test where PROGRESSIVE.
6. **Doc drift** — a skill claiming what the code does not do is a `FAIL` against the skill.

Security items are never `WARN`. An invariant with no enforcing test is `WARN` at best.

## 4. Run tests — last

Only after the checklist and findings are written, as set in `.opencode/rules/rules.md`, "When tests
run". No test before this step.

## 5. Report

Checklist (`PASS` · `FAIL` · `WARN` · `N/A` with reason), findings by severity, prioritised plan,
what is already good, what you could not verify, real command output, tests run or record cited,
graph tier and tools used.

End with: "Do you want me to apply the fixes phase by phase?"
