<?php

namespace OzkanOzcan\LaravelWhatsapp\Tests;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappMessageReceived;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappStatusUpdated;
use OzkanOzcan\LaravelWhatsapp\Events\WhatsappWebhookReceived;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappApiException;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappChannelException;
use OzkanOzcan\LaravelWhatsapp\WhatsappBot;
use OzkanOzcan\LaravelWhatsapp\WhatsappFacade;
use OzkanOzcan\LaravelWhatsapp\WhatsappServiceProvider;
use OzkanOzcan\LaravelWhatsapp\WhatsappWebhook;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The routes registered by WhatsappWebhook::routes(), the events they
 * dispatch, and markAsRead(). No request leaves the process.
 */
class WhatsappWebhookRouteTest extends TestCase
{
    private const VERIFY_TOKEN = 'my-verify-token';

    private const APP_SECRET = 'test-app-secret';

    private const URI = '/whatsapp/webhook';

    protected function getPackageProviders($app): array
    {
        return [WhatsappServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('whatsapp.phone_number_id', '106540352242922');
        $app['config']->set('whatsapp.access_token', 'test_access_token');
        $app['config']->set('whatsapp.retry.times', 0);
        $app['config']->set('whatsapp.webhook.verify_token', self::VERIFY_TOKEN);
        $app['config']->set('whatsapp.webhook.app_secret', self::APP_SECRET);
    }

    protected function defineRoutes($router): void
    {
        WhatsappWebhook::routes();

        // As in routes/web.php, where Laravel's CSRF check is active.
        Route::middleware('web')->group(fn () => WhatsappWebhook::routes('web/whatsapp'));
    }

    private function postRaw(string $body, ?string $signature, string $uri = self::URI): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json'];

        if ($signature !== null) {
            $server['HTTP_X_HUB_SIGNATURE_256'] = $signature;
        }

        return $this->call('POST', $uri, [], [], [], $server, $body);
    }

    private function postSigned(string $body, string $uri = self::URI): TestResponse
    {
        return $this->postRaw($body, WhatsappWebhook::sign($body, self::APP_SECRET), $uri);
    }

    // ---------------------------------------------------------------- setup

    public function test_config_reads_the_secrets_from_env_keys(): void
    {
        $config = (string) file_get_contents(__DIR__ . '/../config/whatsapp.php');

        $this->assertStringContainsString("env('WHATSAPP_VERIFY_TOKEN', '')", $config);
        $this->assertStringContainsString("env('WHATSAPP_APP_SECRET', '')", $config);
        $this->assertSame(WhatsappWebhook::DEFAULT_MAX_BYTES, (int) config('whatsapp.webhook.max_bytes'));
    }

    // ---------------------------------------------------------------- GET

