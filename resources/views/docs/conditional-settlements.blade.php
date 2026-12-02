@extends('docs.layout')
@section('toc')
    @foreach (['how' => 'How it works', 'participants' => 'Participants', 'rules' => 'Release rules', 'holds' => 'Holds', 'split' => 'The split', 'statuses' => 'Hold statuses', 'release' => 'Triggering a release', 'disputes' => 'Disputes and refunds', 'limits' => 'Limits', 'events' => 'Event types', 'example' => 'End-to-end example'] as $id => $label)
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')

<h2 id="how">How it works</h2>
<p>An integration has three parts:</p>
<table>
    <tr><th>Part</th><th>What you set up</th></tr>
    <tr><td>Participants</td><td>The parties your provider pays: suppliers, carriers, agents, authorities. You add each one once.</td></tr>
    <tr><td>Release rules</td><td>What tells your provider to release money (a milestone, a timer, an approval), how much, and whose share. Set once; they apply to every matching hold.</td></tr>
    <tr><td>Holds</td><td>One per payment: the amount, the currency, how it is split, and which participant fills each role.</td></tr>
</table>
<p>Money moves in three stages:</p>
<ol>
    <li><strong>Pay and hold.</strong> You open a hold. The payer pays, by card or into the hold's own vIBAN. Your provider holds the money and nobody can draw on it, including the participants.</li>
    <li><strong>Condition met.</strong> Something happens that your rules care about. You report it, or for timers Peppa notices it.</li>
    <li><strong>Release.</strong> The matching rule decides how much to release and whose shares. Your provider pays each participant out to their bank, and Peppa records which rule decided it and why.</li>
</ol>

<h3>Card or vIBAN</h3>
<table>
    <tr><th></th><th>Card (<code>"funding": "split"</code>)</th><th>vIBAN bank transfer (<code>"funding": "bank_transfer"</code>)</th></tr>
    <tr><td>Payer</td><td>Pays on a hosted card page (<code>payment_url</code>)</td><td>Sends a bank transfer to account details opened for this payment (<code>pay_to</code>)</td></tr>
    <tr><td>Where the money waits</td><td>Each share in its participant's own account, locked</td><td>In a dedicated account opened for this payment, until released</td></tr>
    <tr><td>Participants</td><td>Payment-processor accounts (<code>acct_…</code>), onboarded by the participant</td><td>Bank details you enter (<code>bnk_…</code>)</td></tr>
    <tr><td>Guide</td><td>This page</td><td><a href="{{ route('docs', ['page' => 'vibans']) }}">Traceable incoming payments (vIBANs)</a></td></tr>
</table>
<p>Rules, milestones, disputes, refunds and the event trail work the same way for both.</p>

<h2 id="participants">Participants</h2>
<p>A participant is anyone your provider pays from a hold. For card payments each participant has their own account with the payment processor, which holds their share locked until it is released. For vIBAN holds, a participant is simply a name and bank account. See <a href="{{ route('docs', ['page' => 'vibans']) }}#participants">vIBAN participants</a>.</p>

<h3>Create a card participant</h3>
<p><span class="method post">POST</span><code>/api/connected-accounts</code></p>
<table>
    <tr><th>Field</th><th>Required</th><th>Notes</th></tr>
    <tr><td><code>email</code></td><td>Yes</td><td>The participant's contact email</td></tr>
    <tr><td><code>country</code></td><td>Yes</td><td>Two-letter country code, e.g. <code>GB</code>, <code>DE</code>, <code>US</code></td></tr>
    <tr><td><code>type</code></td><td>Yes</td><td><code>recipient</code> for a participant. (<code>holding</code> is the single-account model below.)</td></tr>
    <tr><td><code>label</code></td><td>No</td><td>Your name for them, e.g. "Rotterdam freight forwarder"</td></tr>
</table>
<p>The response includes an <code>onboarding_url</code>. Send it to the participant: they verify their identity and add their bank account with the processor directly, so those details never pass through your systems or ours. The link expires after a few minutes; get a fresh one with <code>POST /api/connected-accounts/{id}/onboarding-link</code>.</p>
<p>A participant can take a share once <code>can_hold_shares</code> is <code>true</code>. When it is <code>false</code>, <code>share_blockers</code> says why in plain words.</p>

