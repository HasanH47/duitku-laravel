# Changelog

## 3.1.0 — 2026-12-28

Opt-in HMAC-SHA256 Formula V2 signatures, Direct Credit Card API support, minimal Laravel checkout example, versioned docs, and upstream monitoring. Fully backwards-compatible with `v3.0.0`.

### Added

- Opt-in HMAC-SHA256 Signature Formula V2 support (`duitku.signature_version` / `DUITKU_SIGNATURE_VERSION`, defaulting to `'1'`) for Payment API V2 `checkout()`, POP `createTransaction()`, callback validation, `duitku:doctor`, and `Duitku::fake()`.
- Direct Credit Card API module (`Duitku::creditCard()`) supporting `createTransaction()`, `chargeToken()`, `void()`, `refund()` (full and partial), `capture()`, `getToken()`, `updateToken()`, and `deleteToken()`, along with `CreditCardActionResponse` and `CardTokenDetail` DTOs and documentation.
- Minimal Laravel checkout and verified callback reference example under `usage-examples/laravel-checkout/` with an end-to-end Pest feature test.
- Weekly monitoring for seven official Duitku documentation/SDK sources, with a reviewed baseline, comparison artifacts, and one reusable GitHub tracking issue.
- Versioned documentation navigation with the v2.0.0 documentation preserved as an archive, its install command pinned to v2, and v3.x marked as current.
- CODEOWNERS, contribution/security/support/release policies, a Code of Conduct, and GitHub issue/PR templates.

### Changed

- Clarify the unofficial community status in the README, docs, and Packagist metadata; expand the compatibility matrix with explicit sandbox verification records ([2026-10-22](docs/reviews/2026-10-22-sandbox.md), [2026-12-28](docs/reviews/2026-12-28-sandbox.md)).
- Allow `guzzlehttp/guzzle` `^7.8 || ^8.0`.

### Validation

199 PHP tests with 600 assertions, 3 JavaScript tests, PHPStan (54 files), Pint, and VitePress documentation build pass. Sandbox verification on 28 December 2026 confirmed Formula V2 invoice creation and status lookup for BCA VA (`BC`), ShopeePay QRIS (`SP`), and DANA (`DA`), plus POP Formula V2 invoice creation. Formula V2 paid callbacks, full Direct Credit Card lifecycle, and Disbursement remain unverified live on provider.

## 3.0.0 — 2026-10-22

Laravel 12–13 support, payment verification hardening, and Laravel testing tools. This is a breaking upgrade from v2; follow the [migration guide](docs/guide/upgrading.md).

### Breaking changes

- Support Laravel 12 on PHP 8.2–8.5 and Laravel 13 on PHP 8.3–8.5. Drop Laravel 10–11 support.
- Use HMAC-SHA256 by default for payment API and POP signatures. Legacy signing requires explicit configuration; disbursement retains its separate SHA256 protocol.
- Verify callback merchant identity, signed amount, required fields, and provider transaction status before dispatching payment events. Pending transactions only dispatch the general callback event.
- Return ordered `BatchResult` objects from status batches and bulk bank inquiries, retaining each item's value or error.
- Validate payment requests and provider success responses. Apply configured expiry without mutating request DTOs; use integer token modes and nested customer IDs.
- Stop retrying invoice and payout execution requests automatically. Read operations only retry configured transient errors.
- Load the POP browser adapter from a published external asset. Publish `duitku-assets` when upgrading.

### Added

- `duitku:doctor` for offline configuration checks, with POP asset, disbursement, and strict modes.
- `Duitku::fake()` for synthetic payment API/POP responses, signed callback fixtures, and request assertions while retaining SDK validation and events.
- Callback metadata, `verifiedStatus`, and `verifyCallback()` for verification without event dispatch.
- Configurable batch concurrency, partial failure handling, and consistent HTTP settings across batch items.
- POP custom browser events and a tested example application listener with idempotent order updates.
- Weekly Dependabot updates for Composer, documentation dependencies, and GitHub Actions.

### Fixed

- Dependency resolution and CI across supported Laravel/PHP combinations without removing Larastan.
- Logging of request bodies, headers, and query strings containing customer data or signatures.
- POP reference encoding and repeated script loading; register Blade integration during provider boot.
- Malformed response handling, discontinued payment method selection, mixed item DTO serialization, and payment token field types.
- Documentation tooling vulnerabilities and Pages workflows; pin Actions to official commit SHAs.

### Validation

152 PHP tests with 409 assertions, three JavaScript tests, PHPStan, Pint, and documentation build checks pass. Seven PHP/Laravel combinations pass CI. A clean Laravel 13 consumer application verifies installation, auto-discovery, doctor, asset publishing, Blade, and the payment fake.

See the [sandbox verification record](docs/reviews/2026-10-22-sandbox.md) for provider observations and limits. Card lifecycle and SNAP modules remain outside this release.
