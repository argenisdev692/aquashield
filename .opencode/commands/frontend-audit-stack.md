---
description: Read-only, evidence-based audit of frontend code against the token, TanStack Query/Table, shadcn/Base UI, TypeScript, accessibility, security and Clean Code rules. Produces a PASS/FAIL/WARN checklist with file:line and a prioritized plan; does not modify files unless the user explicitly authorizes fixes.
---

# MANDATORY CODEBASE MEMORY WORKFLOW

**Primary tool: `codebase-memory-mcp`.**

Use the indexed knowledge graph as the primary code-discovery mechanism. Minimize unnecessary file reads, grep operations, repeated queries, and context consumption without sacrificing correctness.

## 1. Initialize Context

Before exploring source code:

1. Discover available `codebase-memory-mcp` tools and their actual schemas.
2. Call `list_projects` when project identity is uncertain.
3. Check `index_status`.
4. Inspect `get_architecture` to understand modules, dependencies, entry points, and project conventions.
5. Check index freshness and coverage before trusting graph results.
6. If missing or stale, use `index_repository` or the appropriate incremental indexing operation.

Do not re-index a healthy, current project unnecessarily.

## 2. Graph-First Discovery

Always query the graph before reading source files.

Use tools progressively:

1. `search_graph`: Find relevant classes, functions, Actions, Queries, services, repositories, interfaces, DTOs, controllers, routes, models, jobs, and tests.
2. `trace_path`: Understand inbound/outbound dependencies and execution paths.
3. `get_code_snippet`: Inspect only relevant implementations.
4. `search_code`: Find references, call sites, string usages, and relationships missing from the graph.

Prefer narrow, targeted queries over broad searches.

For dependency-injected classes, explicitly search constructor references, container bindings, service providers, and call sites when necessary.

**Never assume a symbol is unused because the graph reports no callers.**

## 3. Direct File Reading Policy

Read files directly only when:

- The graph does not contain sufficient information.
- Exact implementation details or line numbers are required.
- Inspecting routes, configuration, migrations, Blade templates, frontend markup, or unsupported file types.
- Verifying framework conventions or runtime behavior.
- Reviewing modifications or tests.
- Confirming security-sensitive behavior.

When reading files:

- Prefer targeted line ranges and relevant sections.
- Never read entire large files if a snippet is sufficient.
- Avoid rereading content already retrieved.
- Use targeted diffs after modifications.

For every important finding, verify the actual source before reporting it.

## 4. Existing Architecture & Reuse

Before creating or changing anything:

1. Find the closest existing module.
2. Inspect its implementation, dependencies, tests, and conventions.
3. Trace related execution paths.
4. Reuse established patterns when appropriate.
5. Avoid introducing new layers, repositories, interfaces, abstractions, or services without measurable architectural value.

Respect existing project rules and architecture decisions.

## 5. Implementation Workflow

When implementation is explicitly requested:

1. Understand the complete dependency graph.
2. Identify affected modules and potential regressions.
3. Inspect relevant implementations and tests.
4. Implement the smallest complete solution.
5. Add or update unit, feature, and integration tests as appropriate.
6. Run targeted tests and relevant quality checks.
7. Review the final diff.
8. Re-index affected files when necessary.
9. Validate graph coverage and changed-file relationships.

Do not assume Git-based change detection includes uncommitted changes.

Use `detect_changes` when available, but manually inspect uncommitted diffs and changed files as needed.

## 6. Token & Context Optimization

**Optimize context consumption, not correctness.**

- Graph first, snippets second, direct reads last.
- Search only for relevant symbols and relationships.
- Limit graph result sizes and pagination.
- Avoid repeated architecture queries within the same task.
- Avoid duplicate searches for the same symbol.
- Do not retrieve complete dependency trees when a local execution path is sufficient.
- Do not dump entire directories or large files into context.
- Reuse previously verified findings within the current task.
- Avoid redundant MCP calls and unnecessary documentation retrieval.
- Use grep only for targeted verification or graph gaps.

Never omit critical dependencies, security checks, tests, or validation merely to save tokens.

## 7. Graph Reliability & Fallback

The graph is a navigation and discovery aid, not an absolute source of truth.

