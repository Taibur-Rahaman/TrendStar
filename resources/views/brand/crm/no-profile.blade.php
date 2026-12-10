<x-app-shell title="Support" active="Support">
    <div class="hd"><div><div class="lbl">Brand</div><h1 style="margin-top:4px">Support needs a brand profile</h1></div></div>
    <div class="glass panel" style="margin-top:16px;max-width:560px">
        <p class="mute">Support issues belong to a brand profile. Create your brand profile first, then come back here to open an issue.</p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
            <a class="btn or" href="{{ route('brand.profile.edit') }}">Create brand profile</a>
            <a class="btn gh" href="{{ route('dashboard') }}">Back to dashboard</a>
        </div>
    </div>
</x-app-shell>
