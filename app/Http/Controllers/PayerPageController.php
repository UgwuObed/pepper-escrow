<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\SettlementHold;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * The page a payer is sent to for a bank-transfer hold: how much to pay,
 * where to, and with which reference. It notices the payment arriving on
 * its own.
 *
 * Public, but only through a signed link (the `signed` middleware), so a
 * hold's bank details cannot be found by walking ids.
 */
class PayerPageController extends Controller
{
    public function show(SettlementHold $hold): View
    {
        abort_unless($hold->isBankTransfer(), 404);

        return view('pay.show', [
            'hold' => $hold,
            'merchant' => Merchant::find($hold->merchant_id),
            'statusUrl' => \Illuminate\Support\Facades\URL::signedRoute('pay.status', ['hold' => $hold->id]),
        ]);
    }

    public function status(SettlementHold $hold): JsonResponse
    {
        abort_unless($hold->isBankTransfer(), 404);

        return response()->json([
            'paid' => $hold->status !== SettlementHold::STATUS_AWAITING_PAYMENT,
            'received' => $hold->amountReceived(),
            'amount' => (float) $hold->amount,
        ]);
    }
}
