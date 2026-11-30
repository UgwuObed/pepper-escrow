<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\ConnectedAccount;
use App\Models\SettlementHold;
use App\Models\SettlementRule;
use App\Models\SettlementTransfer;
use App\PaymentGateways\ModulrGateway;
use App\Services\ConnectedAccountService;
use App\Services\EscrowPaymentService;
use App\Services\SettlementRulesEngine;
use App\Services\SplitCalculator;
use App\Support\BankDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * The merchant's screens for conditional payments: holds, the participants
 * who are paid from them, and the rules that release them.
 *
 * Everything here goes through the same engine as the partner API, so a
 * release made by clicking a button leaves exactly the same trail as one
 * made by an API call.
 */
class ConditionalPaymentsController extends Controller
{
    public function __construct(
        protected SettlementRulesEngine $engine,
        protected ConnectedAccountService $accounts,
    ) {
    }

    protected function merchant()
    {
        return Auth::guard('merchant')->user();
    }

    protected function findHold(string $reference): SettlementHold
    {
        return SettlementHold::forMerchant($this->merchant()->id)
            ->with(['shares.connectedAccount', 'transfers', 'events', 'rule'])
            ->where('reference', $reference)
            ->firstOrFail();
    }

    /** Currencies a bank-transfer hold can be opened in: those with a Modulr product code. */
    protected function bankCurrencies(): array
    {
        return array_keys(array_filter((array) config('gateways.modulr.product_codes', [])));
    }

    // ─── Holds ────────────────────────────────────────────────────────

    public function holds(Request $request): View
    {
        $merchantId = $this->merchant()->id;

        $holds = SettlementHold::forMerchant($merchantId)
            ->with('shares')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $counts = SettlementHold::forMerchant($merchantId)
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $heldByCurrency = SettlementHold::forMerchant($merchantId)
            ->whereIn('status', [SettlementHold::STATUS_HELD, SettlementHold::STATUS_PART_RELEASED, SettlementHold::STATUS_DISPUTED])
            ->get()
            ->groupBy('currency')
            ->map(fn ($group) => $group->sum(fn ($h) => $h->remaining()));

        return view('merchant.holds.index', compact('holds', 'counts', 'heldByCurrency'));
    }

    public function createHold(): View
    {
        $participants = ConnectedAccount::byMerchant($this->merchant()->id)
            ->where('provider', ConnectedAccount::PROVIDER_BANK)
            ->orderBy('label')
            ->get();

        return view('merchant.holds.create', [
            'participants' => $participants,
            'currencies' => $this->bankCurrencies(),
            'modulrReady' => app(EscrowPaymentService::class)->hasGateway('modulr'),
            'suggestedReference' => 'ORDER-' . now()->format('ymd-His'),
        ]);
    }

    /**
     * Open a bank-transfer hold from the form. Each split row names a role,
     * how its share is sized, and the participant who fills the role.
     */
    public function storeHold(Request $request): RedirectResponse
    {
        $currencies = $this->bankCurrencies();

        $data = $request->validate([
            'reference' => 'required|string|max:191|regex:/^[A-Za-z0-9_.:\- ]+$/',
            'amount' => 'required|numeric|min:1',
            'currency' => ['required', 'in:' . implode(',', $currencies ?: ['none'])],
            'flow' => 'nullable|string|max:64',
            'on_expiry' => 'required|in:refund,release',
            'rows' => 'required|array|min:1|max:20',
            'rows.*.role' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'rows.*.type' => 'required|in:percentage,amount,remainder',
            'rows.*.value' => 'nullable|numeric|min:0',
            'rows.*.participant' => ['required', 'string', 'regex:/^bnk_/'],
        ], [
            'currency.in' => 'Bank-transfer holds can be opened in ' . ($currencies ? implode(', ', $currencies) : 'no currency yet: Modulr needs a product code') . '.',
            'rows.*.role.regex' => 'Roles may only use letters, numbers and _ . : -',
        ]);

        $split = [];
        $parties = [];

        foreach ($data['rows'] as $row) {
            $entry = ['to' => $row['role']];

            if ($row['type'] === 'remainder') {
                $entry['remainder'] = true;
            } else {
                if ($row['value'] === null || $row['value'] === '') {
                    return back()->withInput()->withErrors(['rows' => "Give an amount or percentage for {$row['role']}."]);
                }
                $entry[$row['type']] = (float) $row['value'];
            }

            $split[] = $entry;
            $parties[$row['role']] = $row['participant'];
        }

        if ($error = SplitCalculator::validate($split)) {
            return back()->withInput()->withErrors(['rows' => $error]);
        }

        $merchantId = $this->merchant()->id;

        if (SettlementHold::forMerchant($merchantId)->where('reference', $data['reference'])->exists()) {
            return back()->withInput()->withErrors(['reference' => 'A hold with this reference already exists.']);
        }

        try {
            $hold = $this->engine->openBankTransfer(
                $merchantId,
                $data['reference'],
                (float) $data['amount'],
                $data['currency'],
                $split,
                $parties,
                $data['flow'] ?? null,
                $data['on_expiry'],
            );
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['hold' => $e->getMessage()]);
        }