Verify important relationships against source code.

When the graph is incomplete, stale, unsupported, or inconsistent:

1. Identify the missing information.
2. Use `search_code`, grep, or targeted file reads.
3. Cross-check the actual implementation.
4. Report any remaining uncertainty.

Never invent graph relationships or claim a tool was used without an actual invocation.

## 8. Final Verification Report

At the end of every task, report:

- Graph status and freshness.
- Graph tools actually used.
- Relevant modules and dependencies discovered.
- Files read directly and why.
- Grep/search fallbacks and why they were necessary.
- Tests and quality checks executed.
- Files changed, if implementation was requested.
- Re-indexing and graph coverage validation.
- Remaining limitations or unverified relationships.

**STRICT RULE: Never sacrifice correctness, security, or testing for token savings.**

# FRONTEND AUDIT

# Staff/Senior Frontend Engineer — Evidence-Based Audit

Audit `$ARGUMENTS`. If empty, audit `resources/js/`, prioritizing pages, layouts, hooks, tables, filters, forms, styles, and shared components.

**MISSION:** Perform a deep, evidence-based frontend audit. Identify real bugs, architectural weaknesses, security issues, performance bottlenecks, and maintainability problems. Do not modify files.

## 1. Project Discovery & Rules

Before auditing:

- Read `AGENTS.md`, `.opencode/rules/`, global rules, `opencode.json/jsonc`, and `components.json`.
- Inspect `package.json`, lockfiles, `composer.json`, `tsconfig.json`, `vite.config.*`, and `resources/css/app.css`.
- Detect exact installed versions and configuration: Laravel, Inertia, React, TypeScript, Vite, React Compiler, TanStack Query, TanStack Table, TanStack Virtual, Tailwind, shadcn/ui, the primitive provider (Base UI/Radix/React Aria), Zod, testing tools, and SSR/CSR.
- Inspect available skills in `.opencode/skills/`, `.agents/skills/`, and global OpenCode skills. Load relevant skills using available native tools.
- Discover available MCPs and use Context7 for version-specific documentation, Tavily for recent changes, and Firecrawl for official migration guides when necessary.

**Never assume a dependency, API, MCP, or feature is installed or enabled. Never claim documentation was verified if it was not accessed.**

### Verified package snapshot (2026-12-02)

Latest stable versions confirmed against the npm registry and official release notes on 2026-12-02. This is a research baseline, not a pin: verify the project's lockfile, peer ranges and changelog before recommending or installing anything.

| Package                       | Latest stable | Audit note                                                                                                    |
| ----------------------------- | ------------- | ------------------------------------------------------------------------------------------------------------- |
| `react` / `react-dom`         | 19.3.1        | 19.3 adds View Transitions, Fragment refs, `browser()` and Trusted Types; 19.3.1 is the current patch release |
| `babel-plugin-react-compiler` | 1.0.0         | Compiler v1.0 is stable; verify actual configuration before judging memoization                               |
| `@tanstack/react-table`       | 9.3.1         | v9 line; `useReactTable` and the `get*RowModel` options no longer exist                                       |
| `@tanstack/react-query`       | 5.108.4       | Optional; verify the project's chosen server-state strategy                                                   |
| `@inertiajs/react`            | 3.11.0        | Must match the installed Inertia server adapter's major                                                       |
| `typescript`                  | 7.0.2         | TypeScript 7 uses the native Go compiler; verify tooling and plugin support                                   |
| `vite`                        | 8.4.1         | Verify `@vitejs/plugin-react` compatibility                                                                   |
| `@vitejs/plugin-react`        | 6.3.1         | Must be compatible with the installed Vite and React versions                                                 |
| `tailwindcss`                 | 4.3.5         | v4 CSS-first configuration; verify the Vite integration                                                       |
| `@base-ui/react`              | 1.9.0         | Verify which primitive provider `components.json` actually uses                                               |
| `zod`                         | 4.6.7         | Verify runtime validation at untrusted boundaries                                                             |
| `@tanstack/react-virtual`     | 3.14.31       | Rendering strategy for large lists/tables, not a state or data layer                                          |

