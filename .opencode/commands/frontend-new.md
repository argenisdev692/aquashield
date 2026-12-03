---
description: Builds the React + Inertia frontend for an existing backend module — pages, module hooks, tables and Zod forms — from its generated TypeScript types. Writes code, tests it and closes the gate.
---

# FRONTEND NEW

**Request:** `$ARGUMENTS`. If empty, ask for the module scope. Do not invent a feature.

**Mode: WRITE.** This command implements. Rules live in `rules.md` and the skills; this file is only
the order of work.

## 1. Preconditions — verify, do not assume

- Orient from the graph before opening source: `.opencode/rules/rules.md` §E1–E5 (mandatory).
- The backend module exists in `src/Modules/{Module}`.
- Its types are in `resources/js/generated/generated.d.ts`. If they are missing or stale, run
  `npm run module:codegen` first. **Never hand-write a backend type.**
- A screen with no backend module (a purely client-side feature) skips the two checks above; say so.

## 2. Read

| Always                                               | Why                                   |
| ---------------------------------------------------- | ------------------------------------- |
| `.opencode/rules/rules.md`                           | stack, index workflow, gate           |
| `.opencode/skills/frontend/SKILL.md`                 | React, Inertia, TanStack, forms, a11y |
| `.opencode/skills/frontend/SKILL-ARCHITECTURE.md`    | file placement and invariants         |
| `.opencode/skills/owasp/SKILL.md` + `owasp/STACK.md` | security                              |
| `.opencode/skills/PRINCIPLES/SKILL.md`               | before any abstraction                |

Read `.opencode/skills/performance-debugging/SKILL.md` when the screen has async panels, live data,
large lists, heavy widgets or subscriptions.

## 3. Plan

State in a few lines: pages, server-state owner per screen (Inertia props or a query hook), hooks
and schemas to add, and anything that needs a backend change.

## 4. Build

1. `Modules/{ctx}/hooks/` — only for client-owned async data or network writes.
2. `Modules/{ctx}/schemas/` — Zod, required for a mutating form.
3. `Pages/{Ctx}/` — server-first table, filters in the URL, loading, empty and error states.
4. Keyboard path, focus and announcements as in `frontend/SKILL.md` §2.
5. Tests alongside, including an accessibility check per page.

Reuse `Components/ui`, `DataTable` and `Forms`. Touch nothing unrelated.

## 5. Close

```bash
npm run module:done
```

Then re-index and run `check_index_coverage` on the changed paths. Check the page against
`frontend/SKILL.md` §15 and review the final diff.

## 6. Report

Files changed · endpoints consumed · schemas added · exact commands and results (say what was not
run) · what was not verified in a browser · graph tier and tools used · anything that needs a
backend change.
