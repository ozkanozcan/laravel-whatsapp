# Changelog

All notable changes to `laravel-whatsapp` will be documented in this file.

This project adheres to [Semantic Versioning](https://semver.org/) and
[Conventional Commits](https://www.conventionalcommits.org/).

---

## [1.3.0] - 2026-12-02

### Added
- Webhooks for the WhatsApp Cloud API. Everything is opt-in and additive; nothing changes unless you call `WhatsappWebhook::routes()`.
  - `WhatsappWebhook::routes($uri = 'whatsapp/webhook', $middleware = [])` registers the GET verification handshake and the POST notification endpoint. Routes are never registered automatically. The POST route skips the CSRF check.
  - GET handshake: `hub.mode=subscribe` and `hub.verify_token` (compared in constant time with `hash_equals`) answer `200` with `hub.challenge` as plain text; a wrong token answers `403`, a malformed request `400`.
  - `Http\Middleware\VerifyWhatsappSignature`: checks `X-Hub-Signature-256` (HMAC-SHA256 of the raw body with the app secret, `hash_equals`). Bad or missing signature `401`, body above `whatsapp.webhook.max_bytes` `413`.
  - POST answers `400` for a body that is not a JSON object and `200` otherwise, after dispatching `Events\WhatsappWebhookReceived`, `Events\WhatsappMessageReceived` (per inbound message) and `Events\WhatsappStatusUpdated` (per delivery update).
  - Typed, readonly notification objects in the `Webhook` namespace: `WebhookNotification`, `Entry`, `Change`, `Value`, `Metadata`, `Contact`, `Message` (text, image, document, audio, video, sticker, location, button, interactive `button_reply` / `list_reply`, reaction, context), `Status` (sent, delivered, read, failed with `conversation`, `pricing`, `errors`), `WebhookError`, plus the flattened `InboundMessage` and `StatusUpdate` from `WebhookNotification::messages()` and `statuses()`.
  - `Status::exception()` / `WebhookError::toException()` return a failed status as a `WhatsappApiException`, so the existing helpers (`isOutsideMessageWindow()`, ...) work on webhook errors.
  - `WhatsappWebhook::verifyChallenge()`, `verifySignature()`, `parse()` and `sign()` for custom controllers and tests; `Exceptions\WhatsappWebhookException` with `getReason()` and `getStatusCode()`.
  - Config keys `whatsapp.webhook.verify_token` (`WHATSAPP_VERIFY_TOKEN`), `whatsapp.webhook.app_secret` (`WHATSAPP_APP_SECRET`) and `whatsapp.webhook.max_bytes` (`WHATSAPP_WEBHOOK_MAX_BYTES`, default 4 MiB). An empty verify token or app secret refuses the request with `500`; the secrets are never logged.
- `WhatsappBot::markAsRead($messageId)` (also on the facade): marks an inbound message as read. A blank id throws `WhatsappChannelException`.
- `fixtures/webhooks/*.json`, notification bodies shared with the Rust crate `laravel-whatsapp`, and tests for the handshake, signatures, every message type, statuses, event dispatch and `markAsRead`.

### Changed
- `illuminate/contracts` and `illuminate/routing` are now listed in `require` (both are part of every Laravel installation).

---

## [1.2.2] - 2026-12-02

### Fixed
- `WhatsappChannel` treats a blank recipient (empty or whitespace only) from the message, the notifiable route or `whatsapp.to` as unset and falls through to the next source, instead of failing on an empty message override or route. The resolved number is trimmed.

### Added
- `fixtures/whatsapp.json`, shared with the Rust crate `laravel-whatsapp`, and `tests/FixturesTest.php` that runs every case in it (request URLs, payloads, recipients, error helpers, retries, token redaction, credential checks).

---

## [1.2.1] - 2026-12-02

### Fixed

- Require `guzzlehttp/guzzle`: the Laravel HTTP client needs it, and Laravel 10 does not install it by default.

## [1.2.0] - 2026-12-02

### Changed (behavior fix)
- `WhatsappApiException` helper semantics corrected against Meta's error-code reference. Method names are unchanged, but the codes they match differ:
  - `isInvalidPhoneNumber()` now matches 131009 (parameter value not valid); it used to match 130472, which is a marketing-experiment code.
  - `isPhoneNumberNotOnWhatsapp()` now matches 131026 (message undeliverable); it used to match 131030.
  - New `isRecipientNotAllowed()` matches 131030 (recipient not in the allowed list of a test number).
- Default Graph API version raised from v20.0 to v27.0 (the version used in Meta's current Cloud API examples). Still overridable with `WHATSAPP_API_URL`.

### Fixed
- `isInvalidToken()` also matches Meta OAuth error code 190 (not only 401).
- `isRateLimit()` also matches 130429, 80007, 4 and HTTP 429. The exception now carries the HTTP status (`getHttpStatus()`).
- Retry on rate limit now fires on HTTP 429 or error codes 429/130429.
- `sendTemplate()` payload now includes `"recipient_type": "individual"`.
- `request()` now throws `WhatsappChannelException::missingToken()` when the access token is empty.
- The access token is redacted from API error messages so it cannot leak into exceptions or logs.

---

## [1.1.1] — 2026-08-11

### Fixed
- CI & Composer: `orchestra/testbench` sürüm kısıtı `^8.0|^9.0|^10.0|^11.0` olarak genişletildi (Laravel 13 desteği için `^11.0` eklendi)
- CI & Composer: `phpunit/phpunit` sürüm kısıtına `^13.0` desteği eklendi
- CI & Composer: Packagist security advisories engeli (`policy.advisories.block: false` ve `COMPOSER_POLICY_ADVISORIES_BLOCK: 0`) aşılarak Laravel 10/11 matrix testlerinin kurulabilmesi sağlandı
- CI matrix: Laravel 13 PHP 8.3+ gerektirdiğinden `php: '8.2'` × `laravel: '13.*'` kombinasyonu matristen hariç tutuldu (`exclude`)

---

## [1.1.0] — 2026-08-11

### Fixed
- `WhatsappBot` constructor: `$config['retry']` key yoksa `null['times']` erişimi fatal error veriyordu; `$retry = $config['retry'] ?? []` ile null-safety sağlandı
- `WhatsappBot::request()`: `do...while` döngüsündeki son `throw` satırı unreachable code'du; döngü `while(true)` + `break`-less pattern'e refactor edildi

### Changed
- `composer.json`: `minimum-stability` `dev` → `stable` olarak güncellendi (library paketi için doğru değer)
- CI matrix: Laravel `13.*` eklendi (PHP 8.2 / 8.3 / 8.4 × Laravel 10 / 11 / 12 / 13 → 12 kombinasyon)

---

## [1.0.0] — 2024-08-11

### Added
- `WhatsappBot` — main API client for the Meta WhatsApp Business Cloud API
  - `sendMessage()` — send text messages
  - `sendTemplate()` — send pre-approved template messages
  - `sendImage()` — send image messages with optional caption
  - `sendDocument()` — send document messages with optional caption and filename
  - `sendAudio()` — send audio messages
  - `sendVideo()` — send video messages with optional caption
  - `request()` — raw HTTP request to any Meta Graph API endpoint
  - HTTP 429 retry logic with configurable attempts and delay
  - Optional proxy support
  - Optional debug logging via Laravel's log channel
- `WhatsappMessage` — fluent message builder
  - Text message mode with `create()`, `text()`, `content()`
  - Template message mode with `template(name, language, components)`
  - Recipient override with `to()`
  - Link preview control with `preview(bool)`
- `WhatsappChannel` — Laravel notification channel
  - 3-level recipient resolution: message → model routing → config default
- `WhatsappFacade` — `Whatsapp::sendMessage(...)` facade with full `@method` PHPDoc
- `WhatsappServiceProvider` — auto-discovery, singleton binding, publish groups
- `WhatsappTestCommand` — `php artisan whatsapp:test` with `--to` and `--message` options
- `WhatsappApiException` — with helpers: `isRateLimit()`, `isInvalidToken()`, `isInvalidPhoneNumber()`, `isPhoneNumberNotOnWhatsapp()`, `isOutsideMessageWindow()`
- `WhatsappChannelException` — with factory methods: `missingToken()`, `missingPhoneNumberId()`, `missingRecipient()`, `invalidNotifiable()`
- Language files: `en` and `tr`
- GitHub Actions CI: PHP 8.2 / 8.3 / 8.4 × Laravel 10 / 11 / 12 matrix
- Full PHPUnit test suite (WhatsappBotTest, WhatsappMessageTest, WhatsappChannelTest)

[Unreleased]: https://github.com/ozkanozcan/laravel-whatsapp/compare/v1.1.1...HEAD
[1.1.1]: https://github.com/ozkanozcan/laravel-whatsapp/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/ozkanozcan/laravel-whatsapp/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/ozkanozcan/laravel-whatsapp/releases/tag/v1.0.0
