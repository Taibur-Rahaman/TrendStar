<x-app-shell title="Gifting and seeding">
    <div class="hd">
        <div>
            <div class="lbl">Gifting / Seeding</div>
            <h1 style="margin-top:4px">Seeded products</h1>
            <div class="s">Product only — no cash, no deal, no escrow. Score: posted +10, received +3, shipped +1, no post −5, lost −5.</div>
        </div>
        <a class="btn or" href="{{ route('seeders.shortlist') }}">Shortlist for Paid</a>
    </div>

    @isset($shortlisted)
        <div class="glass panel" style="margin-top:16px">
            <h3>Shortlisted for Paid work</h3>
            <div class="s">Score 20 or more with at least 2 posted seedings.</div>
            @forelse ($shortlisted as $row)
                <div class="row sb" style="padding:12px 0;border-top:1px solid var(--line)">
                    <span class="b">{{ $row->creator->name }}</span>
                    <span>Score {{ $row->score }} — {{ $row->posts_count }} posts</span>
                </div>
            @empty
                <div class="empty" style="margin-top:14px">Nobody is shortlisted yet.</div>
            @endforelse
            {{ $shortlisted->links() }}
        </div>
    @endisset

    @isset($shipments)
        <div class="glass panel" style="margin-top:16px">
            <h3>Shipments</h3>
            @forelse ($shipments as $shipment)
                <div style="padding:12px 0;border-top:1px solid var(--line)">
                    <div class="row sb">
                        <span class="b">{{ $shipment->product_name }}</span>
                        <span class="pill {{ $shipment->status === 'posted' ? 'gr' : 'or' }}">{{ ucfirst(str_replace('_', ' ', $shipment->status)) }}</span>
                    </div>
                    <div class="s">{{ $shipment->brand->name }} to {{ $shipment->creator->name }} — seeded {{ $shipment->created_at->format('M j, Y') }}</div>
                    @if ($shipment->post_url)
                        <div class="s">Post: {{ $shipment->post_url }}</div>
                    @endif
                    @if (! $shipment->isTerminal())
                        <form method="post" action="{{ route('gifts.transition', $shipment) }}" style="display:flex;gap:10px;margin-top:10px">
                            @csrf
                            <select name="status" required>
                                @foreach (\App\Models\GiftShipment::TRANSITIONS[$shipment->status] as $next)
                                    <option value="{{ $next }}">{{ ucfirst(str_replace('_', ' ', $next)) }}</option>
                                @endforeach
                            </select>
                            <input type="url" name="post_url" placeholder="Post link (required when posting)" maxlength="500" style="flex:1">
                            <button class="btn or" type="submit">Move</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="empty" style="margin-top:14px">No seedings yet.</div>
            @endforelse
            {{ $shipments->links() }}
        </div>
    @endisset
</x-app-shell>
