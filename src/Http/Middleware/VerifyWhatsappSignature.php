<?php

namespace OzkanOzcan\LaravelWhatsapp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappWebhookException;
use OzkanOzcan\LaravelWhatsapp\WhatsappWebhook;

/**
 * Lets a request through only when its X-Hub-Signature-256 header is a valid
 * HMAC-SHA256 of the raw body, keyed with whatsapp.webhook.app_secret.
 *
 * 401 for a missing, malformed or wrong signature, 413 above
 * whatsapp.webhook.max_bytes and 500 when the app secret is not configured
 * (a missing secret never lets a request through).
 */
class VerifyWhatsappSignature
{
    public function handle(Request $request, Closure $next): mixed
    {
        $body     = (string) $request->getContent();
        $maxBytes = (int) config('whatsapp.webhook.max_bytes', WhatsappWebhook::DEFAULT_MAX_BYTES);

        try {
            if ($maxBytes > 0 && strlen($body) > $maxBytes) {
                throw WhatsappWebhookException::payloadTooLarge();
            }

            WhatsappWebhook::verifySignature(
                $body,
                $request->headers->get(WhatsappWebhook::SIGNATURE_HEADER),
                (string) config('whatsapp.webhook.app_secret', '')
            );
        } catch (WhatsappWebhookException $e) {
            return self::refuse($e);
        }

        return $next($request);
    }

    /**
     * The plain-text response for a refused webhook request. With
     * whatsapp.logging on, the reason is logged; bodies and secrets never are.
     */
    public static function refuse(WhatsappWebhookException $e): Response
    {
        if (config('whatsapp.logging', false)) {
            Log::warning('[LaravelWhatsapp] Webhook request refused', ['reason' => $e->getReason()]);
        }

        $text = match ($e->getStatusCode()) {
            401     => 'invalid signature',
            403     => 'forbidden',
            413     => 'payload too large',
            500     => 'webhook is not configured',
            default => 'bad request',
        };

        return new Response($text, $e->getStatusCode(), ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
