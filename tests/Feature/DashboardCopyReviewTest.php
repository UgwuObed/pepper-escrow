<?php

namespace Tests\Feature;

use App\Models\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The client's dashboard copy review (2 December 2026): Peppa is never
 * presented as holding or paying out money, and "escrow" is gone from
 * visible copy. Each page keeps the wording the review asked for.
 */
class DashboardCopyReviewTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            'participants' => ['/merchant/participants', 'The parties your provider pays from your holds, on your rules'],
            'release rules' => ['/merchant/release-rules', 'What tells your provider to release money held by it'],
            'wallets' => ['/merchant/wallets', 'Balances held for you by your payment provider; Peppa only decides when they are released.'],
            'settlements' => ['/merchant/settlements', 'Net payout by your provider'],
            'transaction types' => ['/merchant/transaction-types', 'Supports holding (by your payment provider)'],
            'bank accounts' => ['/merchant/bank-accounts', 'Add one for your provider to pay settlements into.'],
            'advanced settings' => ['/merchant/advanced-settings', 'How long your provider holds funds after payment before auto-release.'],
        ];
    }

    /** @dataProvider pages */
    public function test_each_dashboard_page_uses_the_reviewed_wording(string $url, string $text): void
    {
        $this->actingAs(Merchant::factory()->create(), 'merchant')
            ->get($url)
            ->assertOk()
            ->assertSee($text, false);
    }

    /**
     * Revenue runs MySQL-only date queries, and the API pages need a client
     * with keys, so these three are checked in their templates.
     */
    public function test_pages_that_need_live_data_use_the_reviewed_wording(): void
    {
        $view = fn (string $name) => file_get_contents(resource_path("views/merchant/{$name}.blade.php"));

        $this->assertStringContainsString('Settlements paid by your provider', $view('revenue'));
        $this->assertStringContainsString("Have Stripe hold a payment in your seller's account", $view('api_docs'));
        $this->assertStringContainsString('4. Tell Stripe to release it', $view('api_docs'));
        $this->assertStringContainsString('set themselves up to be paid by your payment provider.', $view('api_keys'));
    }

    public function test_advanced_settings_no_longer_says_escrow(): void
    {
        $html = $this->actingAs(Merchant::factory()->create(), 'merchant')
            ->get('/merchant/advanced-settings')
            ->assertSee('Hold Period (days)')
            ->getContent();

        // The form field keeps its technical name so saved settings still work;
        // only what a person reads has changed.
        $visible = preg_replace('/<[^>]+>/', ' ', $html);
        $this->assertStringNotContainsStringIgnoringCase('escrow', $visible);
    }

    public function test_the_public_docs_use_the_reviewed_wording(): void
    {
        $this->get('/docs')->assertSee('Peppa then instructs your provider to release the money');
        $this->get('/docs/conditional-settlements')->assertSee('Your provider holds the money and nobody can draw on it');
        $this->get('/docs/dashboard')->assertSee('Without any rule, your provider never releases anything.');
        $this->get('/docs/webhooks')->assertSee('paid to your bank account by your provider');
        $this->get('/docs/reference')->assertSee('Instruct your provider to pay a settlement out');
    }
}
