<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A notification Meta posts to your webhook URL.
 */
final readonly class WebhookNotification
{
    /**
     * @param  string  $object  "whatsapp_business_account"
     * @param  list<Entry>  $entries  One entry per WhatsApp Business Account
     */
    public function __construct(
        public string $object,
        public array $entries,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data  The decoded notification body
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'object'),
            array_map(Entry::fromArray(...), Cast::objects($data, 'entry')),
        );
    }

    /**
     * Every inbound message of the notification, in order, with the business
     * phone number and the sender's profile name filled in.
     *
     * @return list<InboundMessage>
     */
    public function messages(): array
    {
        $out = [];

        foreach ($this->entries as $entry) {
            foreach ($entry->changes as $change) {
                $value = $change->value;
                $names = [];

                foreach ($value->contacts as $contact) {
                    $names[$contact->waId] = $contact->name;
                }

                foreach ($value->messages as $message) {
                    $out[] = new InboundMessage(
                        $message,
                        $value->metadata->phoneNumberId,
                        $value->metadata->displayPhoneNumber,
                        $names[$message->from] ?? '',
                    );
                }
            }
        }

        return $out;
    }

    /**
     * Every delivery update of the notification, in order.
     *
     * @return list<StatusUpdate>
     */
    public function statuses(): array
    {
        $out = [];

        foreach ($this->entries as $entry) {
            foreach ($entry->changes as $change) {
                foreach ($change->value->statuses as $status) {
                    $out[] = new StatusUpdate(
                        $status,
                        $change->value->metadata->phoneNumberId,
                        $change->value->metadata->displayPhoneNumber,
                    );
                }
            }
        }

        return $out;
    }
}