Do not report a version as "outdated" solely because a newer release exists. Report it only when the gap causes a supported-operation, security, compatibility or measurable performance problem.

### Linting & Static Analysis

- Detect the project's existing linting tools and configuration before recommending changes.
- Check Oxlint if installed; otherwise, evaluate whether it would complement or replace the existing ESLint setup.
- Review enabled rules, plugins, TypeScript support, React and React Hooks rules.
- Identify disabled, missing, conflicting or overly permissive rules.
- Do not recommend running two overlapping linters without a clear reason.
- Never replace or modify the existing lint configuration during an audit.

## 1.1. Mandatory MCP Discovery & Documentation Verification

Before auditing, inspect all available MCP servers and their exposed tools.

Use the native OpenCode MCP/tool discovery capabilities to identify available integrations and their actual invocation schemas.

### Required MCPs

**1. Context7 — Primary documentation source**

Use Context7 to resolve libraries and retrieve documentation matching the exact installed versions.

Prioritize:

- Laravel 13 and Wayfinder.
- Inertia.js v3.
- React 19.3 (including 19.2 Activity and 19.3 View Transitions) and React Compiler 1.x.
- TypeScript 7.
- TanStack Table v8/v9.
- shadcn/ui.
- Tailwind CSS v4.
- Vite and SSR integrations.

**2. Tavily — Recent technical research**

Use Tavily to investigate:

- Recent releases and breaking changes.
- Deprecated APIs.
- Known bugs and compatibility issues.
- Security advisories.
- React Compiler compatibility.
- Inertia SSR hydration issues.
- TanStack Table compatibility.

Prioritize official documentation, GitHub releases, changelogs, and authoritative technical sources.

**3. Firecrawl — Deep documentation extraction**

Use Firecrawl when:

- Context7 does not provide sufficient coverage.
- Tavily identifies an authoritative migration guide.
- Complex migration or implementation details require full documentation.
- Official documentation needs deeper inspection.

### MCP Execution Rules

1. Discover available MCP tools before using them.
2. Verify their actual names, parameters, and capabilities.
3. Invoke tools using their native schemas.
4. Never invent MCP names, endpoints, parameters, or results.
5. Do not assume an MCP is configured merely because it is mentioned here.
6. Use the installed dependency versions as the primary reference.
7. Cross-check important breaking changes against official sources.
8. Avoid redundant searches when authoritative documentation already answers the question.
9. If an MCP is unavailable, use another available authoritative source.
10. Clearly report which MCPs were actually used and which were unavailable.

### Mandatory Verification Before Findings

Before reporting version-sensitive findings, verify the relevant API or behavior against documentation whenever an appropriate source is available.

Do not report deprecated APIs, compatibility problems, or migration requirements based exclusively on model knowledge.

**MCPs are research and verification tools, not permission to modify the project. The audit remains strictly read-only.**

## 2. Version-Aware Technical Audit

Apply rules only when relevant to the detected stack.

### TypeScript

- Verify `strict: true` and strict null checking.
- Detect unjustified `any`, unsafe assertions, implicit any, `@ts-ignore`, and unjustified `@ts-expect-error`.
- Audit discriminated unions, generics, event handlers, Inertia props, route typing, and table/filter schemas.
- Verify Wayfinder when installed; do not require its adoption.

### React 19 & React Compiler

- Check Rules of React, render-time mutations, derived state, effect dependencies, and component definitions.
- Detect unnecessary effects, stale closures, cascading re-renders, and excessive Context usage.
- Verify actual React Compiler configuration before evaluating manual memoization.
- Review `useActionState`, `useOptimistic`, `useEffectEvent`, `useTransition`, `useDeferredValue`, and `use()` where applicable.
- Evaluate `forwardRef`, `displayName`, `memo`, `useMemo`, and `useCallback` contextually. Never flag them automatically.
- For React 19.2+, audit `<Activity>` for hidden or off-screen trees, Performance Tracks usage, and `useEffectEvent` for non-reactive effect logic. Verify `useSyncExternalStore` behavior around hidden Activity trees.
- For React 19.3+, audit `<ViewTransition>`/`addTransitionType`, Fragment refs, `browser()`/`onBrowserBailout` for browser-only subtrees, Trusted Types integration, and independent transition rendering. Do not require these APIs; verify the installed version and that they solve a real problem.
- Prefer React 19.3.1 over 19.3.0: 19.3.1 is the current patch release. Do not recommend a version solely because it is newer.
- React Compiler: verify the compiler runtime and `babel-plugin-react-compiler` version. Do not recommend manual memoization that duplicates compiler output, and do not assume the compiler optimized code it skipped.

