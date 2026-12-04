# ContactSupport — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One aggregate, a public intake and a staff inbox over the `contact_supports`
table created by this module's migration. The only rules are transport
validation, consent evidence, a per-IP throttle, the honeypot and soft
delete/restore; there is no state machine, second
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
- `Http/Requests/StoreContactSupportRequest.php` owns transport validation,
  normalisation (lowercase email; US E.164 phone through
  `Shared\Domain\Services\UsPhoneNormalizer`) and the honeypot checks. The
  controller performs one write and maps the receipt.
- `Http/Middleware/EnsureContactSupportEnabled.php` is the kill switch. It runs
  before validation on both routes.
- `Routes/api.php` registers the public `POST /api/contact-supports` endpoint
  and `GET /api/contact-supports/honeypot`;
  `Providers/ContactSupportServiceProvider.php` registers the route file and the
  `contact-supports` / `contact-supports-honeypot` per-IP limiters defined in
  `config/contact-support.php`.
- The public routes stay off by default: `enabled` is `false` and only
  `.env.example` (local development) turns it on, so an unconfigured deployment
  returns `404` instead of collecting messages nobody expects.

## Staff inbox

- `Routes/web.php` registers `/contact-supports` (list, detail, unread feed,
  mark read/unread, delete, restore, bulk delete, bulk restore) behind
  `auth`, `verified` and one `*_CONTACT_SUPPORT` permission per verb.
  SUPER_ADMIN and ADMIN receive all seven. The inbox ignores the intake kill
  switch: messages already received still have to be read.
- There is no create or edit: the visitor's words and consent evidence stay as
  submitted. Opening a message does not mark it read, because a GET must not
  change state.
- Messages are global to the staff who hold the permission; there is no row
  owner to check.
- `Queries/ContactSupportQuery.php` is the read contract. The list loads neither
  the body, the phone nor the consent evidence; the detail never exposes the
  consent IP or user agent.
- Delete and restore run in a transaction, one model at a time, so each row
  leaves its own audit entry with the actor.
- `GET /contact-supports/unread` feeds the navigation badge and the header menu
  (count plus the five newest: name and subject, no contact details). It has its
  own rate limit and is excluded from `EnforceIdleSession`'s activity clock, so
  an unattended tab cannot keep a session alive.
- Read state is one flag per message, shared by everyone: one person reading it
  clears it for the whole team.

## Office notification

A stored message dispatches `Jobs/NotifyOfficeOfContactMessageJob` on the
`emails` queue (`worker-emails`). It mails the Company Data e-mail, or
`MAIL_FROM_ADDRESS` while that is empty. Neither the job payload nor the mail
carries visitor data: only the uuid and a link into the inbox. A dropped spam
submission sends nothing. There is one mail per stored message, so volume is
bounded only by the intake throttle.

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
  message. A filled, early, tampered or unreadable trap returns the same `201`
  receipt as success and writes nothing, so a bot cannot distinguish a drop from
  acceptance.
- **The form fetches the challenge when it loads, not when it is submitted.** A
  post within `honeypot.amount_of_seconds` (1) of issuing it is dropped. Every
  drop logs `contact_support.submission_dropped` with no request data; a rise in
  that count can mean real messages are being lost.
- Validation mirrors the database columns (`subject` 150, `phone` 20,
  `message` 5000), and `phone` needs at least seven digits. The configured
  consent version must fit its 64-character column. `uuid`, `readed`, `is_spam`,
  `spam_score` and `spam_reasons` are never accepted from the client. `message`
  is stored as text and shown only as escaped text. Unknown fields are ignored,
  not rejected.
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
  written to `activity_log` (tested).
- Browser origins are limited by `config/cors.php`. A form hosted elsewhere needs
  its origin in `CORS_ALLOWED_ORIGINS`.
- **Documented deviation (2026-12-03, review 2027-05-19):** name, email, phone,
  message, consent IP and user agent are stored in plaintext, the same decision
  as leads. There is no retention period or deletion path yet.

## Tests (invariant 15)

The public intake has no actor, so `PublicContactSupportApiTest` proves the 422
contract, the 429 throttle, the route shape and the silent drop.
`ContactSupportInboxTest` proves 401, 403 and 422 for the inbox, plus the audit
trail, the idle-clock exclusion and the role grants.

## Accepted debt

- Content spam scoring and spam triage are out of scope. The `is_spam` /
  `spam_score` / `spam_reasons` columns stay at their defaults until they are
  asked for; scoring should then reuse
  `LeadAppointment\Domain\Services\SpamGuard` through a shared seam rather than
  copying the scoring rule.
- A honeypot is a trap, not proof of humanity: a bot that fetches the challenge
  and submits empty hidden fields still passes. No CAPTCHA is installed;
  per-IP throttling does not stop a distributed botnet. Revisit if abuse volume
  warrants it.
- No digest or per-day cap on the office mail. Add one if spam that passes the
  honeypot floods the mailbox.
- The honeypot timestamp is replayable: `spatie/laravel-honeypot` only rejects
  future timestamps, so a challenge fetched once can be reused. The trap field
  remains the real signal; revisit if abuse volume warrants a signed,
  short-lived challenge.
- No idempotency key: a double submit creates two rows. Accepted for a contact
  form; add a short dedupe window if duplicates become operator noise.
