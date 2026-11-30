<?php

namespace App\Console\Commands;

use App\Http\Controllers\Merchant\ConditionalPaymentsController;
use App\Models\ConnectedAccount;
use App\Models\Merchant;
use App\Models\SettlementRule;
use App\PaymentGateways\ModulrGateway;
use App\Services\ConnectedAccountService;
use App\Services\EscrowPaymentService;
use App\Services\SettlementRulesEngine;
use App\Support\BankDetails;
use Illuminate\Console\Command;


class SetUpDemo extends Command
{
    protected $signature = 'peppa:demo
        {email : The merchant\'s login email}
        {--amount=1000 : Hold amount}
        {--currency=GBP : Hold currency}';

    protected $description = 'Set up participants, release rules and a bank-transfer hold for a sandbox demo';

    public function handle(SettlementRulesEngine $engine, ConnectedAccountService $accounts, EscrowPaymentService $payments): int
    {
        $merchant = Merchant::where('email', $this->argument('email'))->first();

        if (!$merchant) {
            $this->error('No merchant with that email. Register one at /merchant/register first.');
            return self::FAILURE;
        }

        if (!str_contains((string) config('gateways.modulr.base_url'), 'sandbox')) {
            $this->error('This only runs against Modulr\'s sandbox.');
            return self::FAILURE;
        }

        $funding = (string) config('gateways.modulr.sandbox_funding_account');
        $modulr = $payments->hasGateway('modulr') ? $payments->getGateway('modulr') : null;

        if (!$funding || !$modulr instanceof ModulrGateway) {
            $this->error('Set MODULR_API_KEY and MODULR_SANDBOX_FUNDING_ACCOUNT first.');
            return self::FAILURE;
        }

        $fundingAccount = $modulr->getAccount($funding);

        if (!$fundingAccount['sort_code'] || !$fundingAccount['account_number']) {
            $this->error("Could not read the sandbox funding account's bank details.");
            return self::FAILURE;
        }

        $this->info("Setting up a demo for {$merchant->business_name}");

        $people = [
            'manufacturer' => ['Shenzhen Components Ltd', 'ar@manufacturer.example'],
            'freight' => ['Rotterdam Freight BV', 'payments@freight.example'],
            'supplier' => ['Supplier Trading Ltd', 'accounts@supplier.example'],
        ];

        $parties = [];

        foreach ($people as $role => [$name, $email]) {
            $existing = ConnectedAccount::byMerchant($merchant->id)
                ->where('provider', ConnectedAccount::PROVIDER_BANK)
                ->where('label', $name)
                ->first();

            $account = $existing ?? $accounts->addBankPayee($merchant, $email, 'GB', BankDetails::normalise([
                'name' => $name,
                'sort_code' => $fundingAccount['sort_code'],
                'account_number' => $fundingAccount['account_number'],
            ]), $name);

            $parties[$role] = $account->account_id;
            $this->line(sprintf('  participant  %-14s %s (%s)', $role, $name, $account->account_id));
        }

        $rules = [
            ['Shipped: pay the manufacturer', 'shipped', ['manufacturer'], 10],
            ['Delivered: pay everyone else', 'delivered', null, 20],
        ];

        foreach ($rules as [$name, $milestone, $only, $priority]) {
            SettlementRule::firstOrCreate(
                ['merchant_id' => $merchant->id, 'name' => $name],
                [
                    'condition_type' => SettlementRule::CONDITION_MILESTONE,
                    'config' => ['milestone' => $milestone],
                    'release_percentage' => 100,
                    'parties' => $only,
                    'priority' => $priority,
                    'is_active' => true,
                ],
            );
            $this->line("  rule         {$name}");
        }

        $hold = $engine->openBankTransfer(
            $merchant->id,
            'DEMO-' . now()->format('md-His'),
            (float) $this->option('amount'),
            strtoupper($this->option('currency')),
            [
                ['to' => 'manufacturer', 'percentage' => 60],
                ['to' => 'freight', 'amount' => 50],
                ['to' => 'supplier', 'remainder' => true],
            ],
            $parties,
            null,
            'refund',
        );

        $this->newLine();
        $this->info("Hold {$hold->reference} opened: {$hold->currency} " . number_format((float) $hold->amount, 2));
        $this->line('  Merchant page: ' . route('merchant.holds.show', $hold->reference));
        $this->line('  Payer page:    ' . ConditionalPaymentsController::payerLink($hold));
        $this->newLine();
        $this->line('Demo: open both pages, press "Simulate payer\'s transfer", watch it turn Held,');
        $this->line('then press "shipped" (manufacturer paid) and "delivered" (everyone else paid).');

        return self::SUCCESS;
    }
}
