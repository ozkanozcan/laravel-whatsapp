<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The business phone number of a change.
 */
final readonly class Metadata
{
    /**
     * @param  string  $displayPhoneNumber  The business number as shown, without a plus sign
     * @param  string  $phoneNumberId  The id configured as WHATSAPP_PHONE_NUMBER_ID
     */
    public function __construct(
        public string $displayPhoneNumber,
        public string $phoneNumberId,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'display_phone_number'),
            Cast::string($data, 'phone_number_id'),
        );
    }
}
