<x-app-shell title="Payout — {{ $deal->reference }}">
    <div class="glass panel" style="padding:28px">
        <h1 style="font-size:22px">Payout — {{ $deal->reference }}</h1>
        <p class="mute">Money stays on hold for {{ config('trendstar.payout_hold_days') }} days after approval. No payout is released early.</p>
        @forelse ($payouts as $payout)
            <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line);margin-top:10px">
                <span>{{ \App\Support\Money::format((int) $payout->amount_minor, $deal->currency) }} · {{ ucfirst($payout->status) }}
                    @if ($payout->status === 'queued') — {{ $payout->holdDaysRemaining() }} days left @endif
                    @if ($payout->method) · {{ $payout->method->maskedAccount() }} @endif
                </span>
                @can('confirmPayout', $deal)
                    @if ($payout->isReleasable())
                        <form method="post" action="{{ route('deals.payouts.confirm', [$deal, $payout]) }}">@csrf<button class="btn or" type="submit">Confirm receipt</button></form>
                    @endif
                @endcan
            </div>
        @empty
            <p class="mute" style="margin-top:12px">No payouts yet. Payouts are created when the brand approves the draft.</p>
        @endforelse
        @error('payout')<div class="ferr">{{ $message }}</div>@enderror
    </div>

    {{-- Lane K: payout rail selection (record + route only, no live money). --}}
    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Payout method</h3>
        <p class="mute" style="margin-top:6px">Choose how the creator is paid for "{{ $deal->title }}". Amount: {{ \App\Support\Money::format((int) $deal->amount_minor, $deal->currency ?? 'BDT') }}. Commission and referral math are identical on every rail; only the route differs.</p>
        @if (session('status'))
            <div style="margin-top:12px">{{ session('status') }}</div>
        @endif
        <form method="POST" action="{{ route('deals.payout.update', $deal) }}" style="margin-top:16px">
            @csrf
            @method('PATCH')
            @foreach ($railMethods as $method)
                <label style="display:block;padding:12px 0;border-top:1px solid var(--line)">
                    <span class="row sb">
                        <span>
                            <input type="radio" name="payout_method" value="{{ $method->value }}" @checked($selected === $method)>
                            <strong>{{ $method->label() }}</strong>
                        </span>
                        @if ($method->guaranteeApplies())
                            <span class="pill gr">Guarantee applies</span>
                        @else
                            <span class="pill">No guarantee</span>
                        @endif
                    </span>
                    @if ($method->riskNote())
                        <span class="s" style="display:block;margin-top:6px">{{ $method->riskNote() }}</span>
                    @else
                        <span class="s" style="display:block;margin-top:6px">Money is held for 7 days after approval, then released. Covered by the TrendStar guarantee.</span>
                    @endif
                </label>
            @endforeach

            <div style="margin-top:12px">
                <label class="lbl" for="payout_channel">Payout channel</label>
                <select id="payout_channel" name="payout_channel" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;margin-top:6px">
                    @foreach (['escrow_hold' => 'Escrow hold', 'wise' => 'Wise', 'payoneer' => 'Payoneer Receiving Account', 'crypto_p2p' => 'Crypto P2P', 'bank_transfer' => 'Bank transfer', 'swift' => 'SWIFT wire'] as $value => $label)
                        <option value="{{ $value }}" @selected($deal->payout_channel === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="s" style="margin-top:6px">Allowed channels depend on the method: Escrow uses escrow hold; P2P uses Wise, Payoneer or bank transfer; Crypto uses Crypto P2P; Direct bank uses bank transfer or SWIFT.</div>
            </div>

            <div style="margin-top:12px">
                <label class="lbl" for="wallet_address">Wallet address (crypto only)</label>
                <input id="wallet_address" name="wallet_address" type="text" value="{{ old('wallet_address', $deal->payout_details['wallet_address'] ?? '') }}" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;margin-top:6px">
            </div>

            <div style="margin-top:12px">
                <label class="lbl" for="account_reference">Account reference (P2P / bank)</label>
                <input id="account_reference" name="account_reference" type="text" value="{{ old('account_reference', $deal->payout_details['account_reference'] ?? '') }}" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;margin-top:6px">
            </div>

            <div style="margin-top:12px">
                <label class="lbl" for="network">Network (crypto only)</label>
                <input id="network" name="network" type="text" value="{{ old('network', $deal->payout_details['network'] ?? '') }}" style="width:100%;padding:10px;border:1px solid var(--line);border-radius:8px;margin-top:6px">
            </div>

            <label style="display:block;margin-top:16px">
                <input type="checkbox" name="risk_acknowledged" value="1">
                I understand the guarantee and risk notes for the selected method.
            </label>

            <button class="btn or" type="submit" style="margin-top:16px">Save payout method</button>
        </form>

        @if ($deal->payoutMethod() !== \App\Enums\PayoutMethod::Escrow && $deal->status !== 'paid_out')
            <form method="POST" action="{{ route('deals.payout.confirm', $deal) }}" style="margin-top:16px">
                @csrf
                <h3>Creator receipt confirmation</h3>
                <p class="s" style="margin-top:6px">On non-escrow rails the creator confirms receipt here to close the deal as paid out. Escrow deals cannot close this way; the 7-day hold flow applies instead.</p>
                <button class="btn gh" type="submit" style="margin-top:12px">Confirm receipt and close deal</button>
            </form>
        @endif

        @if ($deal->status === 'paid_out')
            <div style="margin-top:16px">Paid out {{ $deal->paid_out_at?->toDateString() }}. The payout method can no longer be changed.</div>
        @endif
    </div>

    <div class="glass panel" style="margin-top:16px;padding:24px">
        <h3>Saved payout methods</h3>
        @forelse ($methods as $method)
            <div style="padding:8px 0;border-top:1px solid var(--line)">{{ $method->maskedAccount() }} @if ($method->is_default)<span class="pill gr">Default</span>@endif</div>
        @empty
            <p class="mute">No payout method saved yet.</p>
        @endforelse
        <form method="post" action="{{ route('deals.payout.method', $deal) }}" style="margin-top:16px">
            @csrf
            <div class="fld"><label for="type">Method</label>
                <select class="inp" id="type" name="type" required>
                    <option value="bkash">bKash</option>
                    <option value="nagad">Nagad</option>
                    <option value="bank">Bank</option>
                    <option value="paypal">PayPal</option>
                    <option value="wise">Wise</option>
                </select>
                @error('type')<div class="ferr">{{ $message }}</div>@enderror</div>
            <div class="fld"><label for="account_ref">Account (number or email)</label>
                <input class="inp" id="account_ref" name="account_ref" type="text" required>
                @error('account_ref')<div class="ferr">{{ $message }}</div>@enderror</div>
            <button class="btn or" type="submit">Save payout method</button>
        </form>
    </div>
</x-app-shell>
