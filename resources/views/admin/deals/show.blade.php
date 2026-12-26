<x-admin-page :title="'Deal '.$deal->reference" label="Admin · Deal controls" :heading="'Deal '.$deal->reference">
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <div class="row sb"><h3>{{ $deal->title }}</h3><span class="pill blue">{{ $deal->status }}</span></div>
            @foreach ([
                'Brand' => $deal->brand?->name ?? '—',
                'Creator' => $deal->creator?->name ?? '—',
                'Campaign' => $deal->campaign?->title ?? '—',
                'Amount' => \App\Support\Money::format((int) $deal->amount_minor, $deal->currency),
                'Funded' => $deal->funded_at?->format('d M Y, H:i') ?? '—',
                'Hold release' => $deal->payout_release_at?->format('d M Y, H:i') ?? '—',
            ] as $label => $value)
                <div class="row sb" style="padding:10px 0;border-top:1px solid var(--line);gap:12px"><span class="mute">{{ $label }}</span><span class="sm b" style="text-align:right">{{ $value }}</span></div>
            @endforeach
            <p class="xs mute" style="margin-top:10px">
                <a href="{{ route('admin.monitor.show', $deal) }}">Open in monitor</a>
                @if ($deal->brand) · <a href="{{ route('admin.users.show', $deal->brand) }}">Brand account</a>@endif
                @if ($deal->creator) · <a href="{{ route('admin.users.show', $deal->creator) }}">Creator account</a>@endif
            </p>
        </div>

        <div class="glass panel">
            <h3>Correct payment status</h3>
            <p class="sm mute" style="margin-top:6px">Uses the escrow service. Every change writes a ledger entry and an audit row. Amounts and splits are never edited here.</p>
            @if ($targets->isEmpty())
                <p class="sm" style="margin-top:12px">No correction is possible from <span class="mono">{{ $deal->status }}</span>.</p>
            @else
                <form method="post" action="{{ route('admin.deals.payment-status', $deal) }}">
                    @csrf
                    <div class="fld">
                        <label for="status">New status</label>
                        <select class="inp" id="status" name="status" required>
                            @foreach ($targets as $t)
                                <option value="{{ $t }}">{{ ucfirst($t) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="fld"><label for="pay_reason">Reason</label><input class="inp" id="pay_reason" name="reason" required minlength="3" maxlength="500"></div>
                    <label class="row check sm" style="gap:8px;margin-top:12px"><input type="checkbox" name="confirm" value="1" required>I checked the money side of this change.</label>
                    <button class="btn or" type="submit" style="margin-top:12px">Apply correction</button>
                </form>
            @endif
        </div>

        <div class="glass panel">
            <h3>Draft review</h3>
            @if ($deal->status === 'draft_submitted')
                <p class="sm mute" style="margin-top:6px">A draft is waiting. {{ $flagged ? 'It is flagged, so it will not auto-approve.' : 'No open flag.' }}</p>
                <form method="post" action="{{ route('admin.deals.draft.approve', $deal) }}">
                    @csrf
                    <div class="fld"><label for="approve_note">Note</label><input class="inp" id="approve_note" name="note" required minlength="3" maxlength="500"></div>
                    <button class="btn or" type="submit" style="margin-top:12px"><x-icon name="check" :size="14" />Approve draft</button>
                </form>
                <form method="post" action="{{ route('admin.deals.draft.reject', $deal) }}" style="margin-top:16px">
                    @csrf
                    <div class="fld"><label for="reject_note">Note to the creator</label><input class="inp" id="reject_note" name="note" required minlength="3" maxlength="500"></div>
                    <div class="fld"><label for="fee_minor">Extra revision fee in poisha (round 3 and later only, at least 10000)</label><input class="inp" id="fee_minor" name="fee_minor" type="number" min="0" inputmode="numeric"></div>
                    <button class="btn gh" type="submit" style="margin-top:12px">Send back for changes</button>
                </form>
            @else
                <p class="sm mute" style="margin-top:6px">No draft is waiting for review.</p>
            @endif
            @if ($flagged)
                <form method="post" action="{{ route('admin.deals.clear-flag', $deal) }}" style="margin-top:16px">
                    @csrf
                    <div class="fld"><label for="flag_note">Why the flag can be cleared</label><input class="inp" id="flag_note" name="note" required minlength="3" maxlength="500"></div>
                    <button class="btn gh" type="submit" style="margin-top:12px"><x-icon name="circle-alert" :size="14" />Clear flag</button>
                </form>
            @endif
        </div>
    </div>

    <div class="glass panel" style="margin-top:16px">
        <div class="row sb" style="flex-wrap:wrap;gap:10px">
            <h3>Run due releases now</h3>
            <form method="post" action="{{ route('admin.payouts.release-due') }}" class="row" style="gap:8px;flex-wrap:wrap">
                @csrf
                <input class="inp" name="reason" placeholder="Reason" required minlength="3" maxlength="500" style="width:240px" aria-label="Reason for running releases">
                <button class="btn gh" type="submit"><x-icon name="play" :size="14" />Run releases</button>
            </form>
        </div>
        <p class="sm mute" style="margin-top:6px">Runs the same release code as the hourly job, for every deal whose hold has ended. Held accounts are skipped.</p>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));margin-top:16px;align-items:start">
        <div class="glass panel">
            <h3>Escrow and payouts</h3>
            @if (! empty($payoutBlockReason))
                <p class="sm" style="margin-top:8px">{{ $payoutBlockReason }}</p>
            @endif
            @forelse ($holds as $hold)
                <div class="row sb sm" style="padding:8px 0;border-top:1px solid var(--line)"><span>Hold · {{ $hold->status }}</span><span class="mono">{{ \App\Support\Money::format((int) $hold->amount_minor, $deal->currency) }}</span></div>
            @empty
                <p class="mute sm" style="padding:8px 0">No escrow holds.</p>
            @endforelse
            @foreach ($payouts as $payout)
                <div class="row sb sm" style="padding:8px 0;border-top:1px solid var(--line)"><span>Payout · {{ $payout->status }}</span><span class="mono">{{ \App\Support\Money::format((int) $payout->amount_minor, $deal->currency) }}</span></div>
            @endforeach
        </div>
        <div class="glass panel">
            <h3>Ledger entries</h3>
            @forelse ($ledger as $entry)
                <div class="row sb sm" style="padding:8px 0;border-top:1px solid var(--line);gap:10px"><span>{{ $entry->kind }} <span class="mute mono xs">{{ $entry->reference }}</span></span><span class="mono">{{ \App\Support\Money::format((int) $entry->amount_minor, $deal->currency) }}</span></div>
            @empty
                <p class="mute sm" style="padding:8px 0">No ledger entries.</p>
            @endforelse
        </div>
    </div>

    @include('admin.partials.history', ['history' => $history])
</x-admin-page>
