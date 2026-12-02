@extends('docs.layout')
@php
    // [method, path, purpose, fields]. Fields in bold are required.
    $groups = [
        'participants' => ['Participants', 'Conditional settlements', [
            ['POST', '/api/connected-accounts', 'Add a participant. With <code>bank_account</code> it is a vIBAN participant (<code>bnk_</code>); without, a card participant with an onboarding link.', '<b>email</b>, <b>country</b>, type (<code>recipient</code> | <code>holding</code>), label, bank_account { <b>name</b>, sort_code + account_number <i>or</i> iban, bic }'],
            ['GET', '/api/connected-accounts', 'List participants', 'type'],
            ['GET', '/api/connected-accounts/{id}', 'One participant', ''],
            ['POST', '/api/connected-accounts/{id}/onboarding-link', 'Fresh onboarding link (card participants)', ''],
            ['POST', '/api/connected-accounts/{id}/sync', 'Refresh status from the processor (card participants)', ''],
            ['GET', '/api/connected-accounts/{id}/dashboard', 'What the participant can see: shares, balance, payouts', ''],
            ['POST', '/api/connected-accounts/{id}/account-session', 'Secret for embedded account management (card participants)', 'components'],
        ]],
        'rules' => ['Release rules', 'Conditional settlements', [
            ['POST', '/api/settlement-rules', 'Create a rule', '<b>name</b>, <b>condition_type</b> (<code>milestone</code> | <code>elapsed_days</code> | <code>manual_approval</code> | <code>buyer_confirmation</code>), milestone, confirmed_by, days (1–89), release_percentage (1–100), parties[], flow, priority (1–1000), is_active'],
            ['GET', '/api/settlement-rules', 'List rules in priority order', ''],
            ['PUT', '/api/settlement-rules/{id}', 'Change a rule', 'any of the fields above except condition_type'],
            ['DELETE', '/api/settlement-rules/{id}', 'Deactivate a rule', ''],
        ]],
        'holds' => ['Holds', 'Conditional settlements and vIBANs', [
            ['POST', '/api/holds', 'Open a hold. Idempotent by reference.', '<b>funding</b> (<code>split</code> | <code>bank_transfer</code>), <b>reference</b>, <b>amount</b>, <b>currency</b>, <b>split</b>[], parties{}, flow, on_expiry (<code>refund</code> | <code>release</code>); card only: payer_email, <b>success_url</b>, <b>cancel_url</b>'],
            ['GET', '/api/holds', 'List holds', 'status, flow, expiring=1, per_page (≤100)'],
            ['GET', '/api/holds/{reference}', 'One hold with shares, movements and event trail', ''],
            ['POST', '/api/holds/{reference}/milestones', 'Report a milestone', '<b>milestone</b>, confirmed_by, actor'],
            ['POST', '/api/holds/{reference}/approve', 'Fire the manual-approval rule', 'actor'],
            ['POST', '/api/holds/{reference}/confirm', 'Fire the buyer-confirmation rule', ''],
            ['POST', '/api/holds/{reference}/dispute', 'Freeze the hold', '<b>reason</b>, actor'],
            ['POST', '/api/holds/{reference}/dispute/resolve', 'Resolve a dispute', '<b>outcome</b> (<code>release</code> | <code>refund</code> | <code>resume</code>), <b>actor</b>'],
            ['POST', '/api/holds/{reference}/refund', 'Refund part or all of what your provider holds', 'amount, reason'],
            ['POST', '/api/holds/{reference}/transfers/retry', 'Retry failed payments now', ''],
        ]],
        'p2p' => ['P2P conditional payments', 'Nigeria', [
            ['GET', '/api/escrow/BankCodes', 'Bank codes', ''],
            ['POST', '/api/escrow/Transaction/create', 'Create a transaction paid by bank transfer', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>amount</b>, <b>country</b>, <b>currency</b>, <b>customer_email</b>, <b>merchant_email</b>, <b>customer_account_number</b>, <b>customer_bank_code</b>, <b>merchant_account_number</b>, <b>merchant_bank_code</b>, <b>peppfees</b>, <b>startdate</b>, <b>enddate</b>, description, customer_name, merchant_name, customer_phone, merchant_phone'],
            ['POST', '/api/escrow/Transaction/create_card', 'Create a transaction paid by card, with a payment link', 'as above without customer bank details, plus <b>callback_url</b>'],
            ['GET', '/api/escrow/Transaction/getPaymentLink', 'A fresh payment link', '<b>appid</b>, <b>referenceid</b>, <b>callback_url</b>'],
            ['GET', '/api/escrow/Transaction/verify', 'Confirm a card payment', '<b>appid</b>, <b>referenceid</b>'],
            ['POST', '/api/escrow/Transaction/release', 'Instruct the provider to release to the seller', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>reasons</b>'],
            ['POST', '/api/escrow/Transaction/stop', 'Stop the transaction', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>reasons</b>'],
            ['POST', '/api/escrow/Transaction/reqExtension', 'Ask for more time', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>new_date</b>, <b>reasons</b>'],
            ['POST', '/api/escrow/Transaction/extend', 'Accept or decline an extension', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>action</b> (<code>accept</code>), <b>reasons</b>'],
            ['POST', '/api/escrow/Transaction/reqRefund', 'Ask for a refund', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>reasons</b>'],
            ['POST', '/api/escrow/Transaction/refund', 'Accept or decline a refund', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>, <b>action</b> (<code>accept</code>), <b>reasons</b>'],
            ['GET', '/api/escrow/Transaction/AppTranx', 'Transactions with a status', '<b>appid</b>, <b>action</b> (the status)'],
            ['GET', '/api/escrow/Transaction/AppTranx/ByRef', 'One transaction', '<b>appid</b>, <b>referenceid</b>, <b>user_email</b>'],
            ['POST', '/api/escrow/Dispute/reportDispute', 'Report a dispute', '<b>appid</b>, <b>referenceid</b>, <b>dispute_referenceid</b>, <b>dispute_category</b>, <b>dispute_description</b>, dispute_files (≤1 MB)'],
            ['POST', '/api/escrow/Dispute/updateDispute', 'Update a dispute', '<b>appid</b>, <b>referenceid</b>, <b>dispute_referenceid</b>, dispute_category, dispute_description, arbitrator_name, arbitrator_profile'],
            ['POST', '/api/escrow/Dispute/reportDisputeHearing', 'Record a hearing', '<b>appid</b>, <b>referenceid</b>, <b>dispute_referenceid</b>, <b>resolution_desc</b>, <b>sitting_date</b>, next_sitting_date, customer_comment, merchant_comment, arbitrator_comment'],
            ['POST', '/api/escrow/Dispute/resolveDispute', 'Resolve a dispute', '<b>appid</b>, <b>referenceid</b>, <b>dispute_referenceid</b>, <b>final_resolution</b>, <b>resolution_date</b>'],
            ['GET', '/api/escrow/Dispute/getDispute', 'One dispute', '<b>appid</b>, <b>referenceid</b>, <b>dispute_referenceid</b>'],
            ['GET', '/api/escrow/Dispute/getAllDispute', 'All disputes', '<b>appid</b>'],
        ]],
        'banks' => ['Bank transfer and banks', 'Nigeria', [
            ['POST', '/api/client/bank-transfer/assign', 'Give a P2P payment a virtual account to be paid into', '<b>transaction_code</b>, gateway (<code>vfd</code> | <code>paystack</code> | <code>flutterwave</code>)'],
            ['GET', '/api/client/bank-transfer/accounts', 'Virtual accounts you have assigned', ''],
            ['GET', '/api/client/bank-transfer/accounts/{id}', 'One virtual account', ''],
            ['POST', '/api/client/bank-transfer/accounts/{id}/deactivate', 'Deactivate a virtual account', ''],
            ['GET', '/api/banks', 'List banks', ''],
            ['POST', '/api/banks/resolve', 'Look up an account name', '<b>account_number</b> (10 digits), <b>bank_code</b>'],
        ]],
        'account' => ['Account settings', 'All', [
            ['GET', '/api/client/config', 'Your settings', ''],
            ['PUT', '/api/client/config', 'Change settings', 'escrow_hold_days, settlement_schedule (<code>manual</code> | <code>daily</code> | <code>weekly</code> | <code>monthly</code>), settlement_day, min_settlement_amount, webhook_url, auto_release_enabled, require_fulfillment_confirmation'],
            ['GET', '/api/client/bank-accounts', 'Your payout bank accounts', ''],
            ['POST', '/api/client/bank-accounts', 'Add one', '<b>bank_name</b>, <b>bank_code</b>, <b>account_number</b>, <b>account_name</b>, currency, is_default'],
            ['PUT', '/api/client/bank-accounts/{id}', 'Change one', 'same fields'],
            ['DELETE', '/api/client/bank-accounts/{id}', 'Remove one', ''],
            ['POST', '/api/client/bank-accounts/{id}/default', 'Make it the default', ''],
            ['GET', '/api/client/api-token-config', 'Your payment-provider settings', ''],
            ['PUT', '/api/client/api-token-config', 'Change them', 'payment_gateway (<code>paystack</code> | <code>stripe</code> | <code>seerbit</code> | <code>flutterwave</code>), gateway_config, config'],
        ]],
        'settlements' => ['Settlements and revenue', 'All', [
            ['GET', '/api/client/settlements', 'List settlements', ''],
            ['GET', '/api/client/settlements/preview', 'What your provider would pay in the next settlement', ''],
            ['POST', '/api/client/settlements', 'Create a settlement', 'currency, gateway, auto_process'],
            ['GET', '/api/client/settlements/{id}', 'One settlement', ''],
            ['POST', '/api/client/settlements/{id}/process', 'Instruct your provider to pay a settlement out', ''],
            ['GET', '/api/revenue/overview', 'Revenue overview', ''],
            ['GET', '/api/revenue/by-type', 'Revenue by transaction type', ''],
            ['GET', '/api/revenue/trend', 'Revenue over time', ''],
            ['GET', '/api/revenue/mrr', 'Monthly recurring revenue', ''],
            ['GET', '/api/revenue/merchants', 'Revenue by merchant', ''],
        ]],
        'wallets' => ['Wallets', 'Platform tools', [
            ['POST', '/api/client/wallets', 'Create a wallet for one of your users', '<b>user_identifier</b>, currency, type (<code>fiat</code> | <code>reward</code>), label'],
            ['GET', '/api/client/wallets', 'List wallets', ''],
            ['GET', '/api/client/wallets/find-by-user', 'Find a user\'s wallet', '<b>user_identifier</b>, currency, type'],
            ['GET', '/api/client/wallets/{id}', 'One wallet', ''],
            ['GET', '/api/client/wallets/{id}/balance', 'Balance', ''],
            ['GET', '/api/client/wallets/{id}/transactions', 'Wallet history', ''],
            ['POST', '/api/client/wallets/{id}/credit', 'Credit', '<b>amount</b>, <b>reference_type</b>, <b>reference_id</b>, description'],
            ['POST', '/api/client/wallets/{id}/debit', 'Debit', '<b>amount</b>, <b>reference_type</b>, <b>reference_id</b>, description'],
            ['POST', '/api/client/wallets/transfer', 'Move money held by your provider between wallets', '<b>from_wallet_id</b>, <b>to_wallet_id</b>, <b>amount</b>, <b>reference_type</b>, <b>reference_id</b>, description'],
        ]],
        'billing' => ['Transaction types, fees and commission', 'Platform tools', [
            ['GET', '/api/client/transaction-types', 'List transaction types', ''],
            ['POST', '/api/client/transaction-types', 'Create one', '<b>name</b>, description, supports_escrow, requires_fulfillment'],
            ['POST', '/api/client/transaction-types/seed-defaults', 'Create the default set', ''],
            ['GET | PUT | DELETE', '/api/client/transaction-types/{id}', 'Read, change or remove one', ''],
            ['GET', '/api/client/commission-rules', 'List commission rules', ''],
            ['POST', '/api/client/commission-rules', 'Create one', '<b>transaction_type_id</b>, <b>rate_type</b> (<code>percentage</code> | <code>flat</code>), <b>rate_value</b>, name, cap_amount, min_amount, max_amount, priority, payer (<code>merchant</code> | <code>customer</code>)'],
            ['POST', '/api/client/commission-rules/calculate', 'Work out the commission on an amount', '<b>transaction_type_id</b>, <b>amount</b>'],
            ['GET | PUT | DELETE', '/api/client/commission-rules/{id}', 'Read, change or remove one', ''],
            ['GET', '/api/client/listing-fees', 'List listing fees', ''],
            ['POST', '/api/client/listing-fees', 'Create one', '<b>name</b>, <b>fee_type</b> (<code>flat</code> | <code>percentage</code>), <b>fee_value</b>, description, cap_amount, currency, transaction_type_id'],
            ['POST', '/api/client/listing-fees/calculate', 'Work out the fee on an amount', '<b>amount</b>, transaction_type_id'],
            ['PUT | DELETE', '/api/client/listing-fees/{id}', 'Change or remove one', ''],
        ]],
        'subscriptions' => ['Subscriptions', 'Platform tools', [
            ['GET', '/api/client/subscription-plans', 'List plans', ''],
            ['POST', '/api/client/subscription-plans', 'Create a plan', '<b>name</b>, <b>amount</b>, <b>billing_cycle</b> (<code>daily</code> | <code>weekly</code> | <code>monthly</code> | <code>yearly</code>), description, currency, cycle_interval, trial_days, transaction_type_id, features[]'],
            ['GET | PUT | DELETE', '/api/client/subscription-plans/{id}', 'Read, change or remove a plan', ''],
            ['GET', '/api/client/subscriptions', 'List subscriptions', ''],
            ['POST', '/api/client/subscriptions', 'Subscribe a customer', '<b>plan_id</b>, <b>customer_email</b>, customer_name, start_trial'],
            ['GET', '/api/client/subscriptions/{id}', 'One subscription', ''],
            ['POST', '/api/client/subscriptions/{id}/cancel', 'Cancel', 'reason'],
            ['GET', '/api/client/subscriptions/{id}/invoices', 'Its invoices', ''],
            ['POST', '/api/client/subscriptions/{id}/bill-now', 'Bill it now', ''],
        ]],
        'rewards' => ['Rewards', 'Platform tools', [
            ['GET', '/api/client/rewards/programs', 'List reward programs', ''],
            ['POST', '/api/client/rewards/programs', 'Create one', '<b>name</b>, <b>reward_type</b> (<code>points</code> | <code>cashback</code> | <code>discount_percentage</code> | <code>discount_flat</code>), <b>reward_value</b>, description, min_transaction_amount, applicable_type_ids[], starts_at, ends_at'],
            ['PUT | DELETE', '/api/client/rewards/programs/{id}', 'Change or remove one', ''],
            ['GET', '/api/client/rewards/balance', 'A customer\'s balance', '<b>customer_email</b>'],
            ['GET', '/api/client/rewards/history', 'A customer\'s history', '<b>customer_email</b>'],
            ['POST', '/api/client/rewards/award', 'Award by hand', '<b>customer_email</b>, <b>reward_type</b> (<code>points</code> | <code>cashback</code>), <b>amount</b>, description'],
            ['POST', '/api/client/rewards/redeem', 'Redeem', '<b>customer_email</b>, <b>reward_type</b>, <b>amount</b>, description'],
        ]],
        'notifications' => ['Notifications', 'All', [
            ['GET', '/api/client/notifications/logs', 'Notifications sent, with responses', ''],
            ['GET', '/api/client/notifications/events', 'Event names', ''],
            ['POST', '/api/client/notifications/test-webhook', 'Send a test webhook', ''],
        ]],
    ];
@endphp
@section('toc')
    @foreach ($groups as $id => [$label])
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')
<p>Every endpoint takes <code>Authorization: Bearer YOUR_API_KEY</code>. <b>Bold</b> fields are required. <code>GET</code> fields go in the query string; everything else in a JSON body. For what each does in context, see the guides.</p>
<p>The Postman collection in your dashboard (<em>API Docs</em>) has a ready-made request for most of these.</p>

@foreach ($groups as $id => [$label, $area, $rows])
    <h2 id="{{ $id }}">{{ $label }} <span class="text-sm font-normal text-gray-400">· {{ $area }}</span></h2>
    <table>
        <tr><th style="width: 42%">Endpoint</th><th>Does</th><th style="width: 34%">Fields</th></tr>
        @foreach ($rows as [$method, $path, $purpose, $fields])
            <tr>
                <td>
                    @foreach (explode(' | ', $method) as $m)<span class="method {{ strtolower($m) }}">{{ $m }}</span>@endforeach
                    <code style="word-break: break-all">{{ $path }}</code>
                </td>
                <td>{!! $purpose !!}</td>
                <td class="text-xs">{!! $fields ?: '<span class="text-gray-400">—</span>' !!}</td>
            </tr>
        @endforeach
    </table>
@endforeach

<h2 id="public">Public endpoints</h2>
<p>These are called by payment providers, not by you, and are listed so your network rules can allow them: <code>/api/escrow/webhook/{gateway}</code>, <code>/api/bank-transfer/webhook/{gateway}</code>, <code>/api/settlements/webhook/{gateway}</code>, <code>/api/stripe/connect/webhook</code> and <code>/api/modulr/webhook</code>. Each verifies the provider's signature before acting.</p>
@endsection
