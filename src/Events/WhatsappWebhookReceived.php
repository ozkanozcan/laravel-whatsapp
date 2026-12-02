<?php

namespace OzkanOzcan\LaravelWhatsapp\Events;

use OzkanOzcan\LaravelWhatsapp\Webhook\WebhookNotification;

/**
 * Dispatched once for every verified notification, before the per-message and
 * per-status events.
 */
class WhatsappWebhookReceived
{
    public function __construct(public readonly WebhookNotification $webhook)
    {
    }
}
