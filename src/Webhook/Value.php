<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * The payload of a change.
 */
final readonly class Value
{
    /**
     * @param  string  $messagingProduct  "whatsapp"
     * @param  Metadata  $metadata  The business phone number that was addressed
     * @param  list<Contact>  $contacts  Profiles of the senders of $messages
     * @param  list<Message>  $messages  Inbound messages from customers
     * @param  list<Status>  $statuses  Delivery updates for outbound messages
     * @param  list<WebhookError>  $errors  Errors that concern the change as a whole
     */
    public function __construct(
        public string $messagingProduct,
        public Metadata $metadata,
        public array $contacts,
        public array $messages,
        public array $statuses,
        public array $errors,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'messaging_product'),
            Metadata::fromArray(Cast::object($data, 'metadata') ?? []),
            array_map(Contact::fromArray(...), Cast::objects($data, 'contacts')),
            array_map(Message::fromArray(...), Cast::objects($data, 'messages')),
            array_map(Status::fromArray(...), Cast::objects($data, 'statuses')),
            array_map(WebhookError::fromArray(...), Cast::objects($data, 'errors')),
        );
    }
}
