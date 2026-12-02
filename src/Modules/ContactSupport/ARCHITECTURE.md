# ContactSupport — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One public-intake aggregate backed by the `contact_supports` table created by
this module's migration. The only rules are transport validation, consent
evidence, a per-IP throttle and the honeypot; there is no lifecycle, second
aggregate or replaceable persistence implementation that would make a
Domain/Application/Infrastructure split pay for itself.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- `Models/ContactSupport.php` is the canonical Eloquent model for
  `contact_supports`: UUIDv7 public id, soft deletes and an explicit fillable
  allowlist that excludes every triage/audit column. The consent evidence
  columns (`sms_consent_at`, `sms_consent_ip`, `sms_consent_user_agent`,
  `sms_consent_source`, `consent_text_version`) are written by the controller,
  never by the client.
- `Data/ContactSupportReceiptData.php` is the only receipt shape. It exposes a
  reference and a status, never the submitted PII.
- `Data/HoneypotData.php` documents the challenge a form must fetch before
  posting: the randomized trap field name and the encrypted timestamp.
- `Http/Requests/StoreContactSupportRequest.php` owns transport validation and
  normalisation (lowercase email, US E.164 phone). The controller performs one
  write and maps the receipt.
- `Routes/api.php` registers the public `POST /api/contact-supports` endpoint
  and `GET /api/contact-supports/honeypot`;
  `Providers/ContactSupportServiceProvider.php` registers the route file and the
  `contact-supports` / `contact-supports-honeypot` per-IP limiters defined in
  `config/contact-support.php`.
- There is no admin/inbox surface yet; the model keeps `readed`, `is_spam`,
  `spam_score` and `spam_reasons` for the operator inbox that will consume them.
  Until that consumer exists, both routes must stay off: `enabled` defaults to
  `false` and only `.env.example` (local development) turns it on, so an
  unconfigured deployment returns `404` instead of collecting messages nobody
  reads.

## Security and consistency

- The endpoint is public by design: there is no actor to authorise and no row
  ownership. Abuse is bounded by 5 requests/minute and 100/day per IP on POST,
  30/minute on the challenge, and `spatie/laravel-honeypot`.
- Those limits are keyed on `$request->ip()`, so they are only as strong as the
  proxy trust list: production must set `TRUSTED_PROXIES` to the platform edge
  CIDRs, and the application refuses to boot with `*` when `APP_ENV` is
  production.
- The honeypot is mandatory: a form fetches `GET /api/contact-supports/honeypot`
  and echoes the randomized trap field (empty) plus the encrypted timestamp.
  Missing fields return `422` so a legitimate integrator cannot silently lose a
  message. A filled or tampered trap returns the same `201` receipt as success
  and writes nothing, so a bot cannot distinguish a drop from acceptance.
- Validation mirrors the database columns (`subject` 150, `phone` 20,
  `message` 5000); `uuid`, `readed`, `is_spam`, `spam_score` and `spam_reasons`
  are never accepted from the client. `message` is stored as text and is never
  rendered by this module. Unknown fields are ignored, not rejected.
- A non-scalar value under a honeypot key is a `422`: the package would
  otherwise read a file or array as a filled trap and silently drop the
  message.
- Consent is evidence, not a boolean: when `sms_consent` is true the controller
  writes `sms_consent_at`, `sms_consent_ip`, `sms_consent_user_agent` (500
  max), `sms_consent_source = website` and the server-side
  `consent_text_version` from `config/contact-support.php`. A client-supplied
  version is ignored.
- The response is a Spatie Data allowlist (`reference`, `status`); the model is
  never serialised. The challenge exposes only the hidden field names and an
  encrypted timestamp, never the app key.
- The activity-log allowlist contains only triage flags, so guest PII is never
  written to `activity_log`.

## Invariant 15 — public intake

`SKILL-ARCHITECTURE.md` invariant 15 asks every module for 401/403/422 tests.
This module is a `publicIntake`: there is no actor and no owner, so 401 and 403
are not applicable. The Feature suite proves the 422 contract, the 429 throttle,
the public route shape and the silent drop instead.

## Accepted debt

- Content spam scoring and the admin inbox are out of scope. The `is_spam` /
  `spam_score` / `spam_reasons` columns stay at their defaults until that
  surface exists; when it is added, it should reuse
  `LeadAppointment\Domain\Services\SpamGuard` through a shared seam rather than
  copying the scoring rule.
- A honeypot is a trap, not proof of humanity: a bot that fetches the challenge
  and submits empty hidden fields still passes. No CAPTCHA is installed;
  per-IP throttling does not stop a distributed botnet. Revisit if abuse volume
  warrants it.
- No notification is sent on submission. Add a queued listener when operations
  asks for inbox alerting, not before; until then, run with
  `CONTACT_SUPPORT_ENABLED=false`.
- The honeypot timestamp is replayable: `spatie/laravel-honeypot` only rejects
  future timestamps, so a challenge fetched once can be reused. The trap field
  remains the real signal; revisit if abuse volume warrants a signed,
  short-lived challenge.
- No idempotency key: a double submit creates two rows. Accepted for a contact
  form; add a short dedupe window if duplicates become operator noise.
