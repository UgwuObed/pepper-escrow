@extends('docs.layout')
@section('toc')
    @foreach (['signin' => 'Signing in', 'participants' => 'Add participants', 'rules' => 'Set release rules', 'hold' => 'Open a hold', 'detail' => 'The hold page', 'other' => 'Other pages'] as $id => $label)
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')
<p>Everything in the API can be done from the merchant dashboard. This is the quickest way to try Peppa, and many merchants run on it without any integration.</p>

<h2 id="signin">Signing in</h2>
<p>Create an account at <a href="{{ route('merchant.register') }}">{{ $base }}/merchant/register</a>, then sign in at <a href="{{ route('merchant.login') }}">{{ $base }}/merchant/login</a>. The menu on the left has <strong>Holds</strong>, <strong>Participants</strong> and <strong>Release Rules</strong> at the top.</p>

<h2 id="participants">1. Add participants</h2>
<p>Open <strong>Participants</strong>. For each party your provider pays out to on your instruction, fill in:</p>
<ul>
    <li>a name you will recognise them by, their email and country;</li>
    <li>the name on their bank account;</li>
    <li>either a <strong>UK account</strong> (sort code and account number) or an <strong>IBAN</strong>.</li>
</ul>
<p>The details are checked when you press <em>Add participant</em>; a typo is caught there rather than when your provider pays them. Each participant shows as <em>Ready</em> once added.</p>

<h2 id="rules">2. Set release rules</h2>
<p>Open <strong>Release Rules</strong>. A rule says when your provider releases money, how much, and to whom. For example:</p>
<table>
    <tr><th>Name</th><th>Releases when</th><th>Only these roles</th></tr>
    <tr><td>Shipped: pay the manufacturer</td><td>milestone <code>shipped</code></td><td><code>manufacturer</code></td></tr>
    <tr><td>Delivered: pay everyone else</td><td>milestone <code>delivered</code></td><td><em>(empty: everyone)</em></td></tr>
    <tr><td>30 days: release everything</td><td>30 days after payment</td><td><em>(empty)</em></td></tr>
</table>
<p>The rule's name appears on every release it instructs, so write it as the reason. Without any rule, your provider never releases anything. You can deactivate a rule at any time; holds it already released keep the record.</p>

<h2 id="hold">3. Open a hold</h2>
<p>Open <strong>Holds</strong> and press <em>New hold</em>.</p>
<ol>
    <li>Enter your reference (order or invoice number), the amount and the currency.</li>
    <li>Under <em>Who gets what</em>, add a row per participant: a role name (e.g. <code>supplier</code>), how their share is sized (a percentage, a fixed amount, or whatever remains) and who is paid. A live preview shows each share.</li>
    <li>Choose what happens if nothing tells your provider to release the money in time: refund the payer, or pay everyone.</li>
    <li>Press <em>Open hold</em>.</li>
</ol>

<h2 id="detail">4. The hold page</h2>
<p>Each hold has its own page with everything about it:</p>
<ul>
    <li><strong>Payer pays to</strong>: the account details opened for this payment, the reference, and the <em>payer link</em>. Copy the link and send it to the payer: it shows them what to pay and confirms when it arrives.</li>
    <li><strong>Money</strong>: received, released, refunded, still held, and the latest release date.</li>
    <li><strong>Actions</strong> (once paid): report a milestone, with one-click buttons for the milestones your rules use; approve; raise a dispute; refund the payer. When a hold is disputed, choose to resume it, release everything or refund everything.</li>
    <li><strong>Who gets what</strong>: each participant's share and how much of it your provider has released and paid out.</li>
    <li><strong>Money movements</strong>: every payment made, with the bank's reference.</li>
    <li><strong>Why this money moved</strong>: the full timeline, including which rule decided what.</li>
</ul>
<p>The page updates by itself when the payment arrives.</p>
<div class="note">In a test environment, the hold page has a <em>Simulate payer's transfer</em> button that sends the payment from a test account, so you can watch a hold go from awaiting payment to held, then release it, without real money.</div>

<h2 id="other">Other pages</h2>
<table>
    <tr><td><strong>API Keys</strong></td><td>Your key for the API, and regenerating it</td></tr>
    <tr><td><strong>API Docs</strong></td><td>Quick-start for the API and the Postman collection, with your key filled in</td></tr>
    <tr><td><strong>Transactions</strong>, <strong>Bank Transfer</strong></td><td>Naira P2P conditional payments and the virtual accounts assigned to them (see <a href="{{ route('docs', ['page' => 'p2p-nigeria']) }}">P2P conditional payments (Nigeria)</a>)</td></tr>
    <tr><td><strong>Wallets</strong>, <strong>Plans</strong>, <strong>Subscriptions</strong>, <strong>Rewards</strong>, <strong>Listing Fees</strong>, <strong>Commission Rules</strong></td><td>Optional tools for platforms: customer wallets, recurring billing, loyalty rewards and fees</td></tr>
    <tr><td><strong>Settlements</strong>, <strong>Revenue</strong></td><td>Payouts your provider makes of released P2P payments to your bank account, and your earnings</td></tr>
    <tr><td><strong>Settings</strong>, <strong>Advanced</strong></td><td>Your profile, webhook URL and secret, payment provider, hold periods and settlement schedule</td></tr>
</table>
@endsection
