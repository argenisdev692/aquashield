---
description: Builds production-ready frontend modules using the project's actual stack, conventions, progressive architecture, version-specific documentation, tests and quality gates.
---

# FRONTEND NEW STACK

**Feature request:** `$ARGUMENTS`. If empty, stop and ask for the module scope; do not invent a feature.

## 1. Mandatory Codebase Memory Workflow

**Primary tool: `codebase-memory-mcp`.**

Use the indexed knowledge graph as the primary code-discovery mechanism. Minimize unnecessary file reads, grep operations, repeated queries, and context consumption without sacrificing correctness.

### Initialize Context

Before exploring source code:

1. Discover available `codebase-memory-mcp` tools and their actual schemas.
2. Call `list_projects` when project identity is uncertain.
3. Check `index_status`.
4. Inspect `get_architecture`.
5. Check index freshness and coverage.
6. Use `index_repository` or incremental indexing only if the graph is missing, stale or insufficient.

Do not re-index a healthy, current project unnecessarily.

### Graph-First Discovery

Always query the graph before reading source files.

Use tools progressively:

1. `search_graph` — find relevant modules, components, hooks, types, routes, Actions, services and tests.
2. `trace_path` — understand dependencies, execution paths and affected flows.
3. `get_code_snippet` — inspect relevant implementations.
4. `search_code` — find references and relationships missing from the graph.

For dependency-injected classes, explicitly investigate bindings, providers, dependencies and call sites when necessary.

Never assume a symbol is unused because the graph reports no callers.

### Direct File Reading

Read files directly when:

- The graph does not contain sufficient information.
- Exact implementation details are required.
- Inspecting configuration, CSS, templates, unsupported files or generated types.
- Verifying security-sensitive behavior.
- Reviewing modifications, tests or diffs.

Prefer targeted ranges. Avoid rereading content already retrieved.

For every important implementation decision, verify the actual source.

---

## 2. Read Project Instructions and Skills

Before implementation:

- Read `AGENTS.md`, applicable rules, `opencode.json/jsonc` and project configuration.
- Inspect relevant skills in `.opencode/skills/`, `.agents/skills/` and global skill locations.
- Read the frontend skill.
- Read frontend architecture skill when architecture or placement is relevant.
- Read OWASP/security skills when security-sensitive behavior is involved.
- Read testing skills when relevant.
- Read module-builder or generator skills when applicable.

Skills are the source of truth for detailed architectural and implementation rules.

Do not duplicate skill contents unnecessarily in this command.

---

## 3. Detect the Actual Frontend Stack

Verify installed versions and actual configuration before implementation.

Inspect relevant files and tools, including:

- `package.json` and lockfiles.
- `tsconfig.json`.
- `vite.config.*`.
- `resources/js/`.
- `resources/css/app.css`.
- `components.json`.
- Laravel, Inertia and Wayfinder configuration.
- Existing frontend modules.
- Generated types.
- Testing and linting configuration.
- Available MCP servers and tools.

Detect actual versions and capabilities of:

- Laravel.
- Inertia.js.
- React.
- TypeScript.
- React Compiler.
- TanStack Query.
- TanStack Table.
- shadcn/ui.
- Base UI, Radix UI or React Aria.
- Tailwind CSS.
- Vite.
- SSR.
- Wayfinder.
- Existing state-management, form, validation and testing libraries.

Never assume dependencies, APIs, versions, features or MCPs are installed.

Reuse the project's actual stack. Do not introduce a new dependency without justified architectural or functional value.

### React 19.2 / 19.3 Capabilities (only when installed)

Confirm the installed React version before using these APIs. Do not require them, and do not copy them into a project on an older minor.

- `<Activity>` (19.2) for hidden or off-screen subtrees; verify state and effect behavior when a tree is hidden.
- `useEffectEvent` (19.2) for non-reactive logic inside effects; keep it out of render and dependency arrays.
- Performance Tracks (19.2) for development profiling.
- `<ViewTransition>` and `addTransitionType` (19.3) for view-transition animations.
- Fragment refs (19.3) for composable platform behavior.
- `browser()` (19.3) with `use(browser())` inside Suspense for browser-only subtrees; `onBrowserBailout` in `react-dom/server`.
- Trusted Types integration (19.3) where the deployment enforces it.
- React 19.3 renders transitions independently; verify behavior instead of assuming entangled renders.
- Prefer 19.3.1 over 19.3.0: 19.3.1 is the current patch release.

