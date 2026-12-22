<?php

namespace App\Http\Controllers;

use App\Domain\Payments\DealPayoutService;
use App\Domain\Payments\EscrowService;
use App\Enums\PayoutMethod as PayoutRail;
use App\Http\Requests\StorePayoutMethodRequest;
use App\Models\Deal;
use App\Models\Payout;
use App\Models\PayoutMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Deal payout page — MERGED Lane C + Lane K.
 *
 * Lane C: escrow payouts (queued payouts, saved bKash/Nagad/bank methods,
 * per-payout receipt confirmation through the escrow hold).
 * Lane K: payout RAIL selection (escrow / P2P / crypto / direct bank,
 * record + route only, no live money) and creator receipt confirmation
 * that closes a NON-escrow deal as paid_out.
 *
 * NOTE the two PayoutMethod classes: App\Models\PayoutMethod is the saved
 * bKash/Nagad/bank method row; App\Enums\PayoutMethod (imported here as
 * PayoutRail) is the rail enum. They are different things on purpose.
 */
class DealPayoutController extends Controller
{
    public function show(Request $request, Deal $deal): View
    {
        $this->authorize('viewPayout', $deal);

        $deal->load(['payouts.method', 'payouts.milestone', 'escrowHolds']);
        // Eager-load the campaign up front: strict mode forbids lazy-loading it later (Lane K).
        $deal->loadMissing('campaign');

        return view('deals.payout', [
            'deal' => $deal,
            'user' => $request->user(),
            'payouts' => $deal->payouts,
            'methods' => $request->user()->payoutMethods()->latest()->get(),
            'railMethods' => PayoutRail::cases(),
            'selected' => $deal->payoutMethod(),
        ]);
    }

    public function storeMethod(StorePayoutMethodRequest $request, Deal $deal): RedirectResponse
    {
        $this->authorize('viewPayout', $deal);
        $data = $request->validated();
        $user = $request->user();

        // One bKash number = one person: block if the other party uses the same number on this deal.
        $hash = PayoutMethod::hashFor($data['type'], $data['account_ref']);
        $other = $deal->isBrand($user) ? $deal->creator : $deal->brand;
        if ($other->payoutMethods()->where('account_ref_hash', $hash)->exists()) {
            return back()->withErrors(['account_ref' => 'This payout number is already used by the other party on this deal.']);
        }

        // Double-submit guard: the same method again returns the existing
        // row (the DB unique would otherwise 500, after the default-clear
        // below had already run and left the user with no default).
        $existing = $user->payoutMethods()
            ->where('type', $data['type'])->where('account_ref_hash', $hash)->first();
        if ($existing !== null) {
            if ($request->boolean('is_default') && ! $existing->is_default) {
                $user->payoutMethods()->update(['is_default' => false]);
                $existing->forceFill(['is_default' => true])->save();
            }
            $deal->payouts()->where('user_id', $user->id)->whereNull('payout_method_id')->update(['payout_method_id' => $existing->id]);

            return redirect()->route('deals.payout', $deal)->with('status', 'Payout method saved.');
        }

        if ($request->boolean('is_default')) {
            $user->payoutMethods()->update(['is_default' => false]);
        }

        $method = $user->payoutMethods()->create([
            'type' => $data['type'],
            'label' => $data['label'] ?? null,
            'account_ref' => $data['account_ref'],
            'account_ref_hash' => $hash,
            'is_default' => $request->boolean('is_default'),
        ]);

        // Attach the method to any queued payouts for this deal that lack one.
        $deal->payouts()->where('user_id', $user->id)->whereNull('payout_method_id')->update(['payout_method_id' => $method->id]);

        return redirect()->route('deals.payout', $deal)->with('status', 'Payout method saved.');
    }

    /** Lane K: choose the payout rail for this deal (record + route only). */
    public function update(Request $request, Deal $deal, DealPayoutService $service): RedirectResponse
    {
        $this->authorize('selectPayoutRail', $deal);

        $data = $request->validate([
            'payout_method' => ['required', Rule::enum(PayoutRail::class)],
            'payout_channel' => ['required', 'string', 'max:40'],
            'wallet_address' => ['nullable', 'string', 'max:255'],
            'account_reference' => ['nullable', 'string', 'max:255'],
            'network' => ['nullable', 'string', 'max:60'],
            'risk_acknowledged' => ['required', 'accepted'],
        ]);

        $method = PayoutRail::from($data['payout_method']);
        $details = array_filter([
            'wallet_address' => $data['wallet_address'] ?? null,
            'account_reference' => $data['account_reference'] ?? null,
            'network' => $data['network'] ?? null,
        ]);

        $previousMethod = $deal->payoutMethod()->value;
        try {
            $service->selectMethod($deal, $method, $data['payout_channel'], $details);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors(['payout_method' => $e->getMessage()])->withInput();
        }

        // H2: rail changes are money decisions — log them (the admin audit
        // log needs an Admin actor, so marketplace rail changes go to the
        // application log with the deal and actor attached).
        Log::info('deal.payout_rail_changed', [
            'deal_id' => $deal->id,
            'actor_user_id' => $request->user()->id,
            'previous_method' => $previousMethod,
            'method' => $method->value,
            'channel' => $data['payout_channel'],
            'guarantee_applies' => $method->guaranteeApplies(),
        ]);

        return redirect()->route('deals.payout', $deal)->with('status', "Payout method set to {$method->label()}.");
    }

    /** Lane C: confirm receipt of one escrow payout (7-day hold flow). */
    public function confirm(Request $request, Deal $deal, Payout $payout, EscrowService $escrow): RedirectResponse
    {
        $this->authorize('confirmPayout', $deal);
        abort_unless($payout->deal_id === $deal->id, 404);

        try {
            $escrow->confirmReceipt($payout);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }

        return redirect()->route('deals.payout', $deal)->with('status', 'Receipt confirmed. Payout recorded.');
    }

    /**
     * Lane K: creator confirms receipt on a NON-escrow rail, closing the
     * deal as paid_out. Escrow deals cannot close this way.
     * Route name deals.payout.confirm (Lane K's route); Lane C's per-payout
     * route is deals.payouts.confirm.
     */
    public function confirmReceipt(Request $request, Deal $deal, DealPayoutService $service): RedirectResponse
    {
        $user = $request->user();

        if ($user === null || ((int) $deal->brand_user_id !== (int) $user->id && (int) $deal->creator_user_id !== (int) $user->id)) {
            abort(403);
        }

        try {
            $service->confirmReceipt($deal, $user);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }

        return redirect()->route('deals.payout', $deal)->with('status', 'Receipt confirmed. Deal closed as paid out.');
    }
}
