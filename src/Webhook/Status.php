<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappApiException;

/**
 * A delivery update for a message you sent.
 */
readonly class Status
{
    /** The message left WhatsApp's servers. */
    public const SENT = 'sent';

    /** The message reached the recipient's device. */
    public const DELIVERED = 'delivered';

    /** The recipient read the message. */
    public const READ = 'read';

    /** The message could not be delivered; see error(). */
    public const FAILED = 'failed';

    /**
     * @param  string  $id  The id of the sent message (messages.0.id of the send response)
     * @param  string  $status  Status::SENT, DELIVERED, READ or FAILED
     * @param  string  $timestamp  Unix seconds as Meta sends it; see time()
     * @param  string  $recipientId  The recipient's WhatsApp id (phone number)
     * @param  Conversation|null  $conversation  The billing conversation, when Meta sends it
     * @param  Pricing|null  $pricing  The pricing information, when Meta sends it
     * @param  list<WebhookError>  $errors  Explains a failed status
     * @param  array<string, mixed>  $raw  The status exactly as Meta sent it
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $timestamp,
        public string $recipientId,
        public ?Conversation $conversation = null,
        public ?Pricing $pricing = null,
        public array $errors = [],
        public array $raw = [],
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $conversation = Cast::object($data, 'conversation');
        $pricing      = Cast::object($data, 'pricing');

        return new self(
            id: Cast::string($data, 'id'),
            status: Cast::string($data, 'status'),
            timestamp: Cast::string($data, 'timestamp'),
            recipientId: Cast::string($data, 'recipient_id'),
            conversation: $conversation !== null ? Conversation::fromArray($conversation) : null,
            pricing: $pricing !== null ? Pricing::fromArray($pricing) : null,
            errors: array_map(WebhookError::fromArray(...), Cast::objects($data, 'errors')),
            raw: $data,
        );
    }

    /**
     * The timestamp as a UTC time, or null when it is not a number.
     */
    public function time(): ?\DateTimeImmutable
    {
        return Cast::time($this->timestamp);
    }

    public function isSent(): bool
    {
        return $this->status === self::SENT;
    }

    public function isDelivered(): bool
    {
        return $this->status === self::DELIVERED;
    }

    public function isRead(): bool
    {
        return $this->status === self::READ;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    /**
     * The first error of a failed status, or null when there is none.
     */
    public function error(): ?WebhookError
    {
        return $this->errors[0] ?? null;
    }

    /**
     * The first error as the exception the send methods throw (returned, not
     * thrown), or null. Meta's error codes match, so its helpers work.
     */
    public function exception(): ?WhatsappApiException
    {
        return $this->error()?->toException();
    }
}