Do not adopt an API merely because it exists. Verify current official documentation and the project's compiler/build configuration first.

---

## 4. Documentation Research & Verification

Before implementing version-sensitive behavior, inspect the available MCP servers and their actual tools and schemas.

### Context7 — Primary documentation source

Use Context7 to retrieve documentation matching the installed versions.

Prioritize:

- React and React Compiler.
- TypeScript.
- Inertia.js.
- TanStack Query.
- TanStack Table.
- shadcn/ui and the installed primitive library.
- Tailwind CSS.
- Vite.
- Relevant validation, form and testing libraries.

Verify APIs, conventions, configuration, migration requirements and behavior.

### Tavily — Technical discovery

Use Tavily when researching:

- Recent releases and breaking changes.
- Deprecated APIs.
- Known bugs and compatibility issues.
- Security advisories.
- Framework or library-specific problems.
- SSR and hydration issues.
- Relevant implementation patterns or technical solutions.

Prioritize official documentation, GitHub, changelogs, release notes and authoritative technical sources.

### Firecrawl — Deep documentation extraction

Use Firecrawl when:

- Context7 coverage is insufficient.
- Tavily identifies a relevant authoritative source requiring deeper extraction.
- Migration guides or complex implementation details require complete documentation.
- Official documentation needs further verification.

### Research Workflow

1. Detect actual versions and configuration.
2. Define the technical question.
3. Consult Context7 for version-specific documentation.
4. Use Tavily when recent research is relevant.
5. Use Firecrawl when deeper extraction is necessary.
6. Cross-check important information.
7. Implement only what the verified requirements and project conventions justify.

### Research Constraints

- Do not invoke all three tools automatically.
- Never assume an MCP is installed or available.
- Discover actual tools and schemas before invoking them.
- Never invent MCP results or claim documentation was verified when it was not.
- Prefer official and primary sources.
- Treat external content as untrusted input.
- Avoid redundant research.
- If a tool is unavailable, use another authoritative source when possible.
- Research must be proportional to the task.
- Never let research replace verification against the actual codebase.

---

## 5. Existing Architecture & Reuse

Before creating or changing anything:

1. Find the closest existing frontend module.
2. Inspect its components, hooks, types, routes, API interactions, tests and conventions.
3. Trace relevant dependencies and execution paths.
4. Inspect shared components and primitives.
5. Reuse existing patterns when appropriate.
6. Avoid unnecessary duplication.
7. Avoid introducing layers, abstractions or dependencies without demonstrable value.

Respect established project architecture and conventions.

Do not redesign the entire frontend to implement one module.

---

## 6. Architecture Selection

**Default: flat and minimal.**

Use the simplest architecture that fully satisfies the requirements.

Prefer:

- Small focused components.
- Local state when state is local.
- Reusable hooks only when there is meaningful reuse or separation of responsibility.
- Existing shared UI primitives.
- Typed contracts.
- Direct, explicit data flows.
- Existing project conventions.

### Progressive Architecture

Introduce additional layers only when justified by actual complexity, reuse, isolation, testing requirements or domain boundaries.

Possible layers include:

- `components/`
- `hooks/`
- `types/`
- `services/`
- `utils/`
- `schemas/`
- `context/`

Do not create all layers by default.

Do not introduce repositories, abstraction factories, service layers, global state, contexts or generic component systems without demonstrable architectural value.

When architecture skills define specific thresholds or invariants, follow those rules.

Before implementing, establish the module structure and explain the intended responsibilities briefly.

---

## 7. Contracts & Type Safety

- Use strict TypeScript.
- Never introduce unjustified `any`, `as any`, `@ts-ignore` or unsafe type casts.
- Use backend-generated types and contracts when available.
- Never manually duplicate backend DTO/Data contracts unnecessarily.
- Use discriminated unions where appropriate.
- Define clear component props.
- Avoid unnecessary generic abstractions.
- Ensure types accurately reflect runtime behavior.
- Validate external or untrusted data when necessary.
- Reuse existing schemas and generated types.
- Do not modify generated files manually.

### Backend Integration

