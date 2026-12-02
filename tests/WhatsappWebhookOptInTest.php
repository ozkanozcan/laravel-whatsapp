<?php

namespace OzkanOzcan\LaravelWhatsapp\Tests;

use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use OzkanOzcan\LaravelWhatsapp\WhatsappServiceProvider;
use OzkanOzcan\LaravelWhatsapp\WhatsappWebhook;

/**
 * The service provider alone must not expose a webhook endpoint.
 */
class WhatsappWebhookOptInTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [WhatsappServiceProvider::class];
    }

    public function test_routes_are_not_registered_until_asked_for(): void
    {
        $this->assertFalse(Route::has('whatsapp.webhook.verify'));
        $this->assertFalse(Route::has('whatsapp.webhook.receive'));
        $this->get('/whatsapp/webhook')->assertStatus(404);
        $this->post('/whatsapp/webhook')->assertStatus(404);
    }

    public function test_routes_helper_registers_both_routes_at_a_custom_uri(): void
    {
        WhatsappWebhook::routes('hooks/meta', 'throttle:60,1');
        Route::getRoutes()->refreshNameLookups();

        $verify  = Route::getRoutes()->getByName('whatsapp.webhook.verify');
        $receive = Route::getRoutes()->getByName('whatsapp.webhook.receive');

        $this->assertSame(['GET', 'HEAD'], $verify?->methods());
        $this->assertSame('hooks/meta', $verify->uri());
        $this->assertSame(['throttle:60,1'], $verify->gatherMiddleware());

        $this->assertSame(['POST'], $receive?->methods());
        $this->assertSame('hooks/meta', $receive->uri());
        $this->assertContains('throttle:60,1', $receive->gatherMiddleware());
        $this->assertContains(
            \OzkanOzcan\LaravelWhatsapp\Http\Middleware\VerifyWhatsappSignature::class,
            $receive->gatherMiddleware()
        );

        // Unconfigured secrets refuse, they never accept.
        $this->get('/hooks/meta?hub.mode=subscribe&hub.challenge=1&hub.verify_token=')->assertStatus(500);
        $this->call('POST', '/hooks/meta', [], [], [], [], '{}')->assertStatus(500);
    }
}