        return redirect()->route('merchant.holds.show', $hold->reference)
            ->with('success', 'Hold opened. Send the payer the payment page link below.');
    }

    public function showHold(string $reference): View
    {
        $hold = $this->findHold($reference);
        $rules = SettlementRule::forMerchant($this->merchant()->id)->active()->orderBy('priority')->get();

        return view('merchant.holds.show', [
            'hold' => $hold,
            'payerLink' => $hold->isBankTransfer() ? self::payerLink($hold) : null,
            'milestones' => $rules->where('condition_type', SettlementRule::CONDITION_MILESTONE)
                ->map(fn ($r) => $r->milestone())->filter()->unique()->values(),
            'hasApprovalRule' => $rules->contains('condition_type', SettlementRule::CONDITION_MANUAL_APPROVAL),
            'canSimulate' => $this->canSimulate($hold),
            'failedMovements' => $hold->transfers->where('status', SettlementTransfer::STATUS_FAILED)->count(),
        ]);
    }

    /** Lets the page notice a payment arriving without the merchant refreshing. */
    public function holdStatus(string $reference): JsonResponse
    {
        $hold = SettlementHold::forMerchant($this->merchant()->id)->where('reference', $reference)->firstOrFail();

        return response()->json([
            'status' => $hold->status,
            'received' => $hold->amountReceived(),
            'events' => $hold->events()->count(),
        ]);
    }

    /** A signed link, so the payer page cannot be found by guessing ids. */
    public static function payerLink(SettlementHold $hold): string
    {
        return URL::signedRoute('pay.show', ['hold' => $hold->id]);
    }

    public function milestone(Request $request, string $reference): RedirectResponse
    {
        $data = $request->validate([
            'milestone' => 'required|string|max:64',
            'confirmed_by' => 'nullable|string|max:64',
        ]);

        return $this->act($reference, fn (SettlementHold $hold) => $this->engine->milestoneReached(
            $hold, $data['milestone'], ($data['confirmed_by'] ?? null) ?: null, 'merchant:' . $this->merchant()->id,
        ), "Milestone \"{$data['milestone']}\" reported.");
    }

    public function approve(string $reference): RedirectResponse
    {
        return $this->act($reference, fn (SettlementHold $hold) => $this->engine->approvedManually(
            $hold, 'merchant:' . $this->merchant()->id,
        ), 'Approved.');
    }

    public function dispute(Request $request, string $reference): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);

        return $this->act($reference, fn (SettlementHold $hold) => $this->engine->raiseDispute(
            $hold, $data['reason'], 'merchant:' . $this->merchant()->id,
        ), 'Dispute raised. Nothing will be released until it is resolved.');
    }

    public function resolveDispute(Request $request, string $reference): RedirectResponse
    {
        $data = $request->validate(['outcome' => 'required|in:release,refund,resume']);

        return $this->act($reference, fn (SettlementHold $hold) => $this->engine->resolveDispute(
            $hold, $data['outcome'], 'merchant:' . $this->merchant()->id,
        ), 'Dispute resolved: ' . $data['outcome'] . '.');
    }

    public function refund(Request $request, string $reference): RedirectResponse
    {
        $data = $request->validate([
            'amount' => 'nullable|numeric|min:0.01',
            'reason' => 'nullable|string|max:500',
        ]);

        return $this->act($reference, function (SettlementHold $hold) use ($data) {
            return $this->engine->refund($hold, (float) ($data['amount'] ?? $hold->remaining()), $data['reason'] ?? 'Refunded from the dashboard');
        }, 'Refund sent to the payer.');
    }

    public function retry(string $reference): RedirectResponse
    {
        return $this->act($reference, function (SettlementHold $hold) {
            $this->engine->retryFailedMovements($hold);

            return $hold->fresh();
        }, 'Failed payouts retried.');
    }

    /**
     * Sandbox only: send the payer's transfer from Modulr's test account, so
     * a demo can show the money arriving. It goes through Modulr for real,
     * and the hold is only marked paid when Modulr's notification arrives.
     */
    public function simulatePayment(string $reference): RedirectResponse
    {
        $hold = $this->findHold($reference);

        if (!$this->canSimulate($hold)) {
            return back()->withErrors(['simulate' => 'Simulated payments are only available in Modulr\'s test environment.']);
        }

        $due = round((float) $hold->amount - $hold->amountReceived(), 2);

        $modulr = app(EscrowPaymentService::class)->getGateway('modulr');

        if (!$modulr instanceof ModulrGateway) {
            return back()->withErrors(['simulate' => 'Modulr is not configured.']);
        }

        try {
            $modulr->transferBetweenAccounts(
                (string) config('gateways.modulr.sandbox_funding_account'),
                (string) $hold->bank_account_id,
                $due,
                $hold->currency,
                $hold->reference,
                ModulrGateway::externalReference($hold->reference . '-demo-' . now()->format('His')),
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['simulate' => 'Modulr refused the test transfer: ' . $e->getMessage()]);
        }

        return back()->with('success', sprintf('Test transfer of %s %s sent. Waiting for Modulr to confirm it arrived…',
            number_format($due, 2), $hold->currency));
    }

    protected function canSimulate(SettlementHold $hold): bool
    {
        return $hold->isBankTransfer()
            && $hold->status === SettlementHold::STATUS_AWAITING_PAYMENT
            && config('gateways.modulr.sandbox_funding_account')
            && str_contains((string) config('gateways.modulr.base_url'), 'sandbox')
            && app(EscrowPaymentService::class)->hasGateway('modulr');
    }

    /**
     * Run an engine action and come back to the hold. The engine's own
     * refusals (a disputed hold, nothing to release) are shown as they are.
     */
    protected function act(string $reference, callable $action, string $success): RedirectResponse
    {
        $hold = $this->findHold($reference);
        $lastEvent = (int) $hold->events()->max('id');

        try {
            $hold = $action($hold);
        } catch (\Throwable $e) {
            return redirect()->route('merchant.holds.show', $reference)->withErrors(['action' => $e->getMessage()]);
        }

        // A milestone no rule acts on is recorded but releases nothing; say
        // why rather than reporting a plain success.
        $blocked = $hold->events()->where('id', '>', $lastEvent)->where('event_type', 'release_blocked')->first();

        return redirect()->route('merchant.holds.show', $reference)
            ->with('success', $blocked ? "{$success} Nothing was released: {$blocked->note}" : $success);
    }

    // ─── Participants ─────────────────────────────────────────────────

    public function participants(): View
    {
        $participants = ConnectedAccount::byMerchant($this->merchant()->id)
            ->where('account_type', ConnectedAccount::TYPE_RECIPIENT)
            ->orderByDesc('id')
            ->get();

        return view('merchant.participants', compact('participants'));
    }

    public function storeParticipant(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => 'required|string|max:191',
            'email' => 'required|email',
            'country' => 'required|string|size:2',
            'method' => 'required|in:uk,iban',
            'name' => 'required|string|max:140',
            'sort_code' => 'required_if:method,uk|nullable|string',
            'account_number' => 'required_if:method,uk|nullable|string',
            'iban' => 'required_if:method,iban|nullable|string',
            'bic' => 'nullable|string',
        ]);

        try {
            $bank = BankDetails::normalise($data['method'] === 'iban'
                ? ['name' => $data['name'], 'iban' => $data['iban'], 'bic' => $data['bic'] ?? null]
                : ['name' => $data['name'], 'sort_code' => $data['sort_code'], 'account_number' => $data['account_number']]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['bank' => str_replace('bank_account.', '', $e->getMessage())]);
        }

        $this->accounts->addBankPayee($this->merchant(), $data['email'], $data['country'], $bank, $data['label']);

        return redirect()->route('merchant.participants')->with('success', "{$data['label']} added.");
    }

    // ─── Release rules ────────────────────────────────────────────────

    public function rules(): View
    {
        $rules = SettlementRule::forMerchant($this->merchant()->id)
            ->orderByDesc('is_active')
            ->orderBy('priority')
            ->get();

        return view('merchant.release_rules', compact('rules'));
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'condition_type' => 'required|in:milestone,elapsed_days,manual_approval',
            'milestone' => 'required_if:condition_type,milestone|nullable|string|max:64|regex:/^[A-Za-z0-9_.:-]+$/',
            'confirmed_by' => 'nullable|string|max:64',
            'days' => 'required_if:condition_type,elapsed_days|nullable|integer|min:1|max:89',
            'release_percentage' => 'required|integer|min:1|max:100',
            'parties' => 'nullable|string|max:500',
            'flow' => 'nullable|string|max:64',
            'priority' => 'required|integer|min:1|max:1000',
        ], [
            'days.max' => 'Timers must be under 90 days, or holds reach their latest release date before the rule can fire.',
        ]);

        $parties = collect(explode(',', (string) ($data['parties'] ?? '')))
            ->map(fn ($p) => trim($p))->filter()->values()->all();

        SettlementRule::create([
            'merchant_id' => $this->merchant()->id,
            'name' => $data['name'],
            'flow' => ($data['flow'] ?? null) ?: null,
            'condition_type' => $data['condition_type'],
            'config' => match ($data['condition_type']) {
                'milestone' => array_filter(['milestone' => $data['milestone'] ?? null, 'confirmed_by' => ($data['confirmed_by'] ?? null) ?: null]),
                'elapsed_days' => ['days' => (int) ($data['days'] ?? 0)],
                default => [],
            },
            'release_percentage' => (int) $data['release_percentage'],
            'parties' => $parties ?: null,
            'priority' => (int) $data['priority'],
            'is_active' => true,
        ]);

        return redirect()->route('merchant.release-rules')->with('success', "Rule \"{$data['name']}\" created.");
    }

    public function deactivateRule(int $id): RedirectResponse
    {
        $rule = SettlementRule::forMerchant($this->merchant()->id)->findOrFail($id);
        $rule->update(['is_active' => false]);

        return redirect()->route('merchant.release-rules')->with('success', "Rule \"{$rule->name}\" deactivated.");
    }
}