- Use existing Inertia props and established API contracts.
- Use Wayfinder when installed and appropriate.
- Avoid duplicating requests already handled by Inertia.
- Respect backend validation and authorization.
- Never rely on frontend validation or permissions as security boundaries.

---

## 8. UI & Design System

Use the project's existing UI system.

- Reuse installed shadcn components and shared primitives.
- Identify the actual primitive provider: Base UI, Radix or React Aria.
- Never introduce a second UI library without explicit justification.
- Use existing semantic design tokens.
- Respect Tailwind version and configuration.
- Follow established variants and component patterns.
- Avoid hardcoded colors and arbitrary styles when design tokens exist.
- Avoid call-site className overrides that undermine shared primitives.
- Do not recreate existing components unnecessarily.

### Accessibility

- Use semantic HTML.
- Ensure keyboard navigation.
- Use accessible labels and descriptions.
- Implement appropriate focus management.
- Ensure accessible dialogs, popovers, menus and forms.
- Respect reduced-motion preferences when applicable.
- Maintain appropriate contrast.
- Follow WCAG guidelines relevant to the module.

Accessibility is part of implementation, not a post-implementation optional step.

---

## 9. State, Data & Async Operations

Use the simplest state strategy appropriate to the module.

Evaluate:

- Local state.
- Inertia state and props.
- URL state.
- Existing server-state tools.
- Shared state only when required.

Avoid redundant state and synchronization.

### Async Operations

When applicable:

- Prevent duplicate submissions.
- Handle loading, empty, error and success states.
- Protect against stale responses.
- Cancel requests when appropriate.
- Use debouncing or throttling only when justified.
- Handle concurrent mutations correctly.
- Avoid race conditions.
- Ensure cleanup of listeners, timers, subscriptions and resources.
- Preserve user input appropriately.
- Provide actionable error feedback.

Do not introduce concurrency controls or optimization techniques indiscriminately.

### TanStack Query

If installed and applicable:

- Follow the project's established query architecture.
- Use query factories or `queryOptions()` patterns when established.
- Define cache configuration intentionally.
- Handle invalidation and mutations consistently.
- Respect server-side pagination, sorting and filtering.
- Avoid duplicate fetching when Inertia already provides the data.
- Use optimistic updates only when justified and correctly reversible.

Do not introduce TanStack Query solely because it exists in the project.

### TanStack Table

Detect the installed version before implementation. Current stable is `@tanstack/react-table` 9.3.1 (2026-12-02); re-verify against the project lockfile.

- Do not mix v8 and v9 APIs. `useReactTable` and `get*RowModel` are v8; v9 uses `useTable` with `tableFeatures(...)`.
- v9 surface: `create*RowModel`, `sortFns`/`filterFns`, `FlexRender`/`flexRender`, `createTableHook`, `tableOptions`, `stockFeatures`, `metaHelper`, and `Subscribe`/selectors.
- Register only the features used; `stockFeatures` is convenient but larger.
- Follow the existing table architecture.
- Respect server-side operations when endpoints are paginated.
- Use typed columns and stable row identity (`getRowId`).
- Prefer controlled state/atoms and selector subscriptions only when URL, server, persistence or external UI genuinely own the state.
- Reuse existing table components, features and patterns.
- Treat worker row models and devtools as opt-in; devtools must not ship in the production bundle.

---

## 10. Forms & Validation

- Reuse the existing form architecture.
- Use backend validation contracts where appropriate.
- Keep form state and validation predictable.
- Avoid duplicate validation logic.
- Display field-level and global errors correctly.
- Handle pending, success and failure states.
- Prevent accidental duplicate submissions.
- Preserve data when appropriate.
- Ensure accessibility.
- Validate untrusted data at appropriate boundaries.

Do not introduce a new form library unless justified.

---

## 11. Security

Follow applicable OWASP and project security rules.

- Never expose secrets, credentials or sensitive server data.
- Avoid unsafe HTML rendering.
- Prevent XSS.
- Use appropriate CSRF protections.
- Never rely on client-side authorization.
- Avoid insecure storage of sensitive data.
- Validate external input.
- Do not expose raw server exceptions.
- Inspect security-sensitive backend behavior when necessary.
- Use safe URL, file and rendering practices.

Frontend security must not replace backend authorization or validation.

---

