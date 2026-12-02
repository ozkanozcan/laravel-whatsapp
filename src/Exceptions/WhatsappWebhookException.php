<?php

namespace OzkanOzcan\LaravelWhatsapp\Exceptions;

use RuntimeException;

/**
 * Thrown while verifying or reading a webhook request from Meta. These errors
 * are permanent: delivering the same request again cannot succeed. Messages
 * never contain the verify token, the app secret or the request body.
 */
class WhatsappWebhookException extends RuntimeException
{
    public const MISSING_VERIFY_TOKEN = 'missing_verify_token';

    public const INVALID_VERIFY_TOKEN = 'invalid_verify_token';

    public const INVALID_VERIFY_REQUEST = 'invalid_verify_request';

    public const MISSING_APP_SECRET = 'missing_app_secret';

    public const INVALID_SIGNATURE = 'invalid_signature';

    public const PAYLOAD_TOO_LARGE = 'payload_too_large';

    public const INVALID_PAYLOAD = 'invalid_payload';

    final public function __construct(
        string $message,
        protected string $reason,
        protected int $statusCode,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The configured verify token is empty. The handshake is refused rather than accepted.
     */
    public static function missingVerifyToken(): static
    {
        return new static(
            'WhatsApp webhook verify token is not configured. Set WHATSAPP_VERIFY_TOKEN in your .env file.',
            self::MISSING_VERIFY_TOKEN,
            500
        );
    }

    /**
     * hub.verify_token does not match the configured token.
     */
    public static function invalidVerifyToken(): static
    {
        return new static('WhatsApp webhook verify token does not match.', self::INVALID_VERIFY_TOKEN, 403);
    }

    /**
     * The handshake query is not a subscribe request with a challenge.
     */
    public static function invalidVerifyRequest(string $detail): static
    {
        return new static(
            'Invalid WhatsApp webhook verification request: ' . $detail,
            self::INVALID_VERIFY_REQUEST,
            400
        );
    }

    /**
     * The configured app secret is empty. Signatures cannot be verified, so requests are refused.
     */
    public static function missingAppSecret(): static
    {
        return new static(
            'WhatsApp webhook app secret is not configured. Set WHATSAPP_APP_SECRET in your .env file.',
            self::MISSING_APP_SECRET,
            500
        );
    }

    /**
     * The X-Hub-Signature-256 header is missing, malformed or does not match the body.
     */
    public static function invalidSignature(string $detail = ''): static
    {
        return new static(
            'Invalid WhatsApp webhook signature' . ($detail !== '' ? ': ' . $detail : '.'),
            self::INVALID_SIGNATURE,
            401
        );
    }

    /**
     * The request body is larger than whatsapp.webhook.max_bytes.
     */
    public static function payloadTooLarge(): static
    {
        return new static('WhatsApp webhook payload is too large.', self::PAYLOAD_TOO_LARGE, 413);
    }

    /**
     * The body is not a JSON object of the Cloud API notification shape.
     */
    public static function invalidPayload(?\Throwable $previous = null): static
    {
        return new static(
            'Invalid WhatsApp webhook payload: the body is not a JSON object.',
            self::INVALID_PAYLOAD,
            400,
            $previous
        );
    }

    /**
     * One of the class constants, for example self::INVALID_SIGNATURE.
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * The HTTP status the webhook endpoint answers with for this error.
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
