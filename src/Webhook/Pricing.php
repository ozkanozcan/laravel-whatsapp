<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The pricing information of a status.
 */
final readonly class Pricing
{
    /**
     * @param  bool  $billable  True when the message is charged
     * @param  string  $pricingModel  For example "CBP" or "PMP"
     * @param  string  $category  For example "service" or "marketing"
     * @param  string  $type  For example "regular" or "free_customer_service"
     */
    public function __construct(
        public bool $billable,
        public string $pricingModel,
        public string $category,
        public string $type = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::bool($data, 'billable'),
            Cast::string($data, 'pricing_model'),
            Cast::string($data, 'category'),
            Cast::string($data, 'type'),
        );
    }
}
