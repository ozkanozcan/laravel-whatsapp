<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A tap on a quick reply button of a template message.
 */
final readonly class Button
{
    /**
     * @param  string  $payload  The payload the template defined for the button
     * @param  string  $text  The button label
     */
    public function __construct(
        public string $payload,
        public string $text,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Cast::string($data, 'payload'), Cast::string($data, 'text'));
    }
}
