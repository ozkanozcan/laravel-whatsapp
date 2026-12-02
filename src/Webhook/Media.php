<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * An image, document, audio, video or sticker.
 */
final readonly class Media
{
    /**
     * @param  string  $id  The media id, used to look up and download the file through the Graph API
     * @param  string  $mimeType  For example "image/jpeg"
     * @param  string  $sha256  Checksum of the file
     * @param  string  $caption  Caption of an image, document or video
     * @param  string  $filename  Name of a document
     * @param  bool  $voice  True for a voice note (audio)
     * @param  bool  $animated  True for an animated sticker
     */
    public function __construct(
        public string $id,
        public string $mimeType,
        public string $sha256 = '',
        public string $caption = '',
        public string $filename = '',
        public bool $voice = false,
        public bool $animated = false,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::string($data, 'id'),
            Cast::string($data, 'mime_type'),
            Cast::string($data, 'sha256'),
            Cast::string($data, 'caption'),
            Cast::string($data, 'filename'),
            Cast::bool($data, 'voice'),
            Cast::bool($data, 'animated'),
        );
    }
}
