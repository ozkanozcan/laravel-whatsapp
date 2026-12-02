<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * One inbound message. $type says which content property is set.
 */
readonly class Message
{
    /**
     * @param  string  $id  The message id ("wamid..."). Pass it to WhatsappBot::markAsRead()
     * @param  string  $from  The sender's WhatsApp id (phone number)
     * @param  string  $timestamp  Unix seconds as Meta sends it; see time()
     * @param  string  $type  text, image, document, audio, video, sticker, location, button, interactive, reaction, order, contacts, system, unsupported, ...
     * @param  string|null  $text  The body, when $type is "text"
     * @param  Media|null  $image  Set when $type is "image"
     * @param  Media|null  $document  Set when $type is "document"
     * @param  Media|null  $audio  Set when $type is "audio"
     * @param  Media|null  $video  Set when $type is "video"
     * @param  Media|null  $sticker  Set when $type is "sticker"
     * @param  Location|null  $location  Set when $type is "location"
     * @param  Button|null  $button  Set when $type is "button" (a quick reply button of a template)
     * @param  Interactive|null  $interactive  Set when $type is "interactive" (a reply to a button or list message)
     * @param  Reaction|null  $reaction  Set when $type is "reaction"
     * @param  Context|null  $context  Set when the message replies to or forwards another one
     * @param  list<WebhookError>  $errors  Set when $type is "unsupported"
     * @param  array<string, mixed>  $raw  The message exactly as Meta sent it, for types without a typed property
     */
    public function __construct(
        public string $id,
        public string $from,
        public string $timestamp,
        public string $type,
        public ?string $text = null,
        public ?Media $image = null,
        public ?Media $document = null,
        public ?Media $audio = null,
        public ?Media $video = null,
        public ?Media $sticker = null,
        public ?Location $location = null,
        public ?Button $button = null,
        public ?Interactive $interactive = null,
        public ?Reaction $reaction = null,
        public ?Context $context = null,
        public array $errors = [],
        public array $raw = [],
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $text = Cast::object($data, 'text');

        return new self(
            id: Cast::string($data, 'id'),
            from: Cast::string($data, 'from'),
            timestamp: Cast::string($data, 'timestamp'),
            type: Cast::string($data, 'type'),
            text: $text !== null ? Cast::string($text, 'body') : null,
            image: self::make($data, 'image', Media::fromArray(...)),
            document: self::make($data, 'document', Media::fromArray(...)),
            audio: self::make($data, 'audio', Media::fromArray(...)),
            video: self::make($data, 'video', Media::fromArray(...)),
            sticker: self::make($data, 'sticker', Media::fromArray(...)),
            location: self::make($data, 'location', Location::fromArray(...)),
            button: self::make($data, 'button', Button::fromArray(...)),
            interactive: self::make($data, 'interactive', Interactive::fromArray(...)),
            reaction: self::make($data, 'reaction', Reaction::fromArray(...)),
            context: self::make($data, 'context', Context::fromArray(...)),
            errors: array_map(WebhookError::fromArray(...), Cast::objects($data, 'errors')),
            raw: $data,
        );
    }

    /**
     * The timestamp as a UTC time, or null when it is not a number.
     */
    public function time(): ?\DateTimeImmutable
    {
        return Cast::time($this->timestamp);
    }

    /**
     * The text a person wrote or chose: the text body, a button text, an
     * interactive reply title or a media caption. '' otherwise.
     */
    public function content(): string
    {
        if ($this->text !== null) {
            return $this->text;
        }

        if ($this->button !== null) {
            return $this->button->text;
        }

        if ($this->interactive?->reply() !== null) {
            return $this->interactive->reply()->title;
        }

        return ($this->image ?? $this->document ?? $this->video)?->caption ?? '';
    }

    /**
     * The media of an image, document, audio, video or sticker message, or
     * null. Download it with its id through the Graph API.
     */
    public function media(): ?Media
    {
        return $this->image ?? $this->document ?? $this->audio ?? $this->video ?? $this->sticker;
    }

    /**
     * @template T
     *
     * @param  array<string, mixed>  $data
     * @param  callable(array<string, mixed>): T  $factory
     * @return T|null
     */
    private static function make(array $data, string $key, callable $factory): mixed
    {
        $value = Cast::object($data, $key);

        return $value !== null ? $factory($value) : null;
    }
}
