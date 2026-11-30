@extends('docs.layout')
@section('toc')
    @foreach (['how' => 'How it works', 'participants' => 'Participants', 'open' => 'Open a hold', 'payer' => 'The payer', 'arrives' => 'When the money arrives', 'release' => 'Releasing', 'refunds' => 'Refunds', 'where' => 'Where the money is', 'limits' => 'How long money can be held', 'example' => 'End-to-end example'] as $id => $label)
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')

<h2 id="how">How it works</h2>
<p>Instead of everyone paying into one shared account, each hold gets <strong>its own virtual bank account details (a vIBAN)</strong>: a UK sort code and account number, or an IBAN for euro payments. Whatever is paid into that account belongs to that hold and nothing else. That gives you:</p>
<ul>
    <li><strong>Auditability.</strong> Every payment has its own account, so it is always clear who paid, for what and when.</li>
    <li><strong>Automatic reconciliation.</strong> Incoming money is matched to its hold the moment it lands. Nobody matches transfers by hand.</li>
</ul>
<p>Accounts are provided by Modulr, an FCA-authorised e-money institution. Everything else (release rules, milestones, disputes, the event trail) works exactly as described in <a href="{{ route('docs', ['page' => 'conditional-settlements']) }}">Conditional settlements</a>.</p>

<h2 id="participants">Participants</h2>
<p>A vIBAN participant is a name and a bank account. There is no onboarding for them to complete: add them once and they are ready.</p>
<p><span class="method post">POST</span><code>/api/connected-accounts</code></p>
<pre><code>@verbatim{
  "email": "payments@forwarder.example",
  "country": "GB",
  "type": "recipient",
  "label": "Rotterdam freight forwarder",
  "bank_account": {
    "name": "Rotterdam Freight Ltd",
    "sort_code": "04-00-04",
    "account_number": "12345678"
  }
}@endverbatim</code></pre>
<p>For an IBAN, send <code>"bank_account": { "name": "…", "iban": "DE89 3704 0044 0532 0130 00", "bic": "COBADEFFXXX" }</code>. <code>bic</code> is optional.</p>
<p>Bank details are checked when the participant is added (sort code and account number lengths, and the IBAN checksum), so a mistyped account is a <code>422</code> now rather than a bounced payment later. The response gives the participant an <code>account_id</code> beginning <code>bnk_</code>; use it in a hold's <code>parties</code>. Bank details are shown back masked, e.g. <code>••••5678</code>.</p>
<div class="note">A vIBAN hold only takes <code>bnk_</code> participants, and a card hold only takes card participants. Mixing them is refused with <code>409</code>, naming the participant.</div>

<h2 id="open">Open a hold</h2>
<p><span class="method post">POST</span><code>/api/holds</code> with <code>"funding": "bank_transfer"</code>. The fields are the same as a card hold (see <a href="{{ route('docs', ['page' => 'conditional-settlements']) }}#holds">Holds</a>) without <code>success_url</code>, <code>cancel_url</code> or <code>payer_email</code>.</p>
<pre><code>@verbatim{
  "funding": "bank_transfer",
  "reference": "PO-2026-0412",
  "amount": 1000,
  "currency": "GBP",
  "split": [
    { "to": "manufacturer", "percentage": 60 },
    { "to": "freight", "amount": 50 },
    { "to": "supplier", "remainder": true }
  ],
  "parties": {
    "manufacturer": "bnk_r3pr6uahvjkanmrjstfg",
    "freight": "bnk_bly4oyiamrmc5ideylza",
    "supplier": "bnk_9xk2m4hdq0v1c7aa8tpe"
  }
}@endverbatim</code></pre>
<p>The response is the hold, with <code>pay_to</code> in place of a payment link:</p>
<pre><code>@verbatim{
  "status": "success",
  "data": {
    "reference": "PO-2026-0412",
    "funding": "bank_transfer",
    "status": "awaiting_payment",
    "amount": 1000,
    "currency": "GBP",
    "pay_to": {
      "sort_code": "000000",
      "account_number": "06525608",
      "reference": "PO-2026-0412"
    },
    "amount_received": 0,
    "shares": [ … ]
  }
}@endverbatim</code></pre>
<p>For a EUR hold, <code>pay_to</code> has <code>iban</code> and <code>bic</code> instead of a sort code and account number. Which currencies are available depends on your account; asking for one that is not returns <code>422</code> naming the ones that are.</p>

