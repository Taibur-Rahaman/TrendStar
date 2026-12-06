<x-app-shell title="My invite code">
    <div class="hd">
        <div>
            <div class="lbl">Invite</div>
            <h1 style="margin-top:4px">Your invite code</h1>
        </div>
    </div>

    <div class="glass panel" style="max-width:560px">
        <p class="mute">Share this code with a brand. If they join with it, you are linked to them here.</p>
        <div class="mono" style="font-size:28px;letter-spacing:2px;margin:16px 0">{{ $code->code }}</div>
        <p class="sm mute">Link</p>
        <p class="mono sm">{{ $shareLink }}</p>
        <p class="xs mute" style="margin-top:12px">Your code stays the same. If a brand joins through it, the link is recorded once and cannot be moved to someone else.</p>
    </div>
</x-app-shell>