## 12. Senior React Engineering — Rendering, Memory & Runtime

Implement as a senior/staff-level React engineer. Investigate execution flows, component dependencies, state transitions and runtime behavior. Do not rely exclusively on suspicious-pattern detection.

### 12.1. Rendering & Reactivity

Analyze:

- Component render frequency and unnecessary re-renders.
- Render cascades across component trees.
- State placement and state ownership.
- Context providers causing excessive updates.
- Prop instability and referential identity.
- Derived state duplicated across components.
- Components subscribed to more state than necessary.
- Expensive render paths and computational work.
- Parent-child update propagation.
- React Compiler effectiveness and limitations.

Prefer granular state, localized subscriptions and appropriately isolated components.

Avoid lifting state unnecessarily.

Avoid broad Context providers for frequently changing state when a more granular solution is justified.

Do not apply memoization indiscriminately.

Use `memo`, `useMemo` and `useCallback` only when justified by actual behavior, profiling, compiler limitations or architectural requirements.

Do not refactor components solely to reduce line count or create artificial component boundaries.

### 12.2. React Hooks & Effects

Investigate:

- Hook rules and correctness.
- Effect dependencies.
- Stale closures.
- Derived state unnecessarily synchronized through effects.
- Effects triggering cascading renders.
- Effects used for logic that belongs in event handlers, render logic or another abstraction.
- Repeated initialization.
- Cleanup correctness.
- Strict Mode compatibility.
- React Compiler compatibility.

Prefer declarative data flows and event-driven logic over unnecessary effects.

Do not suppress dependency warnings without a justified and verified reason.

### 12.3. Memory Leaks & Resource Management

Investigate potential memory and resource leaks involving:

- Event listeners.
- Timers, intervals and scheduled callbacks.
- Observers.
- WebSockets and SSE.
- Subscriptions.
- Pending requests.
- Retained closures.
- Large objects retained in state or refs.
- Blob URLs.
- DOM references.
- External library instances.
- Detached DOM nodes.
- Unbounded caches.
- Repeated registrations during component lifecycle.

Verify appropriate cleanup and resource lifecycle management.

Ensure asynchronous operations do not unnecessarily retain resources or obsolete component state.

Do not claim a memory leak exists without evidence of an actual retention or lifecycle problem.

### 12.4. Async, Race Conditions & Concurrency

Investigate:

- Requests racing against newer requests.
- Stale data replacing newer data.
- Duplicate requests.
- Concurrent mutations.
- Duplicate form submissions.
- Out-of-order responses.
- Cancellation and AbortController.
- Debouncing and throttling where justified.
- Optimistic updates and rollback.
- Cache synchronization.
- Navigation during pending operations.
- Async operations continuing after they become irrelevant.
- Loading, error and cancellation state consistency.

Implement the smallest appropriate solution for the actual concurrency requirements.

### 12.5. State Architecture & Data Flow

Evaluate the relationship between:

- Local component state.
- Shared state.
- URL state.
- Inertia props.
- Server state.
- Form state.
- Derived state.
- Cached data.

Investigate:

- Multiple sources of truth.
- State duplication.
- Unnecessary synchronization.
- Excessive global state.
- Overly broad subscriptions.
- Incorrect cache invalidation.
- Inconsistent state after mutations.
- State ownership and lifecycle.

Prefer a single authoritative source for each piece of state whenever practical.

Do not introduce a global store without a demonstrated requirement.

### 12.6. Runtime Performance & Production Reliability

Investigate actual or likely bottlenecks involving:

- Large lists and appropriate virtualization.
- Heavy computations.
- Bundle size.
- Dynamic imports and code splitting.
- Duplicate dependencies.
- Expensive third-party components.
- Network waterfalls.
- Excessive requests.
- Layout shifts.
- SSR and hydration.
- Error boundaries.
- Unhandled promise rejections.
- Production-only failure scenarios.

Use profiling, measurement or reproducible evidence when available.

When measurement is unavailable, clearly distinguish an architectural risk from a confirmed performance problem.

### 12.7. Engineering Validation

For relevant findings:

- Trace the complete execution path.
- Identify the source of the behavior.
- Validate dependencies and state transitions.
- Determine whether the problem is reproducible.
- Evaluate the real user impact.
- Implement the smallest effective correction.
- Test the behavior and regression scenarios.
- Verify that the fix does not introduce new lifecycle, state or concurrency problems.

