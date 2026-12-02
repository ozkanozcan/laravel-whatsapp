<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A shared location.
 */
final readonly class Location
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public string $name = '',
        public string $address = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::float($data, 'latitude'),
            Cast::float($data, 'longitude'),
            Cast::string($data, 'name'),
            Cast::string($data, 'address'),
        );
    }
}
