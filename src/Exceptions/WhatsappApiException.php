<?php

namespace OzkanOzcan\LaravelWhatsapp\Exceptions;

use RuntimeException;

class WhatsappApiException extends RuntimeException
{
    protected int $whatsappErrorCode;

    protected string $whatsappDescription;

    /** @var int|null WhatsApp-specific error sub-code from Meta API response */
    protected ?int $whatsappErrorSubCode;

    /** @var int|null HTTP status of the Meta response, when known */
    protected ?int $httpStatus;

    public function __construct(
        string $description,
        int $errorCode = 0,
        ?int $errorSubCode = null,
        ?\Throwable $previous = null,
        ?int $httpStatus = null
    ) {
        $this->httpStatus = $httpStatus;
        $this->whatsappErrorCode    = $errorCode;
        $this->whatsappDescription  = $description;
        $this->whatsappErrorSubCode = $errorSubCode;

        parent::__construct(
            sprintf('WhatsApp API Error [%d]: %s', $errorCode, $description),
            $errorCode,
            $previous
        );
    }

    public function getWhatsappErrorCode(): int
    {
        return $this->whatsappErrorCode;
    }

    public function getWhatsappDescription(): string
    {
        return $this->whatsappDescription;
    }

    public function getWhatsappErrorSubCode(): ?int
    {
        return $this->whatsappErrorSubCode;
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * Too many requests: HTTP 429 or Meta codes 429, 130429 (throughput),
     * 80007 (account rate limit) and 4 (app rate limit).
     */
    public function isRateLimit(): bool
    {
        return in_array($this->whatsappErrorCode, [429, 130429, 80007, 4], true)
            || $this->httpStatus === 429;
    }

    /**
     * Invalid or expired access token: HTTP 401 or Meta OAuth error code 190.
     */
    public function isInvalidToken(): bool
    {
        return in_array($this->whatsappErrorCode, [401, 190], true)
            || $this->httpStatus === 401;
    }

    /**
     * Meta error code 131009 - parameter value is not valid (e.g. malformed recipient number).
     */
    public function isInvalidPhoneNumber(): bool
    {
        return $this->whatsappErrorCode === 131009;
    }

    /**
     * Meta error code 131026 - message undeliverable (recipient not on WhatsApp,
     * has not accepted the latest terms, or uses an outdated client).
     */
    public function isPhoneNumberNotOnWhatsapp(): bool
    {
        return $this->whatsappErrorCode === 131026;
    }

    /**
     * Meta error code 131030 - recipient is not in the allowed list (test numbers).
     */
    public function isRecipientNotAllowed(): bool
    {
        return $this->whatsappErrorCode === 131030;
    }

    /**
     * Message outside of the 24-hour customer-initiated conversation window.
     * Meta error code 131047.
     */
    public function isOutsideMessageWindow(): bool
    {
        return $this->whatsappErrorCode === 131047;
    }
}