    public function test_handshake_echoes_the_challenge_as_plain_text(): void
    {
        $response = $this->get(
            self::URI . '?hub.mode=subscribe&hub.challenge=1158201444&hub.verify_token=' . self::VERIFY_TOKEN
        );

        $response->assertStatus(200);
        $this->assertSame('1158201444', $response->getContent());
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function refusedHandshakes(): array
    {
        return [
            'wrong token'       => ['?hub.mode=subscribe&hub.challenge=1&hub.verify_token=wrong', 403],
            'no token'          => ['?hub.mode=subscribe&hub.challenge=1', 403],
            'no query'          => ['', 400],
            'wrong mode'        => ['?hub.mode=unsubscribe&hub.challenge=1&hub.verify_token=' . self::VERIFY_TOKEN, 400],
            'missing challenge' => ['?hub.mode=subscribe&hub.verify_token=' . self::VERIFY_TOKEN, 400],
        ];
    }

    #[DataProvider('refusedHandshakes')]
    public function test_handshake_is_refused(string $query, int $status): void
    {
        $response = $this->get(self::URI . $query);

        $response->assertStatus($status);
        $this->assertStringNotContainsString(self::VERIFY_TOKEN, (string) $response->getContent());
    }

    public function test_handshake_is_refused_while_the_verify_token_is_not_configured(): void
    {
        config(['whatsapp.webhook.verify_token' => '']);

        $this->get(self::URI . '?hub.mode=subscribe&hub.challenge=1&hub.verify_token=')->assertStatus(500);
        $this->get(self::URI . '?hub.mode=subscribe&hub.challenge=1')->assertStatus(500);
    }

    // ---------------------------------------------------------------- POST

    public function test_signed_text_message_dispatches_the_events(): void
    {
        Event::fake();

        $this->postSigned(WhatsappWebhookTest::fixture('text'))->assertStatus(200);

        Event::assertDispatchedTimes(WhatsappWebhookReceived::class, 1);
        Event::assertDispatchedTimes(WhatsappMessageReceived::class, 1);
        Event::assertNotDispatched(WhatsappStatusUpdated::class);

        Event::assertDispatched(
            WhatsappWebhookReceived::class,
            fn (WhatsappWebhookReceived $e) => $e->webhook->object === 'whatsapp_business_account'
        );
        Event::assertDispatched(
            WhatsappMessageReceived::class,
            fn (WhatsappMessageReceived $e) => $e->message->from === '16315551181'
                && $e->message->content() === 'this is a text message'
                && $e->message->contactName === 'Sheena Nelson'
                && $e->message->phoneNumberId === '106540352242922'
        );
    }

    public function test_signed_failed_status_dispatches_the_status_event(): void
    {
        Event::fake();

        $this->postSigned(WhatsappWebhookTest::fixture('status_failed'))->assertStatus(200);

        Event::assertDispatchedTimes(WhatsappWebhookReceived::class, 1);
        Event::assertNotDispatched(WhatsappMessageReceived::class);
        Event::assertDispatched(
            WhatsappStatusUpdated::class,
            fn (WhatsappStatusUpdated $e) => $e->status->id === 'wamid.fail1'
                && $e->status->isFailed()
                && $e->status->exception()?->isOutsideMessageWindow() === true
        );
    }

    public function test_mixed_notification_dispatches_one_event_per_message_and_status(): void
    {
        Event::fake();

        $this->postSigned(WhatsappWebhookTest::fixture('mixed'))->assertStatus(200);

        Event::assertDispatchedTimes(WhatsappWebhookReceived::class, 1);
        Event::assertDispatchedTimes(WhatsappMessageReceived::class, 3);
        Event::assertDispatchedTimes(WhatsappStatusUpdated::class, 3);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fixtureNames(): array
    {
        $names = array_map(
            fn (string $path) => basename($path, '.json'),
            glob(__DIR__ . '/../fixtures/webhooks/*.json') ?: []
        );

        return array_combine($names, array_map(fn (string $name) => [$name], $names));
    }

    #[DataProvider('fixtureNames')]
    public function test_every_signed_fixture_is_acknowledged(string $name): void
    {
        Event::fake();

        $this->postSigned(WhatsappWebhookTest::fixture($name))->assertStatus(200);

        Event::assertDispatchedTimes(WhatsappWebhookReceived::class, 1);
    }

    public function test_listeners_receive_the_events(): void
    {
        $seen = [];

        Event::listen(function (WhatsappMessageReceived $event) use (&$seen) {
            $seen[] = $event->message->id;
        });
        Event::listen(function (WhatsappStatusUpdated $event) use (&$seen) {
            $seen[] = $event->status->id;
        });

        $this->postSigned(WhatsappWebhookTest::fixture('mixed'))->assertStatus(200);

        $this->assertSame(
            ['wamid.mix1', 'wamid.mix2', 'wamid.mix3', 'wamid.mixs1', 'wamid.mixs2', 'wamid.mixs3'],
            $seen
        );
    }

    public function test_listener_failure_answers_500_so_meta_retries(): void
    {
        Event::listen(function (WhatsappMessageReceived $event) {
            throw new \RuntimeException('database down');
        });

        $this->postSigned(WhatsappWebhookTest::fixture('text'))->assertStatus(500);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function badSignatures(): array
    {
        $body = WhatsappWebhookTest::fixture('text');
        $good = WhatsappWebhook::sign($body, self::APP_SECRET);

        return [
            'missing header'   => [null],
            'another secret'   => [WhatsappWebhook::sign($body, 'wrong')],
            'sha1 prefix'      => ['sha1=' . substr($good, 7)],
            'not hexadecimal'  => ['sha256=not-hex'],
            'for another body' => [WhatsappWebhook::sign($body . ' ', self::APP_SECRET)],
        ];
    }

    #[DataProvider('badSignatures')]
    public function test_bad_or_missing_signature_answers_401_and_dispatches_nothing(?string $signature): void
    {
        Event::fake();

        $response = $this->postRaw(WhatsappWebhookTest::fixture('text'), $signature);

        $response->assertStatus(401);
        $this->assertStringNotContainsString(self::APP_SECRET, (string) $response->getContent());
        Event::assertNotDispatched(WhatsappWebhookReceived::class);
        Event::assertNotDispatched(WhatsappMessageReceived::class);
    }

    public function test_missing_app_secret_refuses_even_a_request_signed_with_an_empty_key(): void
    {
        config(['whatsapp.webhook.app_secret' => '']);
        Event::fake();

        $body = WhatsappWebhookTest::fixture('text');

        $this->postRaw($body, WhatsappWebhook::sign($body, ''))->assertStatus(500);
        $this->postRaw($body, null)->assertStatus(500);
        Event::assertNotDispatched(WhatsappWebhookReceived::class);
    }

    public function test_signed_body_that_is_not_a_json_object_answers_400(): void
    {
        Event::fake();

        $this->postSigned('not json')->assertStatus(400);
        $this->postSigned('[]')->assertStatus(400);
        $this->postSigned('')->assertStatus(400);
        Event::assertNotDispatched(WhatsappWebhookReceived::class);
    }

    public function test_unsigned_bad_json_is_refused_by_the_signature_first(): void
    {
        $this->postRaw('not json', null)->assertStatus(401);
    }

    public function test_body_above_the_limit_answers_413(): void
    {
        $body = WhatsappWebhookTest::fixture('text');

        config(['whatsapp.webhook.max_bytes' => strlen($body) - 1]);
        $this->postSigned($body)->assertStatus(413);

        config(['whatsapp.webhook.max_bytes' => strlen($body)]);
        $this->postSigned($body)->assertStatus(200);
    }

    public function test_post_route_skips_csrf_in_the_web_group_but_not_the_signature(): void
    {
        Event::fake();

        $body = WhatsappWebhookTest::fixture('text');

        $this->postSigned($body, '/web/whatsapp')->assertStatus(200);
        $this->postRaw($body, null, '/web/whatsapp')->assertStatus(401);
        Event::assertDispatchedTimes(WhatsappMessageReceived::class, 1);
    }

    public function test_refusals_are_logged_without_secrets_or_bodies_when_logging_is_on(): void
    {
        config(['whatsapp.logging' => true]);
        Log::spy();

        $this->postRaw(WhatsappWebhookTest::fixture('text'), 'sha256=00')->assertStatus(401);

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('[LaravelWhatsapp] Webhook request refused', ['reason' => 'invalid_signature']);
    }

    // ---------------------------------------------------------------- markAsRead

    public function test_mark_as_read_posts_the_read_status(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['success' => true])]);

        $result = WhatsappFacade::markAsRead(' wamid.HBgLMTYzMTU1NTExODE= ');

        $this->assertSame(['success' => true], $result);

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://graph.facebook.com/v27.0/106540352242922/messages'
                && $request->hasHeader('Authorization', 'Bearer test_access_token')
                && $request->data() === [
                    'messaging_product' => 'whatsapp',
                    'status'            => 'read',
                    'message_id'        => 'wamid.HBgLMTYzMTU1NTExODE=',
                ];
        });
    }

    public function test_mark_as_read_requires_a_message_id(): void
    {
        Http::fake();

        try {
            $this->app->make(WhatsappBot::class)->markAsRead('   ');
            $this->fail('A blank message id was accepted.');
        } catch (WhatsappChannelException $e) {
            $this->assertStringContainsString('message id', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_mark_as_read_surfaces_meta_errors(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response([
            'error' => ['message' => '(#131009) Parameter value is not valid', 'code' => 131009],
        ], 400)]);

        $this->expectException(WhatsappApiException::class);

        $this->app->make(WhatsappBot::class)->markAsRead('wamid.unknown');
    }
}
