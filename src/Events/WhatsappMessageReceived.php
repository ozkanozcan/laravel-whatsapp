<?php

namespace OzkanOzcan\LaravelWhatsapp\Events;

use OzkanOzcan\LaravelWhatsapp\Webhook\InboundMessage;

/**
 * Dispatched for every inbound message of a verified notification.
 */
class WhatsappMessageReceived
{
    public function __construct(public readonly InboundMessage $message)
    {
    }
}
