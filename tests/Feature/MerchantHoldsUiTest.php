<?php

namespace Tests\Feature;

use App\Http\Controllers\Merchant\ConditionalPaymentsController;
use App\Models\ConnectedAccount;
use App\Models\Merchant;
use App\Models\SettlementHold;
use App\Models\SettlementRule;
use App\Services\EscrowPaymentService;
use App\Services\SettlementRulesEngine;
use App\Support\BankDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeModulr;
use Tests\TestCase;

/**
 * The merchant's screens for holds, participants and release rules, and the
 * payer's page for a bank-transfer hold.
 */
class MerchantHoldsUiTest extends TestCase
{
    use RefreshDatabase;

    private Merchant $merchant;
    private FakeModulr $modulr;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gateways.modulr.product_codes' => ['GBP' => 'O1200001'],
            'gateways.modulr.base_url' => 'https://api-sandbox.modulrfinance.com/api-sandbox',
            'gateways.modulr.sandbox_funding_account' => 'A-FUNDING',
        ]);

        $this->merchant = Merchant::factory()->create();
        $this->modulr = new FakeModulr(['product_codes' => ['GBP' => 'O1200001']]);

        $this->app->singleton(EscrowPaymentService::class, function () {
            $s = new EscrowPaymentService();
            $s->registerGateway('modulr', $this->modulr);

            return $s;
        });
    }

    private function as(?Merchant $merchant = null)
    {
        return $this->actingAs($merchant ?? $this->merchant, 'merchant');
    }

    private function payee(string $label, ?Merchant $merchant = null): ConnectedAccount
    {
        return ConnectedAccount::create(array_merge(BankDetails::normalise(['name' => $label, 'sort_code' => '040004', 'account_number' => '12345678']), [
            'merchant_id' => ($merchant ?? $this->merchant)->id,
            'provider' => 'bank',
            'account_type' => 'recipient',
            'account_id' => 'bnk_' . strtolower(str_replace(' ', '', $label)),
            'seller_email' => 'x@example.com',
            'label' => $label,
            'country' => 'GB',
            'payouts_enabled' => true,
            'details_submitted' => true,
        ]));
    }

    private function hold(): SettlementHold
    {
        $a = $this->payee('Freight');
        $b = $this->payee('Supplier');

        return app(SettlementRulesEngine::class)->openBankTransfer($this->merchant->id, 'ORDER-1', 1000, 'GBP',
            [['to' => 'freight', 'percentage' => 10], ['to' => 'supplier', 'remainder' => true]],
            ['freight' => $a->account_id, 'supplier' => $b->account_id], null, 'refund');
    }

    private function fund(SettlementHold $hold): SettlementHold
    {
        $this->modulr->balances[$hold->bank_account_id] = (float) $hold->amount;

        return app(SettlementRulesEngine::class)->bankPaymentReceived($hold, [
            'payment_id' => 'P1', 'amount' => (float) $hold->amount, 'currency' => 'GBP',
            'payer_name' => 'Importer', 'payer' => ['name' => 'Importer', 'sort_code' => '200000', 'account_number' => '55779911'],
            'reference' => $hold->reference, 'type' => 'PI_FAST',
        ]);
    }

    public function test_the_pages_need_a_login(): void
    {
        $this->get('/merchant/holds')->assertRedirect(route('merchant.login'));
        $this->get('/merchant/participants')->assertRedirect(route('merchant.login'));
        $this->get('/merchant/release-rules')->assertRedirect(route('merchant.login'));
    }

    public function test_the_sidebar_links_to_the_new_pages(): void
    {
        $this->as()->get('/merchant/holds')->assertOk()
            ->assertSee('Holds')->assertSee('Participants')->assertSee('Release Rules')
            ->assertSee("Payments with rules you've set, held by your provider until your conditions are met.", false);
    }

    public function test_a_participant_is_added_with_bank_details(): void
    {
        $this->as()->post('/merchant/participants', [
            'label' => 'Rotterdam Freight', 'email' => 'a@b.com', 'country' => 'nl', 'method' => 'iban',
            'name' => 'Rotterdam Freight BV', 'iban' => 'NL91 ABNA 0417 1643 00',
        ])->assertRedirect(route('merchant.participants'));

        $p = ConnectedAccount::where('label', 'Rotterdam Freight')->firstOrFail();
        $this->assertSame('NL91ABNA0417164300', $p->iban);
        $this->assertTrue($p->canHoldShares());

        $this->as()->get('/merchant/participants')->assertSee('Rotterdam Freight')->assertSee('••••••••••••••4300');
    }

    public function test_a_bad_iban_is_shown_back_as_an_error(): void
    {
        $this->as()->from('/merchant/participants')->post('/merchant/participants', [
            'label' => 'X', 'email' => 'a@b.com', 'country' => 'DE', 'method' => 'iban', 'name' => 'X GmbH', 'iban' => 'DE00123',
        ])->assertRedirect('/merchant/participants')->assertSessionHasErrors('bank');
    }

    public function test_a_release_rule_is_created_and_deactivated(): void
    {
        $this->as()->post('/merchant/release-rules', [
            'name' => 'Shipped: pay the maker', 'condition_type' => 'milestone', 'milestone' => 'shipped',
            'release_percentage' => 100, 'priority' => 10, 'parties' => 'manufacturer, freight',
        ])->assertRedirect(route('merchant.release-rules'));

        $rule = SettlementRule::where('name', 'Shipped: pay the maker')->firstOrFail();
        $this->assertSame('shipped', $rule->milestone());
        $this->assertSame(['manufacturer', 'freight'], $rule->parties);

        $this->as()->post("/merchant/release-rules/{$rule->id}/deactivate")->assertRedirect();
        $this->assertFalse($rule->fresh()->is_active);
    }

    public function test_a_hold_is_opened_from_the_form(): void
    {
        $a = $this->payee('Freight');
        $b = $this->payee('Supplier');

        $this->as()->get('/merchant/holds/new')->assertOk()->assertSee('Who gets what');

        $response = $this->as()->post('/merchant/holds', [
            'reference' => 'PO-77', 'amount' => '500', 'currency' => 'GBP', 'on_expiry' => 'refund',
            'rows' => [
                ['role' => 'freight', 'type' => 'amount', 'value' => '50', 'participant' => $a->account_id],
                ['role' => 'supplier', 'type' => 'remainder', 'value' => null, 'participant' => $b->account_id],
            ],
        ]);

        $response->assertRedirect(route('merchant.holds.show', 'PO-77'));

        $hold = SettlementHold::where('reference', 'PO-77')->firstOrFail();
        $this->assertSame([50.0, 450.0], $hold->shares()->pluck('amount')->map(fn ($a) => (float) $a)->all());

        $this->as()->get('/merchant/holds/PO-77')->assertOk()
            ->assertSee('Payer pays to')->assertSee('00-00-00')->assertSee('Simulate payer');
    }

    public function test_an_unsound_split_is_refused_with_a_message(): void
    {
        $a = $this->payee('Freight');

        $this->as()->from('/merchant/holds/new')->post('/merchant/holds', [
            'reference' => 'PO-78', 'amount' => '500', 'currency' => 'GBP', 'on_expiry' => 'refund',
            'rows' => [['role' => 'freight', 'type' => 'percentage', 'value' => '50', 'participant' => $a->account_id]],
        ])->assertRedirect('/merchant/holds/new')->assertSessionHasErrors('rows');

        $this->assertSame(0, SettlementHold::count());
    }

    public function test_simulating_the_payment_sends_a_test_transfer_into_the_holds_account(): void
    {
        $hold = $this->hold();

        $this->as()->post("/merchant/holds/{$hold->reference}/simulate-payment")->assertRedirect();

        $this->assertSame([['from' => 'A-FUNDING', 'to' => $hold->bank_account_id, 'amount' => 1000.0, 'currency' => 'GBP']], $this->modulr->transfers);
        $this->assertSame(SettlementHold::STATUS_AWAITING_PAYMENT, $hold->fresh()->status, 'Only Modulr\'s notification marks it paid');
    }

    public function test_simulating_is_refused_outside_the_sandbox(): void
    {
        config(['gateways.modulr.base_url' => 'https://api.modulrfinance.com/api']);
        $hold = $this->hold();

        $this->as()->post("/merchant/holds/{$hold->reference}/simulate-payment")->assertSessionHasErrors('simulate');
        $this->assertSame([], $this->modulr->transfers);
    }

    public function test_a_milestone_button_releases_through_the_rules(): void
    {
        SettlementRule::create(['merchant_id' => $this->merchant->id, 'name' => 'Delivered: release everyone',
            'condition_type' => 'milestone', 'config' => ['milestone' => 'delivered'], 'release_percentage' => 100, 'priority' => 100, 'is_active' => true]);
        $hold = $this->fund($this->hold());

        $this->as()->get("/merchant/holds/{$hold->reference}")->assertSee('Report a milestone')->assertSee('delivered');

        $this->as()->post("/merchant/holds/{$hold->reference}/milestone", ['milestone' => 'delivered'])
            ->assertRedirect(route('merchant.holds.show', $hold->reference))
            ->assertSessionHas('success', 'Milestone "delivered" reported.');

        $this->assertSame(SettlementHold::STATUS_RELEASED, $hold->fresh()->status);
        $this->assertCount(2, $this->modulr->payouts);

        $this->as()->get("/merchant/holds/{$hold->reference}")->assertSee('Money movements')->assertSee('Delivered: release everyone');
    }

    public function test_a_milestone_no_rule_acts_on_says_so(): void
    {
        $hold = $this->fund($this->hold());

        $this->as()->post("/merchant/holds/{$hold->reference}/milestone", ['milestone' => 'inspected'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Nothing was released'));
    }

    public function test_dispute_freezes_and_refund_pays_the_payer(): void
    {
        $hold = $this->fund($this->hold());

        $this->as()->post("/merchant/holds/{$hold->reference}/dispute", ['reason' => 'Short shipped']);
        $this->assertSame(SettlementHold::STATUS_DISPUTED, $hold->fresh()->status);

        $this->as()->post("/merchant/holds/{$hold->reference}/dispute/resolve", ['outcome' => 'refund']);
        $this->assertSame(SettlementHold::STATUS_REFUNDED, $hold->fresh()->status);
        $this->assertSame(['name' => 'Importer', 'sort_code' => '200000', 'account_number' => '55779911'], $this->modulr->payouts[0]['payee']);
    }

    public function test_another_merchants_hold_is_not_found(): void
    {
        $hold = $this->hold();
        $other = Merchant::factory()->create();

        $this->as($other)->get("/merchant/holds/{$hold->reference}")->assertNotFound();
        $this->as($other)->post("/merchant/holds/{$hold->reference}/simulate-payment")->assertNotFound();
    }

    public function test_the_payer_page_shows_where_to_pay_through_a_signed_link_only(): void
    {
        $hold = $this->hold();

        $this->get("/pay/{$hold->id}")->assertForbidden();

        $this->get(ConditionalPaymentsController::payerLink($hold))->assertOk()
            ->assertSee('Amount to pay')->assertSee('1,000.00')->assertSee('00-00-00')->assertSee('ORDER-1');
    }

    public function test_the_payer_page_reports_the_payment_arriving(): void
    {
        $hold = $this->hold();
        $statusUrl = \Illuminate\Support\Facades\URL::signedRoute('pay.status', ['hold' => $hold->id]);

        $this->getJson($statusUrl)->assertJson(['paid' => false, 'received' => 0]);

        $this->fund($hold);

        $this->getJson($statusUrl)->assertJson(['paid' => true]);
        $this->get(ConditionalPaymentsController::payerLink($hold))->assertSee('Payment received');
    }
}
