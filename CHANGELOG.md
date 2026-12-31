# Changelog

All notable changes to this project are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

**Pre-1.0, breaking changes land in MINOR releases.** The version number is not
promising otherwise until 1.0.

## [Unreleased]

## [0.3.1] - 2026-12-30

### Security

- Uploaded workbooks are read only as contents through both workbook entrypoints.
  Upgrade, and pass the uploaded file's bytes rather than a pathname. Apps already
  passing contents need no code change; unreadable inputs keep the existing
  `workbook_unreadable` validation error and field.

### Changed

- Tests: the fancy-conformance pin moved from 0.71.0 to 0.72.0 (dev-only). No runtime change; nothing to do.
- Tests: the fancy-conformance pin moved from 0.70.0 to 0.71.0 (dev-only). No runtime change; nothing to do.
- Tests: the fancy-conformance pin moved from 0.65.0 to 0.70.0 (dev-only). No runtime change; nothing to do.

## [0.3.0] - 2026-12-24

### Added

- `limits.bodyTooLargeMessage`: your own words for the guard's 413
  `body_too_large` answer, in place of the generated sentence. Set it in
  `limits`, a profile, a `routes` entry or `->guard([...])`, like every other
  limit. **Absent by default, so nothing changes unless you set it.**
  - It is a fixed string, cleaned and cut at `maxMessageLength` like every other
    public message. Text that looks like a placeholder or like HTML is sent as
    written.
  - A value that is not a string, is not UTF-8 or is empty is refused at boot, or
    when the route declares it.
  - The status, the code and `limit` do not change, and no other refusal uses it.
- **A new envelope member, `customMessage: true`**, only on a 413 that carries
  your `bodyTooLargeMessage`. It tells a client to show `message` rather than
  rebuild the sentence from `limit`. **What to do before you set the message:**
  - update `@particle-academy/fancy-http-errors` to 0.3.0 in the browser, and this
    package on any Laravel app that reads the response through `fancyError()`. An
    older client keeps working and keeps showing the generated sentence;
  - if you validate responses with `envelope.schema.json`, take the new copy. The
    older schema refuses members it does not know.
- `$response->fancyError()` shows an upstream's custom message for
  `body_too_large`, as text, cut at its own `maxMessageLength`.

### Changed

- **Inline limits in the `routes` setting are now checked at boot**, as the docs
  already said. A bad value there used to fail on the first request to that
  route. If the app stops booting after this update, the error names the setting
  to correct.
- `resources/envelope.schema.json` is fancy-conformance 0.65.0's copy, which adds
  `customMessage`.
- Tests: conformance pin 0.65.0 (133 and 91 rows), a test app that sets its config
  before providers boot, and 18 more sabotage mutations (41 in all).
- **Docs:** the README and `AGENTS.md` say this package is on the Fancy MCP
  catalog server, which it is. Nothing to do.

## [0.2.0] - 2026-11-24

### Added

- `limits.maxMessageLength`, a setting for public error messages
  (CC-fancy-0063): how many code points of the app's own sentence a 4xx message,
  a validation item or a public 5xx keeps. Default 300, so **nothing changes
  unless you set it**. Set it in config, a profile or `->guard([...])` like every
  other limit; a value over 4,000 (`Settings::MESSAGE_LENGTH_BOUND`) is refused
  at boot. A published `config/fancy-http-guard.php` without the key keeps 300.
- A per-error override for one long refusal: `HttpError`'s new
  `maxMessageLength` argument (also on `HttpError::public(...)`) and a
  `ValidationFailed` item's `'maxMessageLength'`. It replaces the route's
  setting for that error or item alone, and counts as 4,000 above 4,000. A
  non-positive or non-integer value throws `InvalidArgumentException` where the
  error is created.
- `Renderer::render()` takes the route's length as a fourth argument (default
  300); `FancyHttpGuard::exceptions()` passes it for you.