<h3>Other participant endpoints</h3>
<table>
    <tr><th>Call</th><th>Does</th></tr>
    <tr><td><span class="method get">GET</span><code>/api/connected-accounts</code></td><td>List participants. Filter with <code>?type=recipient</code>.</td></tr>
    <tr><td><span class="method get">GET</span><code>/api/connected-accounts/{id}</code></td><td>One participant</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/connected-accounts/{id}/sync</code></td><td>Refresh status from the processor (normally automatic)</td></tr>
    <tr><td><span class="method get">GET</span><code>/api/connected-accounts/{id}/dashboard</code></td><td>Everything a participant can see about their money, for showing in your product: onboarding state, each share they hold, balance and payouts</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/connected-accounts/{id}/account-session</code></td><td>A short-lived secret for the processor's embedded components, so participants can update bank details inside your product</td></tr>
</table>

<h2 id="rules">Release rules</h2>
<p>A rule answers three questions: <strong>when</strong> your provider releases money (its condition), <strong>how much</strong> (its release percentage) and <strong>whose</strong> (every participant, or the roles it names).</p>
<table>
    <tr><th>Field</th><th>Required</th><th>Meaning</th></tr>
    <tr><td><code>name</code></td><td>Yes</td><td>Your label. Recorded on every release the rule instructs, so make it explain the decision, e.g. "Delivery confirmed: release the shipment".</td></tr>
    <tr><td><code>condition_type</code></td><td>Yes</td><td><code>milestone</code>, <code>elapsed_days</code>, <code>manual_approval</code> or <code>buyer_confirmation</code></td></tr>
    <tr><td><code>milestone</code></td><td>For milestones</td><td>Any name up to 64 characters, e.g. <code>shipped</code>, <code>delivered</code>, <code>inspected</code></td></tr>
    <tr><td><code>confirmed_by</code></td><td>No</td><td>Only count the milestone when this party confirms it, e.g. <code>freight</code></td></tr>
    <tr><td><code>days</code></td><td>For timers</td><td>Days after the payment is received, 1 to 89</td></tr>
    <tr><td><code>release_percentage</code></td><td>No</td><td>How much of each share to release, 1–100. Default 100. Capped at what is still held, so 60% then 60% releases 100%, not 120%.</td></tr>
    <tr><td><code>parties</code></td><td>No</td><td>Only release these roles' shares, e.g. <code>["manufacturer"]</code>. Leave out to release every share.</td></tr>
    <tr><td><code>flow</code></td><td>No</td><td>Only apply to holds opened with the same flow, e.g. <code>import</code></td></tr>
    <tr><td><code>priority</code></td><td>No</td><td>Lower runs first; default 100</td></tr>
</table>

<h3>Which rule fires</h3>
<p>When an event happens, Peppa looks at your active rules for that condition, lowest priority first, and uses the first that has the same flow as the hold (or none), names this milestone, was confirmed by the named party if it requires one, and has not already released this hold. If none applies, your provider releases nothing and the hold's event trail says why. A missing rule is never silent.</p>
<p>A milestone rule fires once per hold: if the same milestone is reported twice, your provider does not pay twice. Conditions do not combine within one rule; to require two things, release in stages.</p>

<h3>Patterns</h3>
<p><strong>Staged release.</strong> Pay the manufacturer on shipment and everyone else on delivery:</p>
<pre><code>@verbatim[
  { "name": "Shipped: release the manufacturer", "condition_type": "milestone",
    "milestone": "shipped", "parties": ["manufacturer"] },
  { "name": "Delivered: release everyone else", "condition_type": "milestone",
    "milestone": "delivered", "confirmed_by": "freight" }
]@endverbatim</code></pre>
<p><strong>Timer fallback.</strong> Make sure money held by your provider never waits beyond the latest release date:</p>
<pre><code>@verbatim{ "name": "30 days after payment: release everything",
  "condition_type": "elapsed_days", "days": 30, "priority": 500 }@endverbatim</code></pre>
<p><strong>Services and projects.</strong> Milestones are not only for goods: <code>design_approved</code>, <code>phase_1_signed_off</code> or <code>go_live</code>, confirmed by the client, work the same way.</p>

