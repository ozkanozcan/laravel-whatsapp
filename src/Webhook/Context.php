<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * Links a message to another one (a reply or a forward).
 */
final readonly class Context
{
    /**
     * @param  string  $id  The id of the message replied to
     * @param  string  $from  The sender of that message
     * @param  bool  $forwarded  True for a forwarded message
     * @param  bool  $frequentlyForwarded  True for a message forwarded many times
     */
    public function __construct(
        public string $id = '',
        public string $from = '',
        public bool $forwarded = false,
        public bool $frequentlyForwarded = false,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            Cast::string($data, 'from'),
            Cast::bool($data, 'forwarded'),
            Cast::bool($data, 'frequently_forwarded'),
        );
    }
}
