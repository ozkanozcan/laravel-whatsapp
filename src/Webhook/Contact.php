<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The profile of a customer.
 */
final readonly class Contact
{
    /**
     * @param  string  $waId  The customer's WhatsApp id, which is their phone number
     * @param  string  $name  The customer's WhatsApp profile name
     */
    public function __construct(
        public string $waId,
        public string $name,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'wa_id'),
            Cast::string(Cast::object($data, 'profile') ?? [], 'name'),
        );
    }
}