<h3>Endpoints</h3>
<table>
    <tr><td><span class="method post">POST</span><code>/api/settlement-rules</code></td><td>Create a rule. A milestone rule without <code>milestone</code>, a timer without <code>days</code>, or <code>days</code> of 90 or more is refused with 422.</td></tr>
    <tr><td><span class="method get">GET</span><code>/api/settlement-rules</code></td><td>All rules, in priority order</td></tr>
    <tr><td><span class="method put">PUT</span><code>/api/settlement-rules/{id}</code></td><td>Change any field; applies to future releases</td></tr>
    <tr><td><span class="method delete">DELETE</span><code>/api/settlement-rules/{id}</code></td><td>Deactivate. Holds it already released keep the record of why.</td></tr>
</table>

<h2 id="holds">Holds</h2>
<p>A hold is one payment. You address it by your own reference.</p>
<p><span class="method post">POST</span><code>/api/holds</code></p>
<table>
    <tr><th>Field</th><th>Required</th><th>Notes</th></tr>
    <tr><td><code>funding</code></td><td>Yes</td><td><code>split</code> (card) or <code>bank_transfer</code></td></tr>
    <tr><td><code>reference</code></td><td>Yes</td><td>Your reference. Unique per merchant.</td></tr>
    <tr><td><code>amount</code></td><td>Yes</td><td>Major units</td></tr>
    <tr><td><code>currency</code></td><td>Yes</td><td>e.g. <code>GBP</code></td></tr>
    <tr><td><code>split</code></td><td>Yes</td><td>How the payment is divided. See <a href="#split">the split</a>.</td></tr>
    <tr><td><code>parties</code></td><td>If the split uses roles</td><td>Role → participant <code>account_id</code></td></tr>
    <tr><td><code>flow</code></td><td>No</td><td>Selects which rules apply</td></tr>
    <tr><td><code>on_expiry</code></td><td>No</td><td>If nothing has released it by <code>release_by</code>: <code>refund</code> (default) returns it to the payer; <code>release</code>: your provider pays every participant their remaining share</td></tr>
    <tr><td><code>payer_email</code></td><td>No</td><td>Card only: pre-fills the payment page</td></tr>
    <tr><td><code>success_url</code>, <code>cancel_url</code></td><td>Card only</td><td>Where the payer lands after paying or abandoning</td></tr>
</table>
<p>For a card hold the response carries a <code>payment_url</code>; send the payer there. For a vIBAN hold it carries <code>pay_to</code>: the account details to pay to. Either way the hold starts as <code>awaiting_payment</code> and becomes <code>held</code> when the money arrives.</p>
<p><strong>Idempotent.</strong> Opening the same reference again returns the existing hold with <code>200</code>, so retries are safe.</p>
<p><strong>Refused</strong> with <code>422</code> if the split fails its checks, and <code>409</code> with a <code>blockers</code> list if a participant is missing, is not yours, or cannot take a share yet. A short payment is never accepted: the hold stays <code>awaiting_payment</code> and the event trail records what arrived.</p>

<h3>Get and list holds</h3>
<p><span class="method get">GET</span><code>/api/holds/{reference}</code> returns the hold with every share, every movement of money and the full event trail. <span class="method get">GET</span><code>/api/holds</code> lists them; filter with <code>status</code>, <code>flow</code>, <code>expiring=1</code> (open holds within 7 days of <code>release_by</code>) and <code>per_page</code> (up to 100).</p>

<h2 id="split">The split</h2>
<p><code>split</code> is an ordered list. Each entry has a <code>to</code> and exactly one way of sizing the share:</p>
<table>
    <tr><th>Field</th><th>Meaning</th></tr>
    <tr><td><code>to</code></td><td>A role (filled by <code>parties</code>), a participant ID used directly, or <code>platform</code> for your own fee, which is never paid out to anyone</td></tr>
    <tr><td><code>percentage</code></td><td>A percentage of the payment, up to 4 decimal places</td></tr>
    <tr><td><code>amount</code></td><td>A fixed amount</td></tr>
    <tr><td><code>remainder</code></td><td><code>true</code> takes whatever is left. At most one.</td></tr>
</table>
<p>Fixed amounts and percentages are taken first; the remainder gets the rest. Each <code>to</code> appears once; percentages total no more than 100; either one entry takes the remainder or percentages total exactly 100; at most 20 entries. Shares are calculated in the currency's smallest unit and always add up to the payment exactly: GBP 100.00 split 33.33% / 33.33% / remainder gives 33.33, 33.33 and 33.34.</p>
<pre><code>@verbatim"split": [
  { "to": "manufacturer", "percentage": 65 },
  { "to": "freight",      "amount": 5000 },
  { "to": "customs",      "amount": 2000 },
  { "to": "tax",          "percentage": 10 },
  { "to": "supplier",     "remainder": true }
]@endverbatim</code></pre>

