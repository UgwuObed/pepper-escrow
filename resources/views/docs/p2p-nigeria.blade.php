@extends('docs.layout')
@section('toc')
    @foreach (['overview' => 'Overview', 'responses' => 'Responses', 'card' => 'Paid by card', 'transfer' => 'Paid by bank transfer', 'lifecycle' => 'After payment', 'statuses' => 'Statuses', 'disputes' => 'Disputes', 'lookup' => 'Looking things up'] as $id => $label)
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')

<h2 id="overview">Overview</h2>
<p>A P2P conditional payment holds a naira payment between a buyer (the customer) and a seller (the merchant) for an agreed period, then releases it to the seller once they have delivered, or refunds the buyer. The buyer pays by card, or by bank transfer into a virtual account opened for that payment.</p>
<p>All endpoints are under <code>{{ $base }}/api/escrow/</code> (a technical path kept so existing integrations keep working) and need your API key (<code>Authorization: Bearer YOUR_API_KEY</code>). Every request also carries <code>appid</code>, your app ID shown in the dashboard. <code>referenceid</code> is your reference for the transaction and must be unique.</p>

<h2 id="responses">Responses</h2>
<pre><code>@verbatim{ "ResponseStatus": "successful", "ResponseCode": 0, "ResponseMessage": { … } }@endverbatim</code></pre>
<p><code>ResponseCode</code> is <code>0</code> on success. On failure <code>ResponseStatus</code> starts with <code>Unsuccessful</code> and says why, e.g. <code>Unsuccessful: Referenceid already exist</code>. Validation errors return HTTP 200 with <code>ResponseCode: 400</code> and the field errors in <code>ResponseMessage</code>, so always check <code>ResponseCode</code>.</p>

<h2 id="card">Paid by card</h2>
<p><strong>1. Create the transaction and get a payment link</strong></p>
<p><span class="method post">POST</span><code>/api/escrow/Transaction/create_card</code></p>
<table>
    <tr><th>Field</th><th>Required</th><th>Notes</th></tr>
    <tr><td><code>appid</code>, <code>referenceid</code></td><td>Yes</td><td>Your app ID and your unique reference</td></tr>
    <tr><td><code>amount</code>, <code>currency</code>, <code>country</code></td><td>Yes</td><td>e.g. <code>"250.00"</code>, <code>NGN</code>, <code>NG</code></td></tr>
    <tr><td><code>customer_email</code>, <code>merchant_email</code></td><td>Yes</td><td>Buyer and seller</td></tr>
    <tr><td><code>user_email</code></td><td>Yes</td><td>Who is making the request</td></tr>
    <tr><td><code>merchant_account_number</code>, <code>merchant_bank_code</code></td><td>Yes</td><td>The seller's bank account, for release. Bank codes: <code>GET /api/escrow/BankCodes</code>.</td></tr>
    <tr><td><code>peppfees</code></td><td>Yes</td><td>The fee for this payment</td></tr>
    <tr><td><code>startdate</code>, <code>enddate</code></td><td>Yes</td><td>The period the payment is held for, e.g. <code>2026-11-18</code> to <code>2026-12-02</code></td></tr>
    <tr><td><code>callback_url</code></td><td>Yes</td><td>Where the buyer returns after paying</td></tr>
    <tr><td><code>description</code>, <code>customer_name</code>, <code>merchant_name</code>, <code>customer_phone</code>, <code>merchant_phone</code></td><td>No</td><td></td></tr>
</table>
<p>The response includes <code>payment_url</code>. Send the buyer there. If the link cannot be created, the response is HTTP 502 with <code>payment_error</code>; the transaction exists, so fetch a link for it later (below) rather than creating a new one.</p>
<p><strong>2. Need a fresh link?</strong> <span class="method get">GET</span><code>/api/escrow/Transaction/getPaymentLink?appid=…&amp;referenceid=…&amp;callback_url=…</code></p>
<p><strong>3. Confirm payment.</strong> When the buyer lands on your <code>callback_url</code>, confirm with <span class="method get">GET</span><code>/api/escrow/Transaction/verify?appid=…&amp;referenceid=…</code>. Payment is also confirmed automatically when the card provider notifies Peppa. An underpayment or a different currency is never accepted.</p>