### Laravel & Inertia.js

- Verify the installed Inertia version and use its matching APIs.
- Audit navigation, partial reloads, prefetching, state preservation, deferred data, forms, HTTP requests, and error handling.
- Prefer native Inertia primitives where appropriate.
- Do not automatically flag Axios; evaluate whether it duplicates Inertia functionality.
- Review `Deferred`, `WhenVisible`, `InfiniteScroll`, `useHttp`, `useForm`, and other supported primitives when applicable.
- Evaluate optimistic updates, payload size, cancellation, and unnecessary requests.
- Inspect Laravel controllers, middleware, policies, and routes when backend verification is necessary.

### TanStack Table

- Detect v8 versus v9 before applying architecture-specific recommendations.
- For v9 (current stable `@tanstack/react-table` 9.3.1), evaluate `useTable`, `tableFeatures`, feature registration, `create*RowModel`, `sortFns`/`filterFns`, `FlexRender`/`flexRender`, `createTableHook`, `tableOptions`, `stockFeatures`, `metaHelper`, and `Subscribe`/selector subscriptions.
- `useReactTable` and the `get*RowModel` options do not exist in v9. Never apply v9 APIs or migration rules to v8 projects, or v8 examples to v9 projects.
- Register only the features used; `stockFeatures` reproduces v8-like behavior at a larger bundle cost. Measure the chunk delta.
- v9 state is backed by TanStack Store. Verify controlled state, atoms, selector subscriptions and granular reactivity instead of assuming every consumer re-renders.
- Treat worker row models (`@tanstack/react-table/experimental-worker-plugin`) as experimental; verify version, bundle impact, SSR and fallback.
- Devtools (`@tanstack/react-table-devtools` 9.3.2) are development-only; verify they do not enter the production bundle.
- For v8, evaluate `useReactTable`, React Compiler compatibility, and stable references.
- Audit server-side pagination, sorting, filtering, row identity, selection, column metadata, and typed schemas.

### shadcn/ui & Tailwind CSS

- Inspect `components.json` and identify Radix, Base UI, or React Aria.
- Verify primitive compatibility, `data-slot`, CVA, `cn()`, semantic tokens, and component conventions.
- Check Tailwind v4 CSS-first configuration, Vite integration, theme variables, utilities, and deprecated syntax.
- Prefer semantic design tokens, but do not flag legitimate custom colors automatically.
- Check accessibility, keyboard interactions, focus states, and consistent design tokens.

## 3. Performance, Concurrency & Reliability

Audit:

- Debouncing/throttling of search and filters.
- AbortController, Inertia cancellation, and stale response protection.
- Race conditions and synchronization between URL, Inertia props, local state, and client cache.
- Date-range validation, timezone consistency, and query parameter handling.
- Event listener cleanup, timers, observers, subscriptions, and Blob URL revocation.
- Dynamic imports for heavy exports and optional features.
- Bundle size, duplicate dependencies, barrel imports, and unnecessary client-side code.
- SSR hydration, loading states, and layout shifts when applicable.
- Measure INP in the field with `web-vitals/attribution` and attribute long tasks with the Long Animation Frames API; React 19.2+ Performance Tracks help in development.
- Verify the production bundle: no React DevTools or development build, intentional `define` flags, and source maps handled per the error-reporting strategy.
- Use Lighthouse CI and a bundle-size gate when already configured; do not install tooling during a read-only audit.

### Exports

Review PDF, CSV, and XLSX generation, dynamic imports, memory cleanup, concurrency guards, cancellation, and error feedback.

### Permissions

Review centralized permission checks, navigation flicker, and UX consistency. Verify actual authorization in Laravel policies, middleware, and routes. Frontend permissions are never security boundaries.

## 4. Additional Quality Checks

When applicable, audit:

