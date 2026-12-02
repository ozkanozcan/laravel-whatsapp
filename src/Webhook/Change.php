<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * One changed field of an entry, usually "messages".
 */
final readonly class Change
{
    /**
     * @param  string  $field  The subscribed webhook field, for example "messages"
     */
    public function __construct(
        public string $field,
        public Value $value,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'field'),
            Value::fromArray(Cast::object($data, 'value') ?? []),
        );
    }
}