<h2 id="transfer">Paid by bank transfer</h2>
<p><strong>1. Create the transaction</strong></p>
<p><span class="method post">POST</span><code>/api/escrow/Transaction/create</code> with the same fields as above except <code>callback_url</code>, plus the buyer's bank account for refunds: <code>customer_account_number</code> and <code>customer_bank_code</code>.</p>
<p><strong>2. Give the buyer an account to pay into</strong></p>
<p><span class="method post">POST</span><code>/api/client/bank-transfer/assign</code></p>
<pre><code>@verbatim{ "transaction_code": "PEP-261118114309-EA5315D6", "gateway": "vfd" }@endverbatim</code></pre>
<p><code>transaction_code</code> is your <code>referenceid</code>. <code>gateway</code> is optional: <code>vfd</code>, <code>paystack</code> or <code>flutterwave</code>. The response gives the buyer's payment details:</p>
<pre><code>@verbatim{
  "status": "success",
  "data": {
    "account_number": "1234567890",
    "account_name": "Peppa / PEP-261118114309",
    "bank_name": "VFD Microfinance Bank",
    "amount": 250,
    "reference": "PEP-261118114309-EA5315D6",
    "expires_at": "2026-11-19T11:43:09+01:00"
  }
}@endverbatim</code></pre>
<p>When the buyer's transfer arrives, the transaction is marked paid automatically. An amount short of the transaction is not accepted.</p>
<p>To check a seller's bank details before you create a transaction: <span class="method post">POST</span><code>/api/banks/resolve</code> with <code>account_number</code> (10 digits) and <code>bank_code</code> returns the account name. <span class="method get">GET</span><code>/api/banks</code> lists banks.</p>

<h2 id="lifecycle">After payment</h2>
<p>Every call below takes <code>appid</code>, <code>referenceid</code>, <code>user_email</code> (who is acting) and <code>reasons</code> (why).</p>
<table>
    <tr><th>Call</th><th>Does</th></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/release</code></td><td>Releases the payment to the seller. Status becomes <code>Fulfilled</code>.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/stop</code></td><td>Stops the transaction (e.g. the buyer raises a problem). Status becomes <code>Flagged</code>.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/reqExtension</code></td><td>Asks for more time. Also send <code>new_date</code>.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/extend</code></td><td>Answers an extension request: <code>action</code> = <code>accept</code> (status back to <code>Open</code>) or anything else to decline (<code>Closed</code>).</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/reqRefund</code></td><td>Asks for a refund. Status becomes <code>Flagged</code>.</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Transaction/refund</code></td><td>Answers a refund request: <code>action</code> = <code>accept</code> (refunded, <code>Closed</code>) or anything else to decline (back to <code>Open</code>).</td></tr>
</table>
<p>A transaction that has been released, refunded or cancelled cannot be acted on again; the response says so.</p>

<h2 id="statuses">Statuses</h2>
<table>
    <tr><td><code>PaymentPending</code></td><td>Created for card payment; waiting for the buyer to pay</td></tr>
    <tr><td><code>PaymentFailed</code></td><td>The payment link could not be created or the payment failed</td></tr>
    <tr><td><code>Open</code></td><td>Active: within its holding period</td></tr>
    <tr><td><code>Flagged</code></td><td>Stopped, or a refund has been requested</td></tr>
    <tr><td><code>Fulfilled</code></td><td>Released to the seller</td></tr>
    <tr><td><code>Closed</code></td><td>Refunded, or an extension was declined</td></tr>
</table>

<h2 id="disputes">Disputes</h2>
<table>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Dispute/reportDispute</code></td><td><code>appid</code>, <code>referenceid</code>, your <code>dispute_referenceid</code>, <code>dispute_category</code>, <code>dispute_description</code>, and optionally <code>dispute_files</code> (JPEG, PNG, GIF, BMP or PDF up to 1 MB)</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Dispute/updateDispute</code></td><td>Change the category or description, or name an arbitrator (<code>arbitrator_name</code>, <code>arbitrator_profile</code>)</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Dispute/reportDisputeHearing</code></td><td>Record a hearing: <code>resolution_desc</code>, <code>sitting_date</code>, optional <code>next_sitting_date</code> and comments from each side</td></tr>
    <tr><td><span class="method post">POST</span><code>/api/escrow/Dispute/resolveDispute</code></td><td><code>final_resolution</code> and <code>resolution_date</code></td></tr>
    <tr><td><span class="method get">GET</span><code>/api/escrow/Dispute/getDispute</code></td><td>One dispute, by <code>referenceid</code> and <code>dispute_referenceid</code></td></tr>
    <tr><td><span class="method get">GET</span><code>/api/escrow/Dispute/getAllDispute</code></td><td>All your disputes</td></tr>
</table>

<h2 id="lookup">Looking things up</h2>
<table>
    <tr><td><span class="method get">GET</span><code>/api/escrow/Transaction/AppTranx/ByRef?appid=…&amp;referenceid=…&amp;user_email=…</code></td><td>One transaction</td></tr>
    <tr><td><span class="method get">GET</span><code>/api/escrow/Transaction/AppTranx?appid=…&amp;action=Open</code></td><td>Your transactions with a given status (<code>action</code> is the status)</td></tr>
    <tr><td><span class="method get">GET</span><code>/api/client/bank-transfer/accounts</code></td><td>Virtual accounts you have assigned</td></tr>
</table>
<p>To be told about payments and releases as they happen rather than polling, set a webhook URL. See <a href="{{ route('docs', ['page' => 'webhooks']) }}">Notifications</a>.</p>
@endsection
