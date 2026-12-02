<?php

namespace OzkanOzcan\LaravelWhatsapp\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappMessageReceived;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappStatusUpdated;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappWebhookReceived;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappWebhookException;
use OzkanOzcan\LaravelWhatsapp\Http\Middleware\VerifyWhatsappSignature;
use OzkanOzcan\LaravelWhatsapp\WhatsappWebhook;

class WhatsappWebhookController
{
    /**
     * GET: Meta's verification handshake. 200 with hub.challenge as plain
     * text, 403 for a wrong token, 400 for a malformed request and 500 when
     * the verify token is not configured.
     */
    public function verify(Request $request): Response
    {
        try {
            $challenge = WhatsappWebhook::verifyChallenge(
                $request->query->all(),
                (string) config('whatsapp.webhook.verify_token', '')
            );
        } catch (WhatsappWebhookException $e) {
            return VerifyWhatsappSignature::refuse($e);
        }

        return new Response($challenge, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * POST: a notification. Mount it behind VerifyWhatsappSignature (as
     * WhatsappWebhook::routes() does). 400 for a body that is not a JSON
     * object, otherwise the events are dispatched and the answer is 200. An
     * exception from a listener is not caught, so the answer is 500 and Meta
     * retries the notification.
     */
    public function receive(Request $request, Dispatcher $events): Response
    {
        try {
            $webhook = WhatsappWebhook::parse((string) $request->getContent());
        } catch (WhatsappWebhookException $e) {
            return VerifyWhatsappSignature::refuse($e);
        }

        $events->dispatch(new WhatsappWebhookReceived($webhook));

        foreach ($webhook->messages() as $message) {
            $events->dispatch(new WhatsappMessageReceived($message));
        }

        foreach ($webhook->statuses() as $status) {
            $events->dispatch(new WhatsappStatusUpdated($status));
        }

        return new Response('', 200);
    }
}
