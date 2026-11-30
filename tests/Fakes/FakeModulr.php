<?php

namespace Tests\Fakes;

use App\PaymentGateways\ModulrGateway;

/** Stands in for Modulr: records what would have been sent. */
class FakeModulr extends ModulrGateway
{
    public array $accountsCreated = [];
    public array $balances = [];
    public array $payouts = [];
    public array $payoutAttempts = [];
    public bool $failPayouts = false;
    private int $next = 1;

    public function createAccount(string $currency, string $externalReference): array
    {
        $this->accountsCreated[] = ['currency' => strtoupper($currency), 'reference' => $externalReference];
        $id = 'A' . str_pad((string) $this->next++, 9, '0', STR_PAD_LEFT);

        return [
            'account_id' => $id,
            'status' => 'ACTIVE',
            'balance' => 0.0,
            'sort_code' => strtoupper($currency) === 'GBP' ? '000000' : null,
            'account_number' => strtoupper($currency) === 'GBP' ? '06524397' : null,
            'iban' => strtoupper($currency) === 'EUR' ? 'NL91MODR0123456789' : null,
            'bic' => strtoupper($currency) === 'EUR' ? 'MODRNL21' : null,
            'currency' => strtoupper($currency),
            'raw' => [],
        ];
    }

    public function getAccount(string $accountId): array
    {
        return ['account_id' => $accountId, 'status' => 'ACTIVE', 'balance' => $this->balances[$accountId] ?? 0.0,
            'sort_code' => null, 'account_number' => null, 'iban' => null, 'bic' => null, 'currency' => 'GBP', 'raw' => []];
    }

    public array $transfers = [];

    public function transferBetweenAccounts(string $sourceAccountId, string $destinationAccountId, float $amount, string $currency, string $reference, string $externalReference): array
    {
        $this->transfers[] = ['from' => $sourceAccountId, 'to' => $destinationAccountId, 'amount' => $amount, 'currency' => $currency];
        $this->balances[$destinationAccountId] = ($this->balances[$destinationAccountId] ?? 0) + $amount;

        return ['payment_id' => 'T' . count($this->transfers), 'status' => 'pending', 'modulr_status' => 'VALIDATED', 'raw' => []];
    }

    public function payOut(string $sourceAccountId, array $payee, float $amount, string $currency, string $reference, string $externalReference): array
    {
        $attempt = ['from' => $sourceAccountId, 'payee' => $payee, 'amount' => $amount, 'currency' => $currency,
            'reference' => $reference, 'external_reference' => $externalReference];
        $this->payoutAttempts[] = $attempt;

        if ($this->failPayouts) {
            throw new \RuntimeException('Modulr timed out');
        }

        $this->payouts[] = $attempt;

        return ['payment_id' => 'P' . count($this->payouts), 'status' => 'pending', 'modulr_status' => 'SUBMITTED', 'raw' => []];
    }
}
