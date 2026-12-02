<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The button or list row the customer chose.
 */
final readonly class InteractiveReply
{
    /**
     * @param  string  $id  The id you gave the button or row
     * @param  string  $title  Its label
     * @param  string  $description  The row description (list replies only)
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $description = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            Cast::string($data, 'title'),
            Cast::string($data, 'description'),
        );
    }
}
