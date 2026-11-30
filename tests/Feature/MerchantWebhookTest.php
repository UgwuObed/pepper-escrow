<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\ClientConfig;
use App\Models\Merchant;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Webhooks Peppa sends to merchants. The documentation tells merchants to
 * verify X-Pepper-Signature, so it has to be there and has to be right.
 */
class MerchantWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhooks_are_signed_with_the_secret_set_in_the_dashboard(): void
    {
        Http::fake(['https://merchant.example/*' => Http::response('ok')]);

        $merchant = Merchant::factory()->create();
        ClientConfig::create(array_merge(ClientConfig::defaultConfig(), [
            'merchant_id' => $merchant->id,
            'webhook_url' => 'https://merchant.example/hooks',
            'webhook_secret' => 'whsec_test',
        ]));

        app(NotificationService::class)->sendWebhook($merchant, 'payment.received', ['reference' => 'R1']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://merchant.example/hooks'
                && $request->header('X-Pepper-Event')[0] === 'payment.received'
                && $request->header('X-Pepper-Signature')[0] === hash_hmac('sha256', $request->body(), 'whsec_test');
        });
    }

    public function test_a_webhook_url_set_through_the_api_is_used(): void
    {
        Http::fake(['https://api-set.example/*' => Http::response('ok')]);

        $merchant = Merchant::factory()->create(['webhook_url' => null]);
        $key = 'WH_' . bin2hex(random_bytes(8));
        ApiToken::factory()->create(['app_id' => $merchant->id, 'merchant_id' => $merchant->id, 'api_key' => $key]);

        $this->withHeaders(['Authorization' => "Bearer {$key}"])
            ->putJson('/api/client/config', ['webhook_url' => 'https://api-set.example/hooks'])
            ->assertOk();

        app(NotificationService::class)->sendWebhook($merchant->fresh(), 'settlement.completed', []);

        Http::assertSent(fn ($request) => $request->url() === 'https://api-set.example/hooks');
    }
}
