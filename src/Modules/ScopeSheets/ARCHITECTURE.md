# ScopeSheets — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate: the scope sheet of a claim, with its photos, affected areas and PDF. Its rules (caps,
positions, one sheet per claim) are the root's, held under the root's row lock. No state machine, no
replaceable persistence and no extraction plan.

## Triggers evaluated (1 of 4; FLAT needs fewer than 2)

- [ ] ≥3 models with business rules: five models, but only the aggregate has rules; the photo and area
      models have none of their own
- [x] Invariants: see the table below
- [ ] Tests that need to swap out persistence or an external service: `Storage::fake` is enough
- [ ] Roadmap: extraction to a microservice

## Boundaries

| Port (`Shared\Domain\Ports`) | Direction                                            | Adapter                                           |
| ---------------------------- | ---------------------------------------------------- | ------------------------------------------------- |
| `ClaimDirectory`             | this module reads claims: who reaches one, its facts | `Claims\Adapters\ClaimDirectoryAdapter`           |
| `ScopeSheetDirectory`        | the claim screen reads the sheet's photos            | `ScopeSheets\Adapters\ScopeSheetDirectoryAdapter` |

- Which claim a person reaches is defined once, in the claims module. A permission here says what
  they may do with a sheet; `ClaimDirectory::reach` says on which claim.
- **Cross-module dependency, accepted:** `Models/ScopeSheetZone` and the screen's controller read
  `Modules\Zones\Models\Zone` (the relation and the catalogue list). Only the model is shared. Declared in
  `backend-php/SKILL-ARCHITECTURE.md` §3.
- The screens live in the claims frontend module (`resources/js/Modules/Claims`,
  `Pages/Claims/ScopeSheet.tsx`): to the person using them they are part of the claim.

## Rules and where they hold

| Rule                                                           | Enforced in                                | Tested in        |
| -------------------------------------------------------------- | ------------------------------------------ | ---------------- |
| A claim has at most one scope sheet                            | unique index, `StartScopeSheetAction`      | `ScopeSheetTest` |
| A sheet is reached only through a live claim the actor reaches | `ScopeSheetWorkspace`, `ClaimDirectory`    | `ScopeSheetTest` |
| Front of the house ≤ 3 photos, house number ≤ 1                | `PhotoAlbum::assertRoomFor` under the lock | `ScopeSheetTest` |
| ≤ 20 areas, ≤ 12 photos an area, ≤ 120 area photos             | `AddScopeSheetZoneAction`, `PhotoAlbum`    | `ScopeSheetTest` |
| Photo and area positions are gapless `1..n`                    | `Ordering`                                 | `ScopeSheetTest` |
| Registering needs at least one affected area                   | `RequestScopeSheetPdfAction`               | `ScopeSheetTest` |
| Every change raises `revision`, so an older PDF shows as such  | `ScopeSheetWorkspace::change`              | `ScopeSheetTest` |
| The newest print wins                                          | `GenerateScopeSheetPdfJob` under the lock  | `ScopeSheetTest` |
| A failed write leaves no object behind                         | `ScopeSheetPhotoStorage::forget`           | `ScopeSheetTest` |
| No free text in the audit log                                  | `ScopeSheet::getActivitylogOptions`        | `ScopeSheetTest` |

## Photos and the PDF

- Photos show a client's home: private store only, re-encoded to WebP with metadata (GPS) stripped,
  served by 15-minute signed links, each reused for up
  to 10 minutes so a save or a poll does not download the photos again. The PDF link lasts 5 minutes and saves as an attachment.
- A request is capped at 48 MB (`docker/php.ini`), so an API client sending full-size photos must send
  fewer than the batch of 10, or it gets a 413.
- The browser shrinks a photo to 2048 px before upload; the server still limits type, size (10 MB)
  and dimensions (4096 px).
- Registering queues `GenerateScopeSheetPdfJob` on `heavy` (unique until it starts). A worker must be
  running for that queue, and `R2_PRIVATE_BUCKET` must be set.
- The PDF embeds each photo as a 900 px JPEG. Measured on 2026-12-18: 123 photos, 16 s, 164 MB peak,
  4.8 MB file. Raising the caps means measuring again against the worker's `memory_limit`.
- Order printed: claim facts and front photo, property photos, each area with its notes, signatures.

## Decisions against the 2024 schema

- One sheet per claim and one PDF per sheet are unique indexes.
- `generated_by` restricts instead of cascading: deleting a user must not erase inspections.
- `revision` is new, on the sheet and on the export.
- "Required services" is not printed: service requests do not exist yet.

## Accepted debt

- The inspector's signature line prints blank: nothing stores staff signatures yet.
- No list, search or spreadsheet export of scope sheets: a sheet is opened from its claim.
- Delete is permanent, with its photos and PDF.
- A delete that fails at the object store leaves an orphan object, never a dangling row.
- The caps across all areas and the concurrent-write rules are not proven on SQLite.
