<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * An emoji reaction to a message.
 */
final readonly class Reaction
{
    /**
     * @param  string  $messageId  The id of the message reacted to
     * @param  string  $emoji  The emoji; empty when the reaction was removed
     */
    public function __construct(
        public string $messageId,
        public string $emoji,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'message_id'), Cast::string($data, 'emoji'));
    }
}
