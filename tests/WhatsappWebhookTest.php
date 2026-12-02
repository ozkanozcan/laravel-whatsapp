<?php

namespace OzkanOzcan\LaravelWhatsapp\Tests;

use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappWebhookException;
use OzkanOzcan\LaravelWhatsapp\Webhook\InboundMessage;
use OzkanOzcan\LaravelWhatsapp\Webhook\Status;
use OzkanOzcan\LaravelWhatsapp\Webhook\StatusUpdate;
use OzkanOzcan\LaravelWhatsapp\Webhook\WebhookNotification;
use OzkanOzcan\LaravelWhatsapp\WhatsappWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verification and parsing, without the framework. The notification bodies in
 * fixtures/webhooks are shared with the Rust crate.
 */
class WhatsappWebhookTest extends TestCase
{
    private const VERIFY_TOKEN = 'my-verify-token';

    private const APP_SECRET = 'test-app-secret';

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/webhooks/' . $name . '.json');
    }

    private function inbound(string $fixture): InboundMessage
    {
        $messages = WhatsappWebhook::parse(self::fixture($fixture))->messages();

        $this->assertCount(1, $messages);

        return $messages[0];
    }

    private function update(string $fixture): StatusUpdate
    {
        $statuses = WhatsappWebhook::parse(self::fixture($fixture))->statuses();

        $this->assertCount(1, $statuses);

        return $statuses[0];
    }

    // ---------------------------------------------------------------- handshake

    public function test_challenge_is_returned_for_the_right_token(): void
    {
        $query = ['hub.mode' => 'subscribe', 'hub.verify_token' => self::VERIFY_TOKEN, 'hub.challenge' => '1158201444'];

        $this->assertSame('1158201444', WhatsappWebhook::verifyChallenge($query, self::VERIFY_TOKEN));
    }

    public function test_challenge_accepts_php_underscore_query_keys(): void
    {
        $query = ['hub_mode' => 'subscribe', 'hub_verify_token' => self::VERIFY_TOKEN, 'hub_challenge' => 'abc'];

        $this->assertSame('abc', WhatsappWebhook::verifyChallenge($query, self::VERIFY_TOKEN));
    }

    /**
     * @return array<string, array{array<mixed>, string, string, int}>
     */
    public static function refusedChallenges(): array
    {
        $ok = ['hub.mode' => 'subscribe', 'hub.verify_token' => self::VERIFY_TOKEN, 'hub.challenge' => '42'];

        return [
            'wrong token'             => [['hub.verify_token' => 'nope'] + $ok, self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_TOKEN, 403],
            'missing token'           => [array_diff_key($ok, ['hub.verify_token' => 1]), self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_TOKEN, 403],
            'token prefix'            => [['hub.verify_token' => 'my-verify'] + $ok, self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_TOKEN, 403],
            'token as array'          => [['hub.verify_token' => [self::VERIFY_TOKEN]] + $ok, self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_TOKEN, 403],
            'wrong mode'              => [['hub.mode' => 'unsubscribe'] + $ok, self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_REQUEST, 400],
            'missing mode'            => [array_diff_key($ok, ['hub.mode' => 1]), self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_REQUEST, 400],
            'missing challenge'       => [array_diff_key($ok, ['hub.challenge' => 1]), self::VERIFY_TOKEN, WhatsappWebhookException::INVALID_VERIFY_REQUEST, 400],
            'empty configured token'  => [['hub.verify_token' => ''] + $ok, '', WhatsappWebhookException::MISSING_VERIFY_TOKEN, 500],
            'empty query, empty conf' => [[], '', WhatsappWebhookException::MISSING_VERIFY_TOKEN, 500],
        ];
    }

    /**
     * @param  array<mixed>  $query
     */
    #[DataProvider('refusedChallenges')]
    public function test_challenge_is_refused(array $query, string $token, string $reason, int $status): void
    {
        try {
            WhatsappWebhook::verifyChallenge($query, $token);
            $this->fail('The handshake was accepted.');
        } catch (WhatsappWebhookException $e) {
            $this->assertSame($reason, $e->getReason());
            $this->assertSame($status, $e->getStatusCode());
            $this->assertStringNotContainsString(self::VERIFY_TOKEN, $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- signature

    public function test_sign_matches_a_known_hmac(): void
    {
        // HMAC-SHA256("The quick brown fox jumps over the lazy dog", key "key")
        $this->assertSame(
            'sha256=f7bc83f430538424b13298e6aa6fb143ef4d59a14946175997479dbc2d1a3cd8',
            WhatsappWebhook::sign('The quick brown fox jumps over the lazy dog', 'key')
        );
    }

    public function test_valid_signature_passes(): void
    {
        $body = self::fixture('text');

        WhatsappWebhook::verifySignature($body, WhatsappWebhook::sign($body, self::APP_SECRET), self::APP_SECRET);
        // Trailing whitespace and an upper-case digest are tolerated.
        WhatsappWebhook::verifySignature(
            $body,
            'sha256=' . strtoupper(hash_hmac('sha256', $body, self::APP_SECRET)) . ' ',
            self::APP_SECRET
        );

        $this->addToAssertionCount(2);
    }

    /**
     * @return array<string, array{string, string|null, string, string, int}>
     */
    public static function refusedSignatures(): array
    {
        $body = '{"object":"whatsapp_business_account","entry":[]}';
        $good = WhatsappWebhook::sign($body, self::APP_SECRET);

        return [
            'missing header'      => [$body, null, self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'blank header'        => [$body, '  ', self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'signed with another' => [$body, WhatsappWebhook::sign($body, 'wrong'), self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'sha1 prefix'         => [$body, 'sha1=' . substr($good, 7), self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'no prefix'           => [$body, substr($good, 7), self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'not hexadecimal'     => [$body, 'sha256=zz' . substr($good, 9), self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'empty digest'        => [$body, 'sha256=', self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'truncated digest'    => [$body, substr($good, 0, -2), self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'body changed'        => [$body . ' ', $good, self::APP_SECRET, WhatsappWebhookException::INVALID_SIGNATURE, 401],
            'no app secret'       => [$body, WhatsappWebhook::sign($body, ''), '', WhatsappWebhookException::MISSING_APP_SECRET, 500],
        ];
    }

    #[DataProvider('refusedSignatures')]
    public function test_signature_is_refused(string $body, ?string $header, string $secret, string $reason, int $status): void
    {
        try {
            WhatsappWebhook::verifySignature($body, $header, $secret);
            $this->fail('The signature was accepted.');
        } catch (WhatsappWebhookException $e) {
            $this->assertSame($reason, $e->getReason());
            $this->assertSame($status, $e->getStatusCode());
            $this->assertStringNotContainsString(self::APP_SECRET, $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- messages

    public function test_text_message(): void
    {
        $webhook = WhatsappWebhook::parse(self::fixture('text'));

        $this->assertSame('whatsapp_business_account', $webhook->object);
        $this->assertCount(1, $webhook->entries);
        $this->assertSame('102290129340398', $webhook->entries[0]->id);
        $this->assertSame('messages', $webhook->entries[0]->changes[0]->field);

        $value = $webhook->entries[0]->changes[0]->value;
        $this->assertSame('whatsapp', $value->messagingProduct);
        $this->assertSame('15550783881', $value->metadata->displayPhoneNumber);
        $this->assertSame('106540352242922', $value->metadata->phoneNumberId);
        $this->assertSame('16315551181', $value->contacts[0]->waId);
        $this->assertSame('Sheena Nelson', $value->contacts[0]->name);
        $this->assertSame([], $value->statuses);
        $this->assertSame([], $value->errors);

        $m = $this->inbound('text');
        $this->assertSame('wamid.HBgLMTYzMTU1NTExODEVAgASGBQzQTRBNUQ4RTI5MDEyQjM3QjQxRQA=', $m->id);
        $this->assertSame('16315551181', $m->from);
        $this->assertSame('1504902988', $m->timestamp);
        $this->assertSame('2017-09-08T20:36:28+00:00', $m->time()?->format(DATE_ATOM));
        $this->assertSame('text', $m->type);
        $this->assertSame('this is a text message', $m->text);
        $this->assertSame('this is a text message', $m->content());
        $this->assertNull($m->media());
        $this->assertNull($m->context);
        $this->assertSame('106540352242922', $m->phoneNumberId);
        $this->assertSame('15550783881', $m->displayPhoneNumber);
        $this->assertSame('Sheena Nelson', $m->contactName);
        $this->assertSame('text', $m->raw['type']);
    }

    public function test_image_message(): void
    {
        $m = $this->inbound('image');

        $this->assertSame('image', $m->type);
        $this->assertNull($m->text);
        $this->assertSame('1003383421387256', $m->image?->id);
        $this->assertSame('image/jpeg', $m->image->mimeType);
        $this->assertSame('Rje7f0b7Zl3Q1k9s2mNpXw0aUq8Ctv5dH6yEoI4gB2c=', $m->image->sha256);
        $this->assertSame('Look at this', $m->image->caption);
        $this->assertSame('Look at this', $m->content());
        $this->assertSame($m->image, $m->media());
    }

    public function test_document_message(): void
    {
        $m = $this->inbound('document');

        $this->assertSame('document', $m->type);
        $this->assertSame('doc-media-1', $m->document?->id);
        $this->assertSame('application/pdf', $m->document->mimeType);
        $this->assertSame('invoice.pdf', $m->document->filename);
        $this->assertSame('Invoice', $m->content());
        $this->assertSame($m->document, $m->media());
    }

    public function test_audio_message(): void
    {
        $m = $this->inbound('audio');

        $this->assertSame('audio', $m->type);
        $this->assertSame('aud-media-1', $m->audio?->id);
        $this->assertSame('audio/ogg; codecs=opus', $m->audio->mimeType);
        $this->assertTrue($m->audio->voice);
        $this->assertSame('', $m->content());
        $this->assertSame($m->audio, $m->media());
    }

    public function test_video_message(): void
    {
        $m = $this->inbound('video');

        $this->assertSame('video', $m->type);
        $this->assertSame('vid-media-1', $m->video?->id);
        $this->assertSame('video/mp4', $m->video->mimeType);
        $this->assertSame('Clip', $m->content());
        $this->assertSame($m->video, $m->media());
    }

    public function test_sticker_message(): void
    {
        $m = $this->inbound('sticker');

        $this->assertSame('sticker', $m->type);
        $this->assertSame('stk-media-1', $m->sticker?->id);
        $this->assertSame('image/webp', $m->sticker->mimeType);
        $this->assertFalse($m->sticker->animated);
        $this->assertSame('', $m->content());
        $this->assertSame($m->sticker, $m->media());
    }

    public function test_location_message(): void
    {
        $m = $this->inbound('location');

        $this->assertSame('location', $m->type);
        $this->assertSame(41.0082, $m->location?->latitude);
        $this->assertSame(28.9784, $m->location->longitude);
        $this->assertSame('Istanbul', $m->location->name);
        $this->assertSame('Fatih', $m->location->address);
        $this->assertSame('', $m->content());
        $this->assertNull($m->media());
    }

    public function test_template_button_message(): void
    {
        $m = $this->inbound('button');

        $this->assertSame('button', $m->type);
        $this->assertSame('Yes-Button-Payload', $m->button?->payload);
        $this->assertSame('Yes', $m->button->text);
        $this->assertSame('Yes', $m->content());
        $this->assertSame('wamid.orig', $m->context?->id);
        $this->assertSame('15550783881', $m->context->from);
        $this->assertFalse($m->context->forwarded);
    }

    public function test_interactive_button_reply(): void
    {
        $m = $this->inbound('interactive_button_reply');

        $this->assertSame('interactive', $m->type);
        $this->assertSame('button_reply', $m->interactive?->type);
        $this->assertNull($m->interactive->listReply);
        $this->assertSame($m->interactive->buttonReply, $m->interactive->reply());
        $this->assertSame($m->interactive->reply()?->title, $m->content());
        $this->assertNotSame('', $m->interactive->reply()->id);
        $this->assertNotSame('', $m->content());
    }

    public function test_interactive_list_reply(): void
    {
        $m = $this->inbound('interactive_list_reply');

        $this->assertSame('interactive', $m->type);
        $this->assertSame('list_reply', $m->interactive?->type);
        $this->assertNull($m->interactive->buttonReply);
        $this->assertSame('row-2', $m->interactive->listReply?->id);
        $this->assertSame('Express', $m->interactive->listReply->title);
        $this->assertSame('1-2 days', $m->interactive->listReply->description);
        $this->assertSame('Express', $m->content());
    }

    public function test_reaction_message(): void
    {
        $m = $this->inbound('reaction');

        $this->assertSame('reaction', $m->type);
        $this->assertSame('wamid.orig', $m->reaction?->messageId);
        $this->assertSame("\u{1F44D}", $m->reaction->emoji);
        $this->assertSame('', $m->content());
    }

    public function test_reply_context(): void
    {
        $m = $this->inbound('reply_context');

        $this->assertSame('Yes, please', $m->text);
        $this->assertSame('wamid.orig', $m->context?->id);
        $this->assertSame('15550783881', $m->context->from);
        $this->assertTrue($m->context->forwarded);
        $this->assertTrue($m->context->frequentlyForwarded);
    }

    public function test_unsupported_message_carries_its_errors(): void
    {
        $m = $this->inbound('unsupported');

        $this->assertSame('unsupported', $m->type);
        $this->assertSame('', $m->content());
        $this->assertCount(1, $m->errors);
        $this->assertSame(131051, $m->errors[0]->code);
        $this->assertSame('Message type is not currently supported', $m->errors[0]->title);
        $this->assertSame('Unsupported message type', $m->errors[0]->details);
    }

    // ---------------------------------------------------------------- statuses

    public function test_sent_status(): void
    {
        $s = $this->update('status_sent');

        $this->assertSame('wamid.sent1', $s->id);
        $this->assertSame(Status::SENT, $s->status);
        $this->assertTrue($s->isSent());
        $this->assertFalse($s->isFailed());
        $this->assertSame('16315551181', $s->recipientId);
        $this->assertSame('2017-09-08T20:36:28+00:00', $s->time()?->format(DATE_ATOM));
        $this->assertSame('conv-1', $s->conversation?->id);
        $this->assertSame('service', $s->conversation->originType);
        $this->assertSame('1504989388', $s->conversation->expirationTimestamp);
        $this->assertSame('2017-09-09T20:36:28+00:00', $s->conversation->expiresAt()?->format(DATE_ATOM));
        $this->assertTrue($s->pricing?->billable);
        $this->assertSame('CBP', $s->pricing->pricingModel);
        $this->assertSame('service', $s->pricing->category);
        $this->assertNull($s->error());
        $this->assertNull($s->exception());
        $this->assertSame('106540352242922', $s->phoneNumberId);
        $this->assertSame('15550783881', $s->displayPhoneNumber);
        $this->assertSame([], WhatsappWebhook::parse(self::fixture('status_sent'))->messages());
    }

    public function test_delivered_and_read_statuses(): void
    {
        $delivered = $this->update('status_delivered');
        $this->assertTrue($delivered->isDelivered());
        $this->assertFalse($delivered->pricing?->billable);
        $this->assertSame('free_customer_service', $delivered->pricing->type);
        $this->assertNull($delivered->conversation?->expiresAt());

        $read = $this->update('status_read');
        $this->assertTrue($read->isRead());
        $this->assertSame('wamid.read1', $read->id);
        $this->assertSame('conv-1', $read->conversation?->id);
        $this->assertSame([], $read->errors);

        // Meta does not always send conversation and pricing.
        $bare = WhatsappWebhook::parse(self::fixture('mixed'))->statuses()[1];
        $this->assertTrue($bare->isRead());
        $this->assertNull($bare->conversation);
        $this->assertNull($bare->pricing);
    }

    public function test_failed_status_exposes_the_meta_error(): void
    {
        $s = $this->update('status_failed');

        $this->assertTrue($s->isFailed());
        $this->assertSame(131047, $s->error()?->code);
        $this->assertSame('Re-engagement message', $s->error()->title);
        $this->assertSame('Re-engagement message', $s->error()->description());
        $this->assertStringContainsString('24 hours', $s->error()->details);
        $this->assertStringContainsString('error-codes', $s->error()->href);

        $e = $s->exception();
        $this->assertNotNull($e);
        $this->assertSame(131047, $e->getWhatsappErrorCode());
        $this->assertTrue($e->isOutsideMessageWindow());
    }

    public function test_failed_status_description_falls_back_to_details(): void
    {
        $s = $this->update('status_failed_131026');

        $this->assertSame('', $s->error()?->message);
        $this->assertSame('Message undeliverable', $s->error()->description());
        $this->assertTrue($s->exception()?->isPhoneNumberNotOnWhatsapp());
    }

    // ---------------------------------------------------------------- parsing

    public function test_mixed_notification_is_flattened_in_order(): void
    {
        $webhook = WhatsappWebhook::parse(self::fixture('mixed'));

        $this->assertCount(2, $webhook->entries);
        $this->assertCount(2, $webhook->entries[0]->changes);

        $messages = $webhook->messages();
        $this->assertSame(['wamid.mix1', 'wamid.mix2', 'wamid.mix3'], array_column($messages, 'id'));
        $this->assertSame(['Sheena Nelson', '', 'Ada Lovelace'], array_column($messages, 'contactName'));
        $this->assertSame(
            ['106540352242922', '106540352242922', '209876543210987'],
            array_column($messages, 'phoneNumberId')
        );
        $this->assertSame('hello from London', $messages[2]->content());

        $statuses = $webhook->statuses();
        $this->assertSame(['wamid.mixs1', 'wamid.mixs2', 'wamid.mixs3'], array_column($statuses, 'id'));
        $this->assertSame(['delivered', 'read', 'sent'], array_column($statuses, 'status'));
    }

    public function test_empty_and_odd_objects_parse_to_empty_values(): void
    {
        $this->assertEquals(new WebhookNotification('', []), WhatsappWebhook::parse('{}'));

        $webhook = WhatsappWebhook::parse(
            ' {"object":7,"entry":[null,"x",{"id":1,"changes":[{"field":"messages","value":{"messages":[{"id":"a","text":"oops","location":[]}],"statuses":"none"}}]}]}'
        );

        $this->assertSame('7', $webhook->object);
        $this->assertCount(1, $webhook->entries);
        $this->assertSame('1', $webhook->entries[0]->id);

        $messages = $webhook->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('a', $messages[0]->id);
        $this->assertNull($messages[0]->text);
        $this->assertNull($messages[0]->time());
        $this->assertSame('', $messages[0]->phoneNumberId);
        $this->assertSame([], $webhook->statuses());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'empty'      => [''],
            'not json'   => ['not json'],
            'truncated'  => ['{"object":"whatsapp_business_account","entry":['],
            'json array' => ['[]'],
            'json null'  => ['null'],
            'json text'  => ['"whatsapp_business_account"'],
            'json int'   => ['42'],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_body_is_refused(string $body): void
    {
        try {
            WhatsappWebhook::parse($body);
            $this->fail('The body was accepted.');
        } catch (WhatsappWebhookException $e) {
            $this->assertSame(WhatsappWebhookException::INVALID_PAYLOAD, $e->getReason());
            $this->assertSame(400, $e->getStatusCode());
        }
    }
}