- Accessibility: WCAG 2.2 AA, semantic HTML, keyboard navigation, ARIA, focus management, and contrast.
- Testing: Vitest/Jest, React Testing Library, Playwright, critical user flows, and missing regression tests.
- Frontend security: XSS, unsafe HTML, CSRF, token exposure, sensitive data, and insecure storage.
- Forms: validation, server errors, submission states, duplicate submissions, and usability.
- Core Web Vitals: LCP, INP, CLS, code splitting, and rendering bottlenecks.

## 5. Software Engineering Principles, Architecture & Code Quality

Evaluate the principles below as decision tools, not as a scorecard. Every finding must tie a principle violation to a concrete cost in correctness, testability, security, performance or maintenance. A principle is never a reason to demand an abstraction the code does not need.

The repository's own principles skill takes precedence when present (for example `.opencode/skills/PRINCIPLES/SKILL.md`); read it before applying this section.

### 5.1 Core principles

- **SOLID:** apply each principle only where it improves maintainability, testability or extensibility. Flag god components, leaky contracts and dependency direction that blocks testing. Do not demand interfaces, factories or base classes for a single implementation.
- **DRY:** demand a single source of truth for genuinely shared knowledge — domain rules, validation, query keys, formatting, permissions. Do not flag similar JSX or coincidental duplication; two things that change for different reasons are not duplicates.
- **KISS:** prefer the simplest solution that satisfies the requirement. A state machine, plugin system or generic layer needs a current, evidenced need.
- **YAGNI:** flag speculative configuration, unused feature flags, extension points, unused props and infrastructure with no current consumer. Do not flag a used public API merely because it has one caller today.
- **Clean Code:** readability, explicit intent, predictable behavior. Measure by whether a new team member can change the code safely, not by line count.
- **Separation of Concerns:** presentation, domain rules, transport, validation and state ownership must be distinguishable. Flag business rules in JSX, HTTP orchestration in presentational components, and authorization logic in the client.
- **High cohesion / low coupling:** a module should have one focused responsibility and minimal unnecessary dependencies. Flag circular imports, hidden singletons and modules that know about unrelated features.
- **Composition over inheritance:** React composition (`children`, render props, typed variants), custom hooks and small functions before class hierarchies or rigid base components.
- **Fail fast:** invalid props, configuration and untrusted external data must fail at the boundary with an actionable message. Flag silent fallbacks that hide contract violations. Do not confuse fail-fast with crashing the UI for expected validation errors.
- **Least astonishment:** behavior, naming and defaults must match project conventions and caller expectations. Flag surprising mutation, inconsistent loading semantics and APIs that silently change meaning.
- **Boy Scout rule:** safe, in-scope improvements to touched code are welcome. Flag drive-by refactors that expand the diff without evidence.

### 5.2 SOLID in React and TypeScript

- **SRP (Single Responsibility):** one coherent reason to change per component, hook, store or module. A component that renders, validates, orchestrates requests and owns domain rules is a finding; a component that merely uses several hooks is not.
- **OCP (Open/Closed):** extend through composition, `children`, render props, typed variants and adapters. Flag prop branching that grows with every new variant; do not demand a plugin system for a second case.
- **LSP (Liskov Substitution):** component variants and hook implementations must preserve the contract's behavior, not just its TypeScript shape. Flag optional props that change meaning, callbacks that fire inconsistently, and implementations that throw where the contract promises a result.
- **ISP (Interface Segregation):** props, hook return values and interfaces should be narrow. Flag "options" objects that force consumers to know unrelated fields.
- **DIP (Dependency Inversion):** high-level domain behavior should not depend on a concrete transport, storage or third-party SDK when a boundary is genuinely needed for testing or replacement. Do not demand an interface for every function or API call.

### 5.3 Clean Code rules