<h2 id="payer">The payer</h2>
<p>Give the payer the <code>pay_to</code> details and ask them to use the reference. They pay from their own bank, as they would any invoice.</p>
<p>If you use the dashboard, each hold also has a <strong>payer page</strong>: a link you can send that shows the amount, the bank details and the reference, and changes to "Payment received" by itself when the money lands. The link is signed, so a hold's details cannot be found by guessing.</p>

<h2 id="arrives">When the money arrives</h2>
<p>Peppa is told as soon as the transfer reaches the hold's account, typically within seconds of the bank sending it. Before treating it as paid, Peppa checks the account balance with the bank directly. Then:</p>
<table>
    <tr><th>What arrived</th><th>What happens</th></tr>
    <tr><td>The full amount</td><td>The hold becomes <code>held</code>, with <code>held_at</code> and <code>release_by</code> (90 days later by default; see <a href="#limits">below</a>).</td></tr>
    <tr><td>Less than the full amount</td><td>The hold stays <code>awaiting_payment</code> and the event trail records what came in. Transfers add up: when the rest arrives, it becomes <code>held</code>. <code>amount_received</code> shows the running total.</td></tr>
    <tr><td>More than the full amount</td><td>The hold becomes <code>held</code> for its amount, and the event trail records the extra so it can be returned.</td></tr>
    <tr><td>The wrong currency, or money after the hold was paid</td><td>It is not counted. The event trail records it so it can be returned.</td></tr>
</table>
<p>The same transfer is never counted twice, even if the bank reports it more than once.</p>

<h2 id="release">Releasing</h2>
<p>Releases work exactly as for card-funded holds: report milestones, approve, or let timers run (see <a href="{{ route('docs', ['page' => 'conditional-settlements']) }}#release">Triggering a release</a>). Each released share is paid from the hold's account straight to the participant's bank account, using the details on the participant at the time of the release. A payment shows as <code>paid</code> in <code>movements</code> once the bank has accepted it; it usually lands within minutes for UK Faster Payments and SEPA Instant.</p>

<h2 id="refunds">Refunds</h2>
<p><span class="method post">POST</span><code>/api/holds/{reference}/refund</code> pays the payer back from the hold's account, to the bank account their transfer came from. The refund is taken from every share still held, in proportion to what each has left. If the bank refuses the payment, nothing is booked and the hold is unchanged, so you can simply try again.</p>

<h2 id="where">Where the money is</h2>
<p>The money sits in the dedicated account opened for the hold, at Modulr, until it is released to the participants or refunded to the payer. Nothing else is paid into or out of that account. Modulr keeps customer funds separate from its own money.</p>

<h2 id="limits">How long money can be held</h2>
<p>Every hold has a latest release date, <code>release_by</code>, so money is never locked indefinitely. For vIBAN holds it is <strong>90 days after the payment arrives</strong> by default. This matches the limit that applies to card payments in the UK and EU, so both kinds of hold behave the same. If your transactions need longer, for example long shipping times, talk to us about a different limit for your account.</p>
<p>Two days before <code>release_by</code>, a hold that is still open is settled by its <code>on_expiry</code> instruction: refunded to the payer (the default) or paid out to every participant. A disputed hold is never settled automatically; it is flagged for a decision.</p>

<h2 id="example">End-to-end example</h2>
<pre><code># 1. Once: add a participant (repeat for each)
curl -X POST "{{ $base }}/api/connected-accounts" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{"email":"ap@supplier.example","country":"GB","type":"recipient","label":"Supplier",
       "bank_account":{"name":"Supplier Ltd","sort_code":"040004","account_number":"12345678"}}@endverbatim'

# 2. Once: a rule
curl -X POST "{{ $base }}/api/settlement-rules" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{"name":"Delivered: release everyone","condition_type":"milestone","milestone":"delivered"}@endverbatim'

# 3. Per payment: open the hold and give the payer the pay_to details
curl -X POST "{{ $base }}/api/holds" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{"funding":"bank_transfer","reference":"PO-1","amount":1000,"currency":"GBP",
       "split":[{"to":"supplier","percentage":100}],"parties":{"supplier":"bnk_…"}}@endverbatim'

# 4. Check it has been paid (status becomes "held")
curl "{{ $base }}/api/holds/PO-1" -H "Authorization: Bearer $API_KEY"

# 5. When it is delivered
curl -X POST "{{ $base }}/api/holds/PO-1/milestones" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{"milestone":"delivered"}@endverbatim'</code></pre>
@endsection