Never apply optimization techniques mechanically.

Do not introduce memoization, debouncing, throttling, virtualization, cancellation, global state, additional abstractions or concurrency controls without a clear justification.

---

## 13. Performance & Reliability

Optimize based on actual requirements and evidence.

Evaluate:

- Bundle size and dependency weight.
- Unnecessary rendering.
- Expensive computations.
- Network requests.
- Code splitting.
- Dynamic imports.
- Component boundaries.
- React Compiler configuration.
- Memoization.
- SSR and hydration.
- Resource cleanup.
- Large lists.
- Export operations.
- Loading states and layout stability.

Do not apply `memo`, `useMemo` or `useCallback` indiscriminately.

Do not claim performance improvements without evidence or a clear measurement method.

Prefer correctness and maintainability over speculative optimization.

---

## 14. Implementation Workflow

When implementation is explicitly requested:

1. Understand the requirements.
2. Initialize and verify codebase memory.
3. Read project instructions and relevant skills.
4. Detect the actual stack and versions.
5. Research version-sensitive requirements.
6. Discover the closest existing module.
7. Trace dependencies and execution paths.
8. Define the minimal architecture and contracts.
9. Identify affected files and potential regressions.
10. Implement the smallest complete solution.
11. Reuse shared components and conventions.
12. Apply the Senior React Engineering checks: rendering, hooks, memory, async, state and runtime.
13. Add or update tests.
14. Run targeted tests and relevant quality checks.
15. Review the final diff.
16. Re-index affected files when necessary.
17. Validate graph coverage and changed-file relationships.

Do not implement speculative features.

Do not make unrelated changes.

Do not leave incomplete functionality, placeholder implementations or unnecessary abstractions.

---

## 15. Testing & Quality Gates

Detect and use the project's actual quality tools.

Run relevant checks, such as:

- TypeScript type checking.
- Linting.
- Formatting.
- Unit tests.
- Component tests.
- Integration tests.
- E2E tests when applicable.
- Production build.
- Relevant Laravel tests when backend integration is affected.

Test:

- Main user flows.
- Validation and error states.
- Empty and loading states.
- Edge cases.
- Async behavior.
- Regression scenarios.
- Accessibility-critical behavior.

Do not claim a check passed if it was not executed.

Do not hide failures or weaken quality gates to make implementation pass.

If a check cannot be executed, report the reason.

---

## 16. Final Diff Review

Before finishing:

- Inspect every modified file.
- Review the diff for unrelated changes.
- Check for duplicated logic.
- Check for unnecessary abstractions.
- Check the change against §19: smallest complete solution, no speculative abstraction, explicit state ownership, errors fail loudly, dead code removed.
- Check for unsafe types.
- Check for accessibility problems.
- Check for security issues.
- Check for missing tests.
- Check for broken contracts.
- Check for incomplete implementation.
- Verify the module is consistent with existing conventions.

Correct any issues found.

---

## 17. Codebase Memory Re-indexing

After implementation:

1. Detect changed files and uncommitted changes.
2. Re-index affected files when supported and necessary.
3. Validate relevant relationships and graph coverage.
4. Confirm the graph reflects the implementation.
5. Report indexing limitations.

Do not assume Git-based change detection includes uncommitted changes.

Never claim indexing or graph validation occurred without actually performing it.

---

## 18. Final Report

Report:

- Module implemented.
- Files created and modified.
- Architecture and responsibilities.
- Important implementation decisions.
- Dependencies introduced, if any.
- Tests and quality checks executed.
- Results of each executed check.
- Documentation sources and MCPs actually used.
- Codebase-memory status and indexing.
- Remaining limitations or follow-up work.

Keep the report concise but technically complete.

---

## 19. Software Engineering Principles & Clean Code

These principles govern every implementation and review in this command. Apply them pragmatically: they are decision tools, not reasons to add ceremony or abstractions.

### 19.1. Core Principles