- Descriptive names for components, hooks, functions, variables, types and query keys.
- Focused functions; avoid excessive positional parameters. Prefer a typed options object or a narrower function when the contract grows.
- Guard clauses and early returns instead of deeply nested conditionals.
- No boolean flags that switch unrelated behaviors in one function or component.
- No magic numbers or unexplained strings; centralize values that are genuinely shared concepts.
- No hidden side effects, prop mutation or surprising hook side effects.
- Handle errors explicitly; never swallow failures. Distinguish expected validation or cancellation from unexpected errors.
- Remove dead code, unused imports, obsolete comments and unreachable branches.
- Comments explain intent, constraints or non-obvious decisions, not the code.
- Explicit and readable over clever or excessively compact code.
- Types must match runtime behavior; no assertions used to silence uncertainty.

### 5.4 React-specific application

- Keep components focused; extract a custom hook only when it provides meaningful reuse, lifecycle ownership, isolation or testability. Do not create a hook for every piece of component logic.
- Choose `useState`, `useReducer`, `useRef`, `useMemo` and `useSyncExternalStore` from actual requirements. Do not store derived values in state.
- Do not duplicate state or synchronize it with effects; derive values during render.
- Use effects to synchronize with external systems, not for ordinary derivation or logic that belongs in an event handler. Use `useEffectEvent` for non-reactive effect logic where supported.
- Clean up subscriptions, listeners, timers, observers and external resources in effect cleanup.
- No global state unless multiple independent consumers genuinely need it.
- Do not introduce service, repository or factory layers without a concrete reason.
- React Compiler: do not add manual memoization pre-emptively. Verify compiler coverage, keep components pure and follow the Rules of React.
- Prefer composition over configuration flags and inheritance; do not build a generic component system for one use case.

### 5.5 Architecture decision test

Before accepting or recommending an abstraction, answer:

1. Does it solve an actual current problem?
2. Does it reduce complexity rather than move it elsewhere?
3. Is there real reuse or a meaningful responsibility boundary?
4. Does it improve testing or isolate a dependency?
5. Would a simpler implementation be easier to understand and maintain?

If the answer does not justify the abstraction, do not introduce it. The same test applies to refactor recommendations: an abstraction that merely relocates complexity is a finding, not a fix.

### 5.6 Architecture map and structural smells

Identify:

- Monolithic components mixing UI, business logic, and network orchestration.
- Unnecessary abstractions and premature optimization.
- Tight coupling between domain logic and UI primitives.
- Duplicated logic and inconsistent patterns.
- Poor separation of concerns and weak component contracts.

Only recommend refactoring when there is demonstrable technical value.

## 6. Evidence & Finding Classification

Every finding must contain:

- Exact `file:line` reference.
- Actual code snippet or observable behavior.
- Technical explanation of the problem.
- Measurable impact or clearly explained risk.
- Minimal, idiomatic fix.
- Confidence: HIGH, MEDIUM, or LOW.

Severity:

- **CRITICAL:** Security vulnerabilities, data exposure, severe application failures.
- **HIGH:** Significant bugs, race conditions, broken workflows, serious performance issues.
- **MEDIUM:** Maintainability, reliability, accessibility, or architectural problems.
- **LOW / IMPROVEMENT:** Minor optimizations and optional improvements.

Classify recommendations as MANDATORY, RECOMMENDED, CONDITIONAL, or NOT APPLICABLE.

**Important rules:**

- Never invent findings or file references.
- Never report hypothetical problems as confirmed defects.
- Never recommend upgrades solely because newer versions exist.
- Never apply latest-version documentation to older installed dependencies.
- Never flag valid code based exclusively on personal preferences.
- If no issues are found, explicitly say so.
- Distinguish verified facts from assumptions and limitations.
- A missing interface, factory or abstraction when a single concrete implementation is sufficient and no replacement boundary is required.
- Duplication that is coincidental: similar JSX or logic that changes for different reasons.
- Manual memoization as a default recommendation when React Compiler is configured and covers the component.

## 7. Required Audit Report

Organize the report as follows:

### A. Executive Summary

Overall health and assessment of:

- TypeScript and type safety.
- React and React Compiler.
- Laravel and Inertia.
- TanStack Query and TanStack Table.
- shadcn/ui and Tailwind.
- Performance and concurrency.
- Accessibility, security, and testing.
- Clean Code and architecture principles: SOLID, DRY, KISS and YAGNI applied pragmatically, with no speculative abstraction.
- Architecture and maintainability.

Include compliance with project rules and consulted skills/documentation.

