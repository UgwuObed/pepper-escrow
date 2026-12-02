@extends('docs.layout')
@section('toc')
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#what">What Peppa does</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#which">Which product to use</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#start">Getting started</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#auth">Authentication</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#conventions">Conventions</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#errors">Responses and errors</a></li>
    <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#testing">Testing</a></li>
@endsection
@section('content')

<h2 id="what">What Peppa does</h2>
<p>Peppa decides who gets paid, how much, and when — based on the conditions you set. When those conditions are met, Peppa instructs your chosen payment provider to release the funds: to one party or many, all at once or in stages, in fixed amounts or percentages. Peppa never holds your money and never moves it — your provider does that, on Peppa's instruction.</p>
<p>A buyer pays. Your provider holds the funds. Something happens that your rules care about: goods are shipped, a carrier confirms delivery, an inspector signs off, a number of days pass, or your team approves. Peppa then instructs your provider to release the money, and records exactly which rule decided it and why.</p>
<p>You can use Peppa through its API, or from the merchant dashboard without writing any code.</p>

<h2 id="which">Which product to use</h2>
<table>
    <tr><th>You want to…</th><th>Use</th><th>Guide</th></tr>
    <tr><td>Have your provider hold a payment and release it to one or more parties when your conditions are met (international, GBP / EUR / USD)</td><td>Conditional settlements</td><td><a href="{{ route('docs', ['page' => 'conditional-settlements']) }}">Conditional settlements</a></td></tr>
    <tr><td>Let a payer pay that hold by bank transfer, into an account or IBAN that belongs to that payment alone</td><td>Traceable incoming payments (vIBANs)</td><td><a href="{{ route('docs', ['page' => 'vibans']) }}">Traceable incoming payments</a></td></tr>
    <tr><td>Hold a naira payment between a buyer and a seller in Nigeria until the seller delivers, paid by card or bank transfer</td><td>P2P conditional payments (Nigeria)</td><td><a href="{{ route('docs', ['page' => 'p2p-nigeria']) }}">P2P conditional payments</a></td></tr>
    <tr><td>Do any of this without code</td><td>Merchant dashboard</td><td><a href="{{ route('docs', ['page' => 'dashboard']) }}">Using the dashboard</a></td></tr>
</table>

<h2 id="start">Getting started</h2>
<ol>
    <li><strong>Create a merchant account</strong> at <a href="{{ route('merchant.register') }}">{{ $base }}/merchant/register</a>.</li>
    <li><strong>Copy your API key</strong> from the dashboard: <em>API Keys</em>. Keep it secret: anyone with it can act on your account.</li>
    <li><strong>Add your participants</strong>: the people and companies your provider pays out to on your instruction.</li>
    <li><strong>Create release rules</strong>: what tells your provider to release money, how much, and to whom.</li>
    <li><strong>Open a hold</strong> for each payment and send the payer to pay it.</li>
    <li><strong>Report milestones</strong> as they happen. Your rules do the rest.</li>
</ol>
<p>Your base URL is:</p>
<pre><code>{{ $base }}</code></pre>

<h2 id="auth">Authentication</h2>
<p>Every API request carries your API key as a bearer token:</p>
<pre><code>Authorization: Bearer YOUR_API_KEY</code></pre>
<p>Keys belong to one merchant. A request can only see and act on that merchant's participants, rules and holds. Anything else returns <code>404</code>, as if it did not exist. If your key leaks, regenerate it from <em>API Keys</em> in the dashboard; the old one stops working at once.</p>

<h2 id="conventions">Conventions</h2>
<table>
    <tr><th>Item</th><th>Convention</th></tr>
    <tr><td>Format</td><td>JSON request and response bodies. Send <code>Content-Type: application/json</code>.</td></tr>
    <tr><td>Amounts</td><td>Major units as numbers: <code>1250.50</code> is one thousand two hundred and fifty pounds and fifty pence.</td></tr>
    <tr><td>Currencies</td><td>ISO 4217 codes such as <code>GBP</code>, <code>EUR</code>, <code>USD</code>, <code>NGN</code>.</td></tr>
    <tr><td>References</td><td>You choose each hold's reference (your order, invoice or contract number) and use it in every later call. You never need to store an ID of ours.</td></tr>
    <tr><td>Timestamps</td><td>ISO 8601 with offset, e.g. <code>2026-11-02T09:30:00+00:00</code>.</td></tr>
</table>

<h2 id="errors">Responses and errors</h2>
<p>Conditional settlements and vIBANs (holds, participants, rules) use this envelope:</p>
<pre><code>@verbatim{ "status": "success", "data": { … } }
{ "status": "error", "message": "What went wrong, in words" }@endverbatim</code></pre>
<table>
    <tr><th>Code</th><th>Meaning</th></tr>
    <tr><td><code>200</code> / <code>201</code></td><td>Succeeded / created</td></tr>
    <tr><td><code>401</code></td><td>Missing or invalid API key</td></tr>
    <tr><td><code>404</code></td><td>Not found, or belongs to another merchant</td></tr>
    <tr><td><code>409</code></td><td>The current state does not allow this, e.g. releasing a disputed hold, or a participant who is not ready. <code>message</code> says why.</td></tr>
    <tr><td><code>422</code></td><td>Validation failed. <code>message</code> names the field and the problem.</td></tr>
    <tr><td><code>500</code></td><td>Unexpected error. Safe to retry: opening a hold and every movement of money are idempotent.</td></tr>
</table>
<div class="note">The P2P conditional payments API (Nigeria) predates this and uses a different envelope: <code>ResponseStatus</code>, <code>ResponseCode</code> and <code>ResponseMessage</code>. Check <code>ResponseCode</code>, not only the HTTP status: a validation error there comes back as HTTP 200 with <code>ResponseCode: 400</code>. See <a href="{{ route('docs', ['page' => 'p2p-nigeria']) }}">P2P conditional payments</a>.</div>

<h2 id="testing">Testing</h2>
<p>Every call in these docs can be tried in Postman. Signed in to the dashboard, open <em>API Docs</em> and download the Postman collection and environment; they come with your base URL and key filled in.</p>
<p>Ask us for a test environment: it runs against the payment providers' test systems, so no real money moves and you can try every flow end to end. In a test environment, a vIBAN hold's page in the dashboard has a <em>Simulate payer's transfer</em> button that sends the payment for you.</p>
@endsection
