@extends('docs.layout')
@section('toc')
    @foreach (['setup' => 'Setting up', 'events' => 'Events', 'format' => 'What you receive', 'verify' => 'Verifying', 'holds' => 'Holds', 'testing' => 'Testing'] as $id => $label)
        <li><a class="block px-3 py-1 text-gray-600 hover:text-gray-900" href="#{{ $id }}">{{ $label }}</a></li>
    @endforeach
@endsection
@section('content')

<h2 id="setup">Setting up</h2>
<p>In the dashboard, open <strong>Settings</strong> and enter your <em>webhook URL</em> and a <em>webhook secret</em> of your choosing. Peppa then sends an HTTPS <code>POST</code> to that URL when the events below happen. You can also set <code>webhook_url</code> with <span class="method put">PUT</span><code>/api/client/config</code>.</p>
<p>Respond with any <code>2xx</code> status to acknowledge it.</p>

<h2 id="events">Events</h2>
<table>
    <tr><th>Event</th><th>Sent when</th></tr>
    <tr><td><code>payment.received</code></td><td>A buyer's payment for a P2P conditional payment (Nigeria) has been confirmed</td></tr>
    <tr><td><code>settlement.completed</code></td><td>A settlement of your released P2P payments has been paid to your bank account by your provider</td></tr>
</table>
<p>Each event can also send an email. Under <strong>Advanced</strong> you can switch payment, release, dispute and settlement notifications on or off.</p>

<h2 id="format">What you receive</h2>
<p>Headers:</p>
<pre><code>Content-Type: application/json
X-Pepper-Event: payment.received
X-Pepper-Timestamp: 2026-11-18T10:45:02+00:00
X-Pepper-Signature: 5f2b…   (hex HMAC-SHA256 of the body)</code></pre>
<p>Body:</p>
<pre><code>@verbatim{
  "event": "payment.received",
  "timestamp": "2026-11-18T10:45:02+00:00",
  "data": { … details of the transaction … }
}@endverbatim</code></pre>

<h2 id="verify">Verifying</h2>
<p>Anyone can post to your URL, so check the signature before acting on a webhook. Compute an HMAC-SHA256 of the <strong>raw request body</strong> with your webhook secret and compare it to <code>X-Pepper-Signature</code>:</p>
<pre><code>@verbatim// PHP
$expected = hash_hmac('sha256', file_get_contents('php://input'), $webhookSecret);
if (!hash_equals($expected, $_SERVER['HTTP_X_PEPPER_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit;
}

// Node.js
const expected = crypto.createHmac('sha256', webhookSecret).update(rawBody).digest('hex');
if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(req.get('X-Pepper-Signature') || ''))) {
  return res.sendStatus(401);
}@endverbatim</code></pre>

<h2 id="holds">Holds</h2>
<p>Holds (conditional settlements and vIBANs) do not send webhooks yet. To know when your provider has paid a hold, or released it, check it with <span class="method get">GET</span><code>/api/holds/{reference}</code>: when the payer returns to your site, on a schedule, or before acting on it. Its <code>status</code>, <code>movements</code> and event trail are always current.</p>

<h2 id="testing">Testing</h2>
<p><span class="method post">POST</span><code>/api/client/notifications/test-webhook</code> sends a test event to your URL. <span class="method get">GET</span><code>/api/client/notifications/logs</code> shows every notification sent, with the response your server gave.</p>
@endsection
