# Blog — ARCHITECTURE.md

mode: FLAT

## Why FLAT

Blog categories are one global CRUD aggregate with validation, soft deletion, image handling and a cached public read model. There is no tenancy rule, state machine or second persistence implementation that would justify domain/application/infrastructure layers.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/BlogCategory.php` is the canonical Eloquent model. It owns the `users` relation, UUIDv7 identifiers, status constants and activity-log allowlist.
- `Data/` contains the only HTTP response shapes and the validated list-filter contracts. Output is snake_case and never includes the numeric primary key or `user_id`.
- `Http/Controllers/` validates transport input, invokes one query/action and maps the result to Spatie Data. The web controller serves the Inertia CRUD screens; `Http/Controllers/Api/` preserves the Sanctum JSON surface.
- `Queries/` owns the shared admin/export filter query and the active-only public query.
- `Actions/` exists for upload + persistence + cache work and for delete/restore operations that must invalidate the public cache after a committed write.
- `Support/BlogCategoryPermissions.php` provides readable aliases backed by the single string source in `Shared\Domain\Enums\Permission`.
- `Support/BlogCategoryCache.php` is the small native-cache boundary: five-minute entries keyed by a flushed version. Its static `flush()` is the public invalidation API for cross-module consumers.
- `Exports/` maps the same filtered query as the admin list to CSV/XLSX rows. PDF is deliberately not supported.

## Cross-module persistence exception

`BlogCategory::posts()` imports the Post Eloquent model solely to declare the reverse side of `posts.category_id`. No Blog Application/Domain/Http code imports Post internals. Review due **2027-05-28** with the Post module's matching exception.

## Security and consistency

- Management is permission-based. On a fresh install the permission matrix grants these capabilities to `SUPER_ADMIN` only; the category author is audit metadata, not a row-ownership/tenancy boundary.
- `status` is only `active` or `suspended` and is independent of `deleted_at`. Public reads require both an active status and a non-deleted row. Admin `trashed=1` is the explicit soft-deleted filter used for restoration.
- Uploads accept bounded JPEG/PNG/WebP rasters only and are decoded and re-encoded to WebP through `StoragePort`. Category covers are public marketing imagery: they use public visibility and permanent URLs. Update deletes only the previous object key read from the database; request payloads cannot choose an object key to delete.
- Slug and name uniqueness are database-enforced and mapped to 422 validation errors. The name-unique migration refuses to run until existing duplicates are resolved.
- List and export share `BlogCategoryQuery`; public pagination defaults to 15 and is capped at 100.

## Accepted debt

None. Re-evaluate FLAT when a second aggregate, lifecycle invariant or replaceable persistence implementation appears.