<h2 id="statuses">Hold statuses</h2>
<table>
    <tr><td><code>awaiting_payment</code></td><td>Opened; the payer has not paid (in full) yet</td></tr>
    <tr><td><code>held</code></td><td>Paid; the money is held</td></tr>
    <tr><td><code>part_released</code></td><td>Some shares, or parts of shares, have been released</td></tr>
    <tr><td><code>released</code></td><td>Everything has been released</td></tr>
    <tr><td><code>disputed</code></td><td>Frozen; no rule fires until the dispute is resolved</td></tr>
    <tr><td><code>refunded</code></td><td>Returned to the payer</td></tr>
</table>

<h2 id="release">Triggering a release</h2>
<table>
    <tr><th>Call</th><th>Fires</th></tr>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/milestones</code><br><code>{ "milestone": "delivered", "confirmed_by": "freight", "actor": "freight:rotterdam" }</code></td><td>Your milestone rules</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/approve</code><br><code>{ "actor": "ops:jane" }</code></td><td>Your manual-approval rule</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/confirm</code></td><td>Your buyer-confirmation rule</td></tr>
    <tr><td>Nothing: Peppa checks hourly</td><td>Your timer rules</td></tr>
</table>
<h3>Where milestones come from</h3>
<p>Peppa does not watch carriers, inspectors or your customers itself: your platform tells Peppa when a milestone has happened. How your platform learns it is up to you, and any of these work:</p>
<ul>
    <li><strong>Automatically, from an upstream system</strong>: a carrier's tracking webhook saying "delivered", an inspection app recording a sign-off, or your own order system marking an order complete. Your system then calls the milestones endpoint.</li>
    <li><strong>By a person in your product</strong>: a buyer pressing "I received it", or a carrier confirming in a portal you give them.</li>
    <li><strong>By your team, by hand</strong>: from the hold's page in the Peppa dashboard, with one click per milestone. No integration needed.</li>
</ul>
<p>The event trail records who reported each milestone and when, whichever route it came by.</p>
<p><code>confirmed_by</code> and <code>actor</code> are recorded as you send them. Peppa authenticates your platform, not the individual party, so report a confirmation only once your own system has verified who gave it.</p>
<p><strong>What a release does:</strong> it picks the shares the rule covers and works out how much of each to release; checks every one of those participants can be paid, and if any cannot, releases nothing and lists every problem; records the release; then your provider pays each participant. Each payment appears under <code>movements</code> on the hold with status <code>paid</code>, <code>pending</code> or <code>failed</code>. A payout your provider failed to make is retried automatically every hour, with the same idempotency key, so it can never pay twice. To retry at once: <span class="method post">POST</span><code>/api/holds/{reference}/transfers/retry</code>.</p>

<h2 id="disputes">Disputes and refunds</h2>
<table>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/dispute</code><br><code>{ "reason": "Container short-shipped", "actor": "importer:ap" }</code></td><td>Freezes the hold. No rule fires and no timer releases it. <code>release_by</code> does not move.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/dispute/resolve</code><br><code>{ "outcome": "resume", "actor": "ops:jane" }</code></td><td><code>release</code> pays every remaining share; <code>refund</code> returns everything still held; <code>resume</code> unfreezes it and rules apply again. 409 if the hold is not disputed.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/holds/{reference}/refund</code><br><code>{ "amount": 4000, "reason": "40 cartons missing" }</code></td><td>Refunds part or all of what is still held, taken from every share in proportion to what each has left. Omit <code>amount</code> to refund everything. Money your provider has already paid out cannot be refunded through Peppa.</td></tr>
</table>
<p>To settle a dispute partly each way, refund the agreed amount first, then resolve with <code>release</code>.</p>

<h2 id="limits">Limits</h2>
<p>Funds cannot be locked indefinitely. Every hold has a <code>release_by</code> date. For card holds it is set by the payment processor and the participants' countries: 90 days in the UK, EU and most countries, 2 years in the US, 10 days in Thailand. For vIBAN holds it is 90 days from payment by default (see <a href="{{ route('docs', ['page' => 'vibans']) }}#limits">why</a>). Two days before <code>release_by</code>, a hold that is still open is settled by its <code>on_expiry</code> instruction. A disputed hold is not settled automatically: it is flagged for a decision, so resolve disputes well before the date.</p>

