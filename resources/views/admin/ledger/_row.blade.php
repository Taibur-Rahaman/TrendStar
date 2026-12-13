@php
    $dealNumber = $row->deal_number ?? $row->decay_deal_no;
    $firstBps = (int) ($row->first_bps ?? $row->first_referrer_rate_bps ?? 0);
    $positionBps = (int) ($row->position_bps ?? $row->position_holder_rate_bps ?? 0);
    $totalBps = $firstBps + $positionBps;
    $totalMinor = (int) ($row->total_minor ?? $row->total_referral_minor ?? 0);
    $dealAmountMinor = (int) ($row->amount_minor ?? $row->deal->amount_minor ?? 0);
@endphp
<span class="row sb"><span class="b">Deal {{ $row->deal->reference ?? '—' }} · {{ $row->brandProfile->company_name ?? '—' }}</span><span class="pill {{ $row->status === 'paid' ? 'ok' : 'warn' }}">{{ ucfirst($row->status) }}</span></span>
<span class="sm mute">Deal {{ $dealNumber }} · Deal amount {{ \App\Support\Money::format($dealAmountMinor, $row->currency) }} · Total rate {{ $totalBps / 100 }}% · Total {{ \App\Support\Money::format($totalMinor, $row->currency) }} · Unallocated cap (platform retained) {{ \App\Support\Money::format((int) ($row->platform_retained_minor ?? 0), $row->currency) }} · {{ $row->created_at->format('d M Y') }}</span>
<span class="sm" style="display:block;margin-top:6px">First: {{ $row->firstReferrer->name ?? '—' }} ({{ $firstBps / 100 }}% · {{ \App\Support\Money::format((int) ($row->first_minor ?? $row->first_referrer_share_minor ?? 0), $row->currency) }}) · Position: {{ $row->positionHolder->name ?? '—' }} ({{ $positionBps / 100 }}% · {{ \App\Support\Money::format((int) ($row->position_minor ?? $row->position_holder_share_minor ?? 0), $row->currency) }})</span>
