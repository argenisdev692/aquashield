---
name: performance-debugging
description: Evidence-based performance work and deep debugging for React and Laravel — re-render profiling, bundle size, memory leaks, race conditions, queues, cache, database concurrency and intermittent production failures. Load it for a slow screen or endpoint, a flaky or hard-to-reproduce bug, or any code with async work, subscriptions, jobs or caching.
---

# PERFORMANCE AND DEEP DEBUGGING

> React rules → `frontend/SKILL.md`. Laravel rules → `backend-php/SKILL.md`. Security →
> `owasp/SKILL.md`. This file does not restate them.

## 0. Method

1. **Reproduce** or get evidence: a profile, a query log, a trace, a failing test.
2. **Trace** the whole path (graph `trace_path`, then the source).
3. **Name the cause.** A symptom that disappears without an explanation is not fixed.
4. **Fix** with the smallest change.
5. **Prove it:** the same measurement before and after, plus a regression test.

Without a measurement, say **risk**, not **defect**, and never claim an improvement.

## 1. React rendering

- Profile first (React DevTools Profiler, React 19.2+ Performance Tracks).
- Usual causes: state owned too high, a context that changes often, new object identity crossing a
  third-party boundary, effects that set derived state, a large unvirtualised list.
- Fix by moving state down, narrowing the subscription or deriving during render. The React
  Compiler is on: manual memoisation needs a stated reason.

## 2. Bundle

- Compare chunk sizes in the `npm run build` output before and after.
- Lazy-load heavy, optional UI (3D, calendar, editor, charts) behind a skeleton.
- Check for duplicate dependencies (`npm ls <pkg>`) and barrel imports that defeat tree-shaking.
- Devtools never ship in the production bundle.

## 3. Resource lifetime

Everything acquired is released by the same owner: listeners, timers, observers, Echo channels,
object URLs, third-party instances (maps, calendar, editor, canvas), pending requests. Verify by
mounting, unmounting and mounting again. Do not claim a leak without retention evidence.

## 4. Async and race conditions

| Risk                           | Control                                                  |
| ------------------------------ | -------------------------------------------------------- |
| Old response overwrites new    | `AbortController` / TanStack `signal`, key by parameters |
| Double submit                  | pending state disables the action; server stays safe     |
| Optimistic update fails        | roll back and tell the user                              |
| Navigation during pending work | cancel, or ignore the late result                        |
| Several writers, one cache     | invalidate the matching prefix on `onSettled`            |

The client guard is a convenience. The server must still be correct when a request arrives twice.

## 5. Database and concurrency

- Count queries and read `EXPLAIN` before adding an index. Index for real predicates and ordering.
- Large sets: `chunkById`, `lazyById`, cursor pagination, streamed exports.
- Check-then-write needs a unique constraint, an atomic update or `lockForUpdate` inside a
  transaction. Keep transactions short.
- Side effects run after commit. A retried critical operation must be idempotent.

## 6. Queues and cache

- Jobs are safe to run twice. Job timeout stays below the connection's `retry_after`.
- Set bounded retries with backoff, and handle the failed state.
- Long-running workers must not accumulate state between jobs.
- Cache only with a named invalidation rule. Keys include user or tenant when the data does.
  Guard expensive rebuilds against stampedes.

## 7. Intermittent and production failures

1. Collect: exact time, user action, request, release, logs, job record.
2. List what differs from local: latency, concurrency, data volume, cache, queue, timezone, config
   cache, minified build.
3. Form one hypothesis at a time and write the check that would disprove it.
4. Force it: slow network, double click, parallel requests, frozen or shifted time in a test.
5. If it cannot be reproduced, add the log or context that will catch it next time. Say that the
   cause is unconfirmed.

Never log secrets or PII, and never silence the error to close the ticket.

## 8. What this repo has, and what it lacks (checked 2026-12-03)

- **Available:** Telescope, Pail, `laravel-query-detector`, `Components/ErrorBoundary.tsx`, and
  browser failures in the Laravel log as `client.error` (`lib/client-log.ts` → `POST
  /client-errors`).
- **Gaps:** `client.error` carries no stack trace, production source maps are off, and no
  `web-vitals` or bundle analyser is installed. So some browser-only production failures may still
  not be diagnosable. Say so. Adding tooling is a dependency decision that needs approval.
- **React Compiler** runs through `@rolldown/plugin-babel`. It skips some functions (for example a
  `try … finally` body), and Vitest runs without it, so profile before assuming a component is
  memoised.
