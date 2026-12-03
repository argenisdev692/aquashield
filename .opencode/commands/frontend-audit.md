---
description: Read-only audit of frontend code against the architecture, React, TypeScript, accessibility, performance and security rules. Produces a PASS/FAIL/WARN checklist with file:line and a prioritised plan. Never modifies project files.
---

# FRONTEND AUDIT

**Target:** `$ARGUMENTS`. If empty, audit `resources/js/` and `resources/css/`.

**Mode: READ-ONLY.** Follow the audit contract in `.opencode/rules/rules.md` (allowed commands,
finding format, severity). Do not fix anything, even if the fix looks obvious.

## 1. Orient

Follow `.opencode/rules/rules.md` §E1–E5 (mandatory). Confirm installed versions in
`package.json`; never report a version as outdated just because a newer one exists.

## 2. Read — the checklist is generated from these, not from memory

| Scope                                 | Source                                               |
| ------------------------------------- | ---------------------------------------------------- |
| React, Inertia, TanStack, forms, a11y | `.opencode/skills/frontend/SKILL.md`                 |
| Placement and invariants              | `.opencode/skills/frontend/SKILL-ARCHITECTURE.md`    |
| Security                              | `.opencode/skills/owasp/SKILL.md` + `owasp/STACK.md` |
| Rendering, bundle, leaks, races       | `.opencode/skills/performance-debugging/SKILL.md`    |
| Abstraction and clean code            | `.opencode/skills/PRINCIPLES/SKILL.md`               |

A rule that is in no skill is not a checklist item. Report it separately as `PROPOSED`.

## 3. Check, in this order

1. **Security** — unsafe HTML, client-only permission checks, secrets or raw errors in the UI.
2. **Correctness** — stale responses, duplicate submissions, effect and cleanup bugs, state with
   two owners.
3. **Accessibility** — keyboard path, focus management, labels, announcements, contrast.
4. **Architecture and types** — the five invariants, generated types, zero `any`.
5. **Performance** — measured re-renders and bundle cost. Without a measurement, report a **risk**,
   not a defect, and say how to measure it.
6. **Doc drift** — a skill claiming what the code does not do is a `FAIL` against the skill.

Do not recommend memoisation, an abstraction or a refactor without a concrete cost it removes.

## 4. Report

Checklist (`PASS` · `FAIL` · `WARN` · `N/A` with reason), findings by severity, prioritised plan,
what is already good, what needs a browser or production data to verify, real command output, graph
tier and tools used.

End with: "Do you want me to apply the fixes phase by phase?"
