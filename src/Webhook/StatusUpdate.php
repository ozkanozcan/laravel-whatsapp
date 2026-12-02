<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A Status together with the context of the change it came in.
 */
final readonly class StatusUpdate extends Status
{
    /**
     * @param  string  $phoneNumberId  The business phone number id the message was sent from
     * @param  string  $displayPhoneNumber  That number as shown
     */
    public function __construct(
        Status $status,
        public string $phoneNumberId,
        public string $displayPhoneNumber,
    ) {
        parent::__construct(
            $status->id,
            $status->status,
            $status->timestamp,
            $status->recipientId,
            $status->conversation,
            $status->pricing,
            $status->errors,
            $status->raw,
        );
    }
}
