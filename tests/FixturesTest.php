<?php

namespace OzkanOzcan\LaravelWhatsapp\Tests;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Orchestra\Testbench\TestCase;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappApiException;
use OzkanOzcan\LaravelWhatsapp\Exceptions\WhatsappChannelException;
use OzkanOzcan\LaravelWhatsapp\WhatsappBot;
use OzkanOzcan\LaravelWhatsapp\WhatsappChannel;
use OzkanOzcan\LaravelWhatsapp\WhatsappMessage;
use OzkanOzcan\LaravelWhatsapp\WhatsappServiceProvider;

/** Driven by fixtures/whatsapp.json, the same file the Rust sibling crate runs. */
class FixturesTest extends TestCase
{
    private const HOST = 'https://graph.facebook.com';

    protected function getPackageProviders($app): array
    {
        return [WhatsappServiceProvider::class];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../fixtures/whatsapp.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    private function cases(string $section): array
    {
        $fixture = $this->fixture();

        $this->assertIsArray($fixture[$section]);
        $this->assertNotEmpty($fixture[$section]);

        return $fixture[$section];
    }

    private function bot(string $token = 'dummy_token_abc', string $phoneId = '1234567890', int $retryTimes = 0, ?string $apiUrl = null): WhatsappBot
    {
        $config = [
            'access_token'    => $token,
            'phone_number_id' => $phoneId,
            'retry'           => ['times' => $retryTimes, 'sleep_ms' => 0],
        ];

        if ($apiUrl !== null) {
            $config['api_url'] = $apiUrl;
        }

        return new WhatsappBot($config);
    }

    private function messageFrom(array $ops): WhatsappMessage
    {
        $message = WhatsappMessage::create();

        foreach ($ops as $op) {
            $message = match ($op['op']) {
                'create'   => WhatsappMessage::create($op['text']),
                'text'     => $message->text($op['text']),
                'content'  => $message->content($op['text']),
                'to'       => $message->to($op['value']),
                'preview'  => $message->preview($op['value']),
                'template' => $message->template($op['name'], $op['language'], $op['components']),
            };
        }

        return $message;
    }

    private function callBot(WhatsappBot $bot, string $name, array $args): array
    {
        $to      = $args['to'] ?? '+905551234567';
        $url     = $args['url'] ?? 'https://example.com/a';
        $caption = $args['caption'] ?? '';

        return match ($name) {
            'send_message'  => $bot->sendMessage($to, isset($args['message']) ? $this->messageFrom($args['message']) : ($args['text'] ?? 'Hello')),
            'send_template' => $bot->sendTemplate($to, $args['name'], $args['language'], $args['components'] ?? []),
            'send_image'    => $bot->sendImage($to, $url, $caption),
            'send_document' => $bot->sendDocument($to, $url, $caption, $args['filename'] ?? ''),
            'send_audio'    => $bot->sendAudio($to, $url),
            'send_video'    => $bot->sendVideo($to, $url, $caption),
            'request'       => $bot->request('GET', self::HOST . '/v27.0/x'),
        };
    }

    /** A fresh HTTP factory per case, so stubs and the request log never leak between cases. */
    private function fakeHttp(mixed $response): void
    {
        Http::swap(new HttpFactory());
        Http::fake(['*' => $response]);
    }

    /** @param list<array{status: int, body: mixed}> $responses */
    private function fakeSequence(array $responses): void
    {
        $sequence = Http::sequence();

        foreach ($responses as $response) {
            $sequence->push($response['body'] ?? '', $response['status']);
        }

        $this->fakeHttp($sequence);
    }

    private function accepted(): array
    {
        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.abc123']]];
    }

    public function test_request_urls_follow_the_fixture(): void
    {
        $this->assertSame($this->fixture()['default_api_url'], config('whatsapp.api_url'));

        foreach ($this->cases('urls') as $case) {
            $this->fakeHttp(Http::response($this->accepted(), 200));

            $this->bot('t', $case['phone_number_id'], 0, $case['api_url'])->sendMessage('+905551234567', 'Hi');

            Http::assertSent(fn (Request $request) => $request->url() === $case['expected_url'] && $request->method() === 'POST');
        }
    }

    public function test_payloads_follow_the_fixture(): void
    {
        $authorization = $this->fixture()['authorization'];

        foreach ($this->cases('payloads') as $case) {
            $this->fakeHttp(Http::response($this->accepted(), 200));

            $result = $this->callBot($this->bot($authorization['access_token']), $case['call'], $case['args']);

            $this->assertSame($this->accepted(), $result, $case['id']);

            Http::assertSentCount(1);
            Http::assertSent(function (Request $request) use ($case, $authorization) {
                $this->assertSame('POST', $request->method(), $case['id']);
                $this->assertSame(self::HOST . '/v27.0/1234567890/messages', $request->url(), $case['id']);
                $this->assertSame([$authorization['expected_header']], $request->header('Authorization'), $case['id']);
                $this->assertEquals($case['expected_body'], $request->data(), $case['id']);

                return true;
            });
        }
    }

    public function test_message_payloads_follow_the_fixture(): void
    {
        foreach ($this->cases('messages') as $case) {
            $message = $this->messageFrom($case['ops']);

            $this->assertEquals($case['expected_payload'], $message->toArray(), $case['id']);
            $this->assertSame($case['is_template'], $message->isTemplate(), $case['id']);
            $this->assertSame($case['to'], $message->getTo(), $case['id']);
        }
    }

    public function test_recipients_follow_the_fixture(): void
    {
        foreach ($this->cases('recipients') as $case) {
            config(['whatsapp.to' => $case['config_to']]);

            $message = WhatsappMessage::create('Hi');

            if ($case['message_to'] !== null) {
                $message->to($case['message_to']);
            }

            $notifiable = new class ($case['route']) {
                public function __construct(private readonly ?string $route) {}

                public function routeNotificationFor(string $channel, $notification = null): ?string
                {
                    return $this->route;
                }
            };
            $notification = new class ($message) {
                public function __construct(private readonly WhatsappMessage $message) {}

                public function toWhatsapp($notifiable): WhatsappMessage
                {
                    return $this->message;
                }
            };

            $bot = Mockery::mock(WhatsappBot::class);

            if (isset($case['expected']['to'])) {
                $bot->shouldReceive('sendMessage')->once()->with($case['expected']['to'], $message)->andReturn(['ok' => true]);

                $this->assertSame(['ok' => true], (new WhatsappChannel($bot))->send($notifiable, $notification), $case['id']);

                continue;
            }

            $this->assertSame('missing_recipient', $case['expected']['error']);
            $bot->shouldNotReceive('sendMessage');

            try {
                (new WhatsappChannel($bot))->send($notifiable, $notification);
                $this->fail("{$case['id']}: expected an exception");
            } catch (WhatsappChannelException $e) {
                $this->assertStringContainsString('recipient phone number', $e->getMessage(), $case['id']);
            }
        }
    }

    public function test_error_helpers_follow_the_fixture(): void
    {
        foreach ($this->cases('error_helpers') as $case) {
            $error = new WhatsappApiException('boom', $case['code'], null, null, $case['http_status']);

            $actual = [
                'is_rate_limit'                   => $error->isRateLimit(),
                'is_invalid_token'                => $error->isInvalidToken(),
                'is_invalid_phone_number'         => $error->isInvalidPhoneNumber(),
                'is_phone_number_not_on_whatsapp' => $error->isPhoneNumberNotOnWhatsapp(),
                'is_recipient_not_allowed'        => $error->isRecipientNotAllowed(),
                'is_outside_message_window'       => $error->isOutsideMessageWindow(),
            ];

            $this->assertSame($case['expected'], $actual, $case['id']);
            $this->assertSame($case['message'], $error->getMessage(), $case['id']);
        }
    }

    public function test_responses_and_retries_follow_the_fixture(): void
    {
        foreach ($this->cases('responses') as $case) {
            $this->fakeSequence($case['responses']);

            $bot      = $this->bot('dummy_token_abc', '1234567890', $case['retry_times']);
            $expected = $case['expected'];

            try {
                $result = $bot->sendMessage('+905551234567', 'Hello');

                $this->assertSame('ok', $expected['result'], $case['id']);
                $this->assertSame($expected['body'], $result, $case['id']);
            } catch (WhatsappApiException $e) {
                $this->assertSame('api_error', $expected['result'], $case['id']);
                $this->assertSame($expected['code'], $e->getWhatsappErrorCode(), $case['id']);
                $this->assertSame($expected['http_status'], $e->getHttpStatus(), $case['id']);
                $this->assertSame($expected['sub_code'], $e->getWhatsappErrorSubCode(), $case['id']);
                $this->assertSame($expected['description'], $e->getWhatsappDescription(), $case['id']);
            }

            Http::assertSentCount($case['expected_requests']);
        }
    }

    public function test_tokens_are_redacted_as_the_fixture_says(): void
    {
        foreach ($this->cases('redaction') as $case) {
            $this->fakeHttp(Http::response($case['body'], $case['status']));

            try {
                $this->bot($case['access_token'])->sendMessage('+905551234567', 'Hi');
                $this->fail("{$case['id']}: expected an exception");
            } catch (WhatsappApiException $e) {
                $this->assertSame($case['expected_description'], $e->getWhatsappDescription(), $case['id']);
                $this->assertStringNotContainsString($case['access_token'], $e->getMessage(), $case['id']);
            }
        }
    }

    public function test_credentials_are_checked_as_the_fixture_says(): void
    {
        foreach ($this->cases('credentials') as $case) {
            $this->fakeHttp(Http::response($this->accepted(), 200));

            try {
                $this->callBot(
                    $this->bot($case['access_token'], $case['phone_number_id']),
                    $case['call'],
                    ['url' => 'https://example.com/a', 'name' => 'n', 'language' => 'en']
                );
                $this->fail("{$case['id']}: expected an exception");
            } catch (WhatsappChannelException $e) {
                $this->assertStringContainsString($case['message_contains'], $e->getMessage(), $case['id']);
                // missing_token and missing_phone_number_id read differently; the env name tells them apart.
                $this->assertSame(
                    $case['expected_error'] === 'missing_token',
                    str_contains($e->getMessage(), 'WHATSAPP_ACCESS_TOKEN'),
                    $case['id']
                );
            }

            Http::assertSentCount($case['expected_requests']);
        }
    }

    public function test_raw_requests_follow_the_fixture(): void
    {
        foreach ($this->cases('raw_requests') as $case) {
            $this->fakeHttp(Http::response($this->accepted(), 200));

            $result = $this->bot()->request($case['method'], self::HOST . $case['path'], $case['payload']);

            $this->assertSame($this->accepted(), $result, $case['id']);

            Http::assertSent(function (Request $request) use ($case) {
                $expected = $case['expected'];

                $this->assertSame($expected['method'], $request->method(), $case['id']);
                $this->assertSame($case['path'], parse_url($request->url(), PHP_URL_PATH), $case['id']);
                $this->assertSame([$expected['authorization']], $request->header('Authorization'), $case['id']);

                if (isset($expected['query'])) {
                    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                    $this->assertEquals($expected['query'], $query, $case['id']);
                }

                if (isset($expected['body'])) {
                    $this->assertEquals($expected['body'], $request->data(), $case['id']);
                }

                return true;
            });
        }
    }
}
