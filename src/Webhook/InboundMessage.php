<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A Message together with the context of the change it came in.
 */
final readonly class InboundMessage extends Message
{
    /**
     * @param  string  $phoneNumberId  The business phone number id that received it
     * @param  string  $displayPhoneNumber  That number as shown
     * @param  string  $contactName  The sender's profile name, '' when unknown
     */
    public function __construct(
        Message $message,
        public string $phoneNumberId,
        public string $displayPhoneNumber,
        public string $contactName = '',
    ) {
        parent::__construct(
            $message->id,
            $message->from,
            $message->timestamp,
            $message->type,
            $message->text,
            $message->image,
            $message->document,
            $message->audio,
            $message->video,
            $message->sticker,
            $message->location,
            $message->button,
            $message->interactive,
            $message->reaction,
            $message->context,
            $message->errors,
            $message->raw,
        );
    }
}