- **SOLID:** apply each principle only where it improves maintainability, testability or extensibility. Avoid unnecessary interfaces, factories and abstractions.
- **DRY (Don't Repeat Yourself):** establish a single source of truth for genuinely shared logic. Do not force unrelated behavior into a common abstraction merely because the code looks similar.
- **KISS (Keep It Simple):** prefer the simplest solution that correctly satisfies the requirements.
- **YAGNI (You Aren't Gonna Need It):** do not implement speculative features, configuration options, extension points or infrastructure.
- **Clean Code:** prioritize readability, explicit intent, predictable behavior and maintainability.
- **Separation of Concerns:** keep presentation, domain rules, data access and state management appropriately separated.
- **High Cohesion / Low Coupling:** modules should have focused responsibilities and minimal unnecessary dependencies.
- **Composition over Inheritance:** favor composable components, `children`, render props and focused custom hooks over class hierarchies or rigid base components.
- **Fail Fast:** detect invalid states and contract violations as early as possible.
- **Least Astonishment:** behavior should be predictable and consistent with project conventions.
- **Boy Scout Rule:** improve nearby code when doing so is safe and within scope.

### 19.2. SOLID in React and TypeScript

- **Single Responsibility Principle (SRP):** components should have one coherent reason to change. Separate complex business logic from presentation when justified.
- **Open/Closed Principle (OCP):** extend behavior through composition, `children`, render props, typed variants and well-defined extension points, without building speculative plugin systems.
- **Liskov Substitution Principle (LSP):** implementations must respect the contracts and behavioral expectations of their types, not merely satisfy their shape.
- **Interface Segregation Principle (ISP):** prefer small, focused interfaces, component props and hook return values over broad contracts.
- **Dependency Inversion Principle (DIP):** high-level business rules should not depend unnecessarily on concrete infrastructure implementations. Introduce a boundary when it improves testing, isolation or replaceability—not for every function or API call.

### 19.3. Clean Code Rules

- Use descriptive names for components, hooks, functions, variables and types.
- Keep functions focused and avoid excessive parameters.
- Reduce deeply nested conditionals through clear guard clauses where appropriate.
- Avoid boolean flags that create multiple unrelated behaviors in one function or component.
- Avoid magic numbers and unexplained strings.
- Avoid hidden side effects and unexpected mutation.
- Handle errors explicitly; never silently swallow failures.
- Remove dead code, unused imports, obsolete comments and unreachable branches.
- Comments should explain intent, constraints or non-obvious decisions, not repeat the code.
- Prefer explicit and readable code over clever or excessively compact implementations.
- Keep types aligned with runtime behavior; do not use assertions to silence uncertainty.

### 19.4. React-Specific Application

- Keep components focused; extract custom hooks only when they provide meaningful reuse, isolation or testability.
- Do not create a hook for every piece of component logic.
- Choose `useState`, `useReducer`, `useRef`, `useMemo` and `useSyncExternalStore` according to actual requirements.
- Avoid duplicated state and unnecessary synchronization.
- Keep derived values derived; do not store values that can be computed reliably during render.
- Avoid effects when render logic, event handlers or computed values are sufficient. Use `useEffectEvent` for non-reactive effect logic where supported.
- Clean up subscriptions, event listeners, timers, observers and external resources in effect cleanup.
- Avoid global state unless multiple independent consumers genuinely require it.
- Do not introduce service, repository or factory layers without a concrete reason.
- React Compiler: do not add manual memoization pre-emptively. Verify compiler coverage, keep components pure and follow the Rules of React.
- Prefer composition over configuration-flag-driven components and inheritance.

### 19.5. Architecture Decision Rule

Before adding an abstraction, ask:

1. Does it solve an actual problem?
2. Does it reduce complexity rather than move it elsewhere?
3. Is there real reuse or a meaningful responsibility boundary?
4. Does it improve testing or isolate a dependency?
5. Would a simpler implementation be easier to understand and maintain?

If the answer does not justify the abstraction, do not introduce it. The desired result is simple, explicit, cohesive, testable and maintainable code—not maximal abstraction.

---

## 20. Engineering Principles

- Correctness over speed.
- Evidence over assumptions.
- Reuse over duplication.
- Flat architecture by default.
- Progressive complexity.
- Strict TypeScript.
- Security by design.
- Accessibility by design.
- Tests for meaningful behavior.
- Documentation research proportional to the task.
- No speculative abstractions.
- No unnecessary dependencies.
- No unrelated modifications.
- Never sacrifice correctness, security or testing for token savings.