- Tests: `tests/Feature/MessageLengthTest.php`, the shared rows' new `failed`
  kind and `input.limits` in `tests/Support/Rows.php`, and four sabotage
  mutations (23 in all).

### Changed

- Sanitising is unchanged at any length: control characters are still stripped,
  a message over its limit still truncates with an ellipsis, a crash is still
  the fixed 500 and a non-public 5xx still never shows its message.

- CI: re-pin org third-party allowlist to 2614224
- `resources/envelope.schema.json` is fancy-conformance 0.64.0's copy: `message`
  (top level and in `errors` items) may now be up to 4,000 characters, was 300.
  A validator using the old copy would refuse a long message this package can
  now send when an app raises `maxMessageLength`; a 300-character message still
  validates under both.
- Conformance fixtures 0.64.0: the pin moves to fancy-conformance 0.64.0 (was
  0.62.0), in the CI checkout ref and `PINNED_SUITE_VERSION`, for the shared
  message-length rows `http/request-guards` 0089 to 0098. The table now passes
  98 rows (was 88). Test-only.
- Conformance fixtures 0.62.0: the `http/request-guards` rows are now pinned at fancy-conformance 0.62.0 (was 0.48.0), in the CI checkout ref and `PINNED_SUITE_VERSION`; the sabotage sweep still catches 19 of 19. Test-only; no runtime change, nothing to do.

## [0.1.0] - 2026-11-18

First release (CC-fancy-0031).

### Added

- **`FancyHttpGuard::install()`** prepends the guard to the global middleware,
  so it runs before TrimStrings parses the body. The guard:
  - refuses a `Content-Length` over the route's cap without reading the body;
  - catches a missing or lying length with a bounded read;
  - in one scan of a JSON body, refuses nesting deeper than `maxDepth`, more
    than `maxListLength` members, and `NaN`/`Infinity`/overflowing numbers,
    naming the field.
- **Per-route limits** through `Route::...->guard('upload')` or inline limits,
  named profiles, or route names in config. Every limit is a setting; a bad one
  is refused at boot or at route declaration.
- **`FancyHttpGuard::exceptions()`** renders JSON errors as one envelope, with
  the request id in the body, in the `X-Request-Id` header on every response,
  and in `Context`.
  - A crash is a fixed 500 even with `APP_DEBUG` on.
  - A 5xx message is never shown unless it comes from `HttpError::public()`.
  - Framework-made messages, such as a ModelNotFoundException naming the model
    class, are hidden.
- **Inertia:** a guard 422 becomes a native ValidationException, so the form
  gets flat `props.errors`.
- **`FancyHttpGuard::readWorkbook()`**, paired with holy-sheet's reader limits.
  A refusal becomes a 413 `workbook_too_large`.
- **`Http::...->fancyError()` and `ErrorNormaliser`**, which turn any upstream
  error response into one sentence, reading at most 64 KiB.
- **Conformance:** passes all 88 rows of fancy-conformance
  `http/request-guards` and all 82 rows of `http/error-envelope` (0.48.0),
  through the real HTTP kernel.
- **A 19-mutation sabotage sweep** in CI.

### Changed

- **CI: the lab-certificate gate verifies against the lab's rotated key list.**
  The lab's first signing key is retired: certificates it already issued still
  verify, and nothing new it signs ever can. Consumers do nothing.

- **Docs:** `AGENTS.md` is now the guide to using this package (install, how to find it on the Fancy MCP catalog server once it is listed, API essentials, traps). The contributor notes it held moved to `CONTRIBUTING.md`, and `CLAUDE.md` is now a symlink to it. The README points to the MCP server and to `AGENTS.md`. No code changed; nothing to do.

### Dependencies

- **Runtime:** Laravel's own `illuminate/*` components only.
- **Test only:**
  - `laravel/framework`, the framework this package integrates with, under the
    standing carve-out;
  - `pestphp/pest`, under the standing Pest-for-PHP rule;
  - `particle-academy/holy-sheet`, which is first-party.

  No orchestra/testbench.
