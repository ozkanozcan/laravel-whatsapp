<?php

namespace OzkanOzcan\LaravelWhatsapp;

use Illuminate\Support\Facades\Route;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappWebhookException;
use OzkanOzcan\LaravelWhatsapp\Http\Controllers\WhatsappWebhookController;
use OzkanOzcan\LaravelWhatsapp\Http\Middleware\VerifyWhatsappSignature;
use OzkanOzcan\LaravelWhatsapp\Webhook\WebhookNotification;

/**
 * Entry point for Meta webhooks: the verification handshake, the signature
 * check, parsing, and an opt-in route registration helper.
 */
class WhatsappWebhook
{
    /** The request header that carries Meta's HMAC of the body. */
    public const SIGNATURE_HEADER = 'X-Hub-Signature-256';

    /** The largest notification body accepted unless whatsapp.webhook.max_bytes says otherwise (4 MiB). */
    public const DEFAULT_MAX_BYTES = 4194304;

    /**
     * Register the webhook routes. Nothing is registered unless you call this.
     *
     * GET  {uri} answers Meta's verification handshake.
     * POST {uri} verifies X-Hub-Signature-256, parses the notification and dispatches the events.
     *
     * Call it from routes/api.php (URL: /api/whatsapp/webhook) or routes/web.php;
     * the POST route skips Laravel's CSRF check, the signature is the authentication.
     *
     * @param  string  $uri  Path of the endpoint
     * @param  array<int, string>|string  $middleware  Extra middleware for both routes (for example a throttle)
     */
    public static function routes(string $uri = 'whatsapp/webhook', array|string $middleware = []): void
    {
        $middleware = (array) $middleware;

        Route::get($uri, [WhatsappWebhookController::class, 'verify'])
            ->middleware($middleware)
            ->name('whatsapp.webhook.verify');

        Route::post($uri, [WhatsappWebhookController::class, 'receive'])
            ->middleware([...$middleware, VerifyWhatsappSignature::class])
            ->withoutMiddleware([
                'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
                'Illuminate\Foundation\Http\Middleware\ValidateCsrfToken',
                'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
            ])
            ->name('whatsapp.webhook.receive');
    }

    /**
     * Answer Meta's verification handshake. $query is the query of the GET
     * request (hub.mode, hub.verify_token, hub.challenge; PHP's hub_mode
     * spelling is accepted too). Returns the challenge to write back as plain
     * text with status 200. The token is compared in constant time, and an
     * empty $verifyToken always refuses.
     *
     * @param  array<mixed>  $query
     *
     * @throws WhatsappWebhookException
     */
    public static function verifyChallenge(array $query, string $verifyToken): string
    {
        if ($verifyToken === '') {
            throw WhatsappWebhookException::missingVerifyToken();
        }

        if (self::hub($query, 'mode') !== 'subscribe') {
            throw WhatsappWebhookException::invalidVerifyRequest('hub.mode must be subscribe.');
        }

        // Hash both sides so the comparison time does not depend on the token length.
        if (! hash_equals(hash('sha256', $verifyToken), hash('sha256', self::hub($query, 'verify_token')))) {
            throw WhatsappWebhookException::invalidVerifyToken();
        }

        $challenge = self::hub($query, 'challenge');

        if ($challenge === '') {
            throw WhatsappWebhookException::invalidVerifyRequest('hub.challenge is missing.');
        }

        return $challenge;
    }

    /**
     * Check the X-Hub-Signature-256 header ("sha256=<hex>") against an
     * HMAC-SHA256 of $body keyed with $appSecret. $body must be the raw request
     * body exactly as received ($request->getContent()), before any decoding.
     *
     * @throws WhatsappWebhookException
     */
    public static function verifySignature(string $body, ?string $header, string $appSecret): void
    {
        if ($appSecret === '') {
            throw WhatsappWebhookException::missingAppSecret();
        }

        $header = trim((string) $header);

        if ($header === '') {
            throw WhatsappWebhookException::invalidSignature(self::SIGNATURE_HEADER . ' header is missing.');
        }

        if (! str_starts_with($header, 'sha256=')) {
            throw WhatsappWebhookException::invalidSignature('header must start with sha256=.');
        }

        $digest = substr($header, 7);

        if (! ctype_xdigit($digest)) {
            throw WhatsappWebhookException::invalidSignature('header is not hexadecimal.');
        }

        if (! hash_equals(hash_hmac('sha256', $body, $appSecret), strtolower($digest))) {
            throw WhatsappWebhookException::invalidSignature();
        }
    }

    /**
     * The X-Hub-Signature-256 value Meta would send for $body. Useful in tests.
     */
    public static function sign(string $body, string $appSecret): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $appSecret);
    }

    /**
     * Decode a notification body. Verify the signature first, with
     * verifySignature() on the same string. Unknown fields are ignored, so new
     * Meta fields never break parsing.
     *
     * @throws WhatsappWebhookException
     */
    public static function parse(string $body): WebhookNotification
    {
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw WhatsappWebhookException::invalidPayload($e);
        }

        // Only a JSON object is a notification; "[]", "null", "1" and strings are not.
        if (! is_array($data) || ! str_starts_with(ltrim($body), '{')) {
            throw WhatsappWebhookException::invalidPayload();
        }

        return WebhookNotification::fromArray($data);
    }

    /**
     * Read hub.<name> from a query array, as "hub.name" or PHP's "hub_name".
     *
     * @param  array<mixed>  $query
     */
    protected static function hub(array $query, string $name): string
    {
        $value = $query['hub.' . $name] ?? $query['hub_' . $name] ?? '';

        return is_string($value) ? $value : '';
    }
}