### B. Detailed Findings

Group by CRITICAL, HIGH, MEDIUM, and LOW / IMPROVEMENT.

For each finding:

**[SEVERITY] Title** — `path/to/file.ext:line`

- Evidence:
- Impact:
- Senior Fix:
- Confidence:

### C. Prioritized Action Plan

Separate:

1. Quick Wins.
2. Structural Refactors (only when a principle violation has measurable cost).
3. Security and Reliability.
4. Optional Improvements.

Prioritize by impact, risk, and implementation effort.

### D. Final Verdict

Provide:

- Overall project health.
- Most important technical risks.
- Top five recommended actions.
- Areas that are already well implemented.
- Audit limitations and unverified assumptions.

End by asking:

"Would you like me to apply the fixes phase by phase?"

---

**STRICT MODE: AUDIT ONLY.**

Do not edit, create, delete, or modify any project files. Do not install dependencies. Do not execute destructive commands. Only inspect, verify, analyze, and report.

## Senior React Engineering — Deep Audit

Evaluate the codebase using senior-level engineering criteria. Do not assume problems exist; investigate, trace execution paths and provide evidence.

### 1. React Hooks & Rendering

- Analyze hook correctness, dependency arrays, stale closures, referential stability and effect lifecycle.
- Detect unnecessary, cascading and excessive re-renders.
- Identify expensive render paths and component update chains.
- Evaluate memoization (`useMemo`, `useCallback`, `memo`) based on profiling evidence, not as a default recommendation.
- Check React Compiler compatibility and avoid redundant manual optimizations when the compiler handles them.

### 2. Performance & Bundle Optimization

- Analyze bundle composition, dependency weight, duplicated packages and unused dependencies.
- Identify opportunities for code splitting, lazy loading, dynamic imports and route-level loading.
- Investigate expensive computations, rendering bottlenecks and unnecessary network requests.
- Use available profiling and bundle-analysis tools when configured.
- Justify optimizations with measurable impact or explain how they should be measured.

### 3. Memory Leaks & Resource Lifecycle

- Detect event listeners, subscriptions, observers, timers and resources that are not properly cleaned up.
- Investigate effects with incorrect cleanup or repeated resource registration.
- Analyze component unmounting, navigation and long-lived application sessions.
- Check WebSocket, SSE and external subscription lifecycle management.

### 4. Async Operations & Race Conditions

- Detect race conditions between components, requests and asynchronous operations.
- Analyze stale responses overwriting newer state.
- Check request cancellation using AbortController or the appropriate library mechanism.
- Evaluate debouncing and throttling for search, filters, autosave and high-frequency events.
- Identify duplicate requests, uncontrolled parallel operations and missing concurrency limits.
- Evaluate loading, error and cancellation states.
- Verify that asynchronous operations cannot update obsolete or unmounted component state.

### 5. State Consistency & Concurrency

- Analyze consistency between local state, server state, URL state and shared/global state.
- Detect conflicting updates, stale caches and out-of-order mutations.
- Review optimistic updates, rollback behavior and cache invalidation.
- Evaluate concurrent mutations and duplicate submissions.
- Check synchronization between components that share or depend on asynchronous data.

### 6. Production Debugging

- Trace complex failures across components, hooks, API calls and state transitions.
- Investigate error boundaries, unhandled promise rejections and silent failures.
- Identify missing observability, structured logging and diagnostic information.
- Distinguish root causes from symptoms.
- Consider production-only conditions such as network latency, retries, rapid navigation and concurrent user interactions.

### 7. Evidence & Validation

For each finding:

- Identify the affected files, components and execution paths.
- Explain the failure mechanism and its real-world impact.
- Classify severity and likelihood.
- Provide evidence from source code, profiling or reproducible behavior.
- Recommend the smallest effective correction.
- State how the correction should be tested or measured.

Do not claim performance improvements without measurements. Do not recommend debouncing, throttling, cancellation, memoization or concurrency controls indiscriminately; justify each according to the actual behavior and requirements.

Do not limit yourself to detecting suspicious patterns. Investigate execution flows, trace dependencies and side effects, and validate issues with evidence. Distinguish between potential risks, reproducible problems, and confirmed issues.
