<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappApiException;

/**
 * An error object of a notification: a failed status, an unsupported message
 * or a change. Its codes are the codes WhatsappApiException carries.
 */
final readonly class WebhookError
{
    /**
     * @param  int  $code  Meta's error code
     * @param  string  $title  The short error title
     * @param  string  $message  The error message, when Meta sends one
     * @param  string  $details  The long error description (error_data.details)
     * @param  string  $href  Link to the error documentation, when sent
     */
    public function __construct(
        public int $code,
        public string $title,
        public string $message = '',
        public string $details = '',
        public string $href = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Cast::int($data, 'code'),
            Cast::string($data, 'title'),
            Cast::string($data, 'message'),
            Cast::string(Cast::object($data, 'error_data') ?? [], 'details'),
            Cast::string($data, 'href'),
        );
    }

    /**
     * The message, else the details, else the title.
     */
    public function description(): string
    {
        foreach ([$this->message, $this->details, $this->title] as $text) {
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * The error as the exception the send methods throw, so its helpers
     * (isOutsideMessageWindow(), isPhoneNumberNotOnWhatsapp(), ...) work on it.
     * It is returned, not thrown.
     */
    public function toException(): WhatsappApiException
    {
        return new WhatsappApiException($this->description(), $this->code);
    }
}
