<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * One WhatsApp Business Account's part of a notification.
 */
final readonly class Entry
{
    /**
     * @param  string  $id  The WhatsApp Business Account id
     * @param  list<Change>  $changes
     */
    public function __construct(
        public string $id,
        public array $changes,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            array_map(Change::fromArray(...), Cast::objects($data, 'changes')),
        );
    }
}