<h2 id="events">Event types</h2>
<p>Every hold keeps a trail of what happened, who caused it and when.</p>
<table>
    <tr><td><code>payment_requested</code></td><td>A hold is opened</td></tr>
    <tr><td><code>held</code></td><td>The payment arrived and is held</td></tr>
    <tr><td><code>payment_rejected</code></td><td>A payment arrived short, in the wrong currency, or did not succeed</td></tr>
    <tr><td><code>milestone_reached</code></td><td>A milestone was reported (note: the milestone)</td></tr>
    <tr><td><code>approved</code></td><td>Manual approval was given</td></tr>
    <tr><td><code>released</code></td><td>A rule or resolution released money (note: the rule or reason)</td></tr>
    <tr><td><code>release_blocked</code></td><td>Something happened but no rule applied (note: why)</td></tr>
    <tr><td><code>release_failed</code></td><td>A release was refused before any money moved (note: every problem)</td></tr>
    <tr><td><code>payout_failed</code></td><td>A payment could not be made and will be retried</td></tr>
    <tr><td><code>dispute_raised</code> / <code>dispute_resolved</code></td><td>A dispute was opened or settled</td></tr>
    <tr><td><code>refunded</code> / <code>refund_incomplete</code></td><td>Money was returned to the payer / part of a refund could not be made</td></tr>
    <tr><td><code>expiry_warning</code></td><td>A disputed hold is near its latest release date</td></tr>
</table>

<h3>Single-account holds</h3>
<p>Where a payment only ever goes to one party, it can be charged directly on that party's own processor account instead of split. Create the account with <code>"type": "holding"</code>, then record the payment with <code>POST /api/holds</code> sending <code>reference</code>, <code>connected_account_id</code>, <code>amount</code>, <code>currency</code> and <code>payment_intent_id</code>. The same rules apply, except rules that name <code>parties</code>, which only apply to split holds.</p>

<h2 id="example">End-to-end example</h2>
<p>An importer pays USD 100,000 for a shipment. Your provider pays nothing out until the freight forwarder confirms delivery.</p>
<p><strong>1. Once: create the rule</strong></p>
<pre><code>curl -X POST "{{ $base }}/api/settlement-rules" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{ "name": "Delivery confirmed: release the shipment",
        "condition_type": "milestone", "milestone": "delivered", "confirmed_by": "freight" }@endverbatim'</code></pre>
<p><strong>2. Per payment: open the hold</strong></p>
<pre><code>curl -X POST "{{ $base }}/api/holds" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{
    "funding": "split", "reference": "PO-2026-0412", "amount": 100000, "currency": "USD",
    "split": [
      { "to": "manufacturer", "percentage": 65 }, { "to": "freight", "amount": 5000 },
      { "to": "customs", "amount": 2000 }, { "to": "tax", "percentage": 10 },
      { "to": "supplier", "remainder": true }
    ],
    "parties": { "manufacturer": "acct_1Mf…", "freight": "acct_1Fr…", "customs": "acct_1Cu…",
                 "tax": "acct_1Tx…", "supplier": "acct_1Su…" },
    "success_url": "https://your-platform.example/paid",
    "cancel_url": "https://your-platform.example/cancel"
  }@endverbatim'</code></pre>
<p>Send the payer to the <code>payment_url</code> in the response.</p>
<p><strong>3. When the forwarder confirms delivery</strong></p>
<pre><code>curl -X POST "{{ $base }}/api/holds/PO-2026-0412/milestones" \
  -H "Authorization: Bearer $API_KEY" -H "Content-Type: application/json" \
  -d '@verbatim{ "milestone": "delivered", "confirmed_by": "freight", "actor": "freight:rotterdam" }@endverbatim'</code></pre>
<p>The response shows status <code>released</code> and five payouts: 65,000 / 5,000 / 2,000 / 10,000 / 18,000 USD.</p>
<p><strong>4. Any time: check where the money is</strong></p>
<pre><code>curl "{{ $base }}/api/holds/PO-2026-0412" -H "Authorization: Bearer $API_KEY"</code></pre>
@endsection
