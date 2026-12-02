<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The conversation a status belongs to.
 */
final readonly class Conversation
{
    /**
     * @param  string  $id  The conversation id
     * @param  string  $expirationTimestamp  Unix seconds when the window ends, when sent
     * @param  string  $originType  The category, for example "service" or "marketing"
     */
    public function __construct(
        public string $id,
        public string $expirationTimestamp = '',
        public string $originType = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            Cast::string($data, 'expiration_timestamp'),
            Cast::string(Cast::object($data, 'origin') ?? [], 'type'),
        );
    }

    /**
     * When the conversation window ends, or null when Meta did not send it.
     */
    public function expiresAt(): ?\DateTimeImmutable
    {
        return Cast::time($this->expirationTimestamp);
    }
}
