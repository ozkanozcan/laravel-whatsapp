<?php

namespace OzkanOzcan\LaravelWhatsapp\Events;

use OzkanOzcan\LaravelWhatsapp\Webhook\StatusUpdate;

/**
 * Dispatched for every delivery update (sent, delivered, read, failed) of a
 * verified notification.
 */
class WhatsappStatusUpdated
{
    public function __construct(public readonly StatusUpdate $status)
    {
    }
}
