<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * A reply to an interactive (button or list) message.
 */
final readonly class Interactive
{
    /**
     * @param  string  $type  "button_reply" or "list_reply"
     * @param  InteractiveReply|null  $buttonReply  Set for a reply button tap
     * @param  InteractiveReply|null  $listReply  Set for a list row choice
     */
    public function __construct(
        public string $type,
        public ?InteractiveReply $buttonReply = null,
        public ?InteractiveReply $listReply = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $button = Cast::object($data, 'button_reply');
        $list   = Cast::object($data, 'list_reply');

        return new self(
            Cast::string($data, 'type'),
            $button !== null ? InteractiveReply::fromArray($button) : null,
            $list !== null ? InteractiveReply::fromArray($list) : null,
        );
    }

    /**
     * The button or list row the customer chose, whichever is set.
     */
    public function reply(): ?InteractiveReply
    {
        return $this->buttonReply ?? $this->listReply;
    }
}
