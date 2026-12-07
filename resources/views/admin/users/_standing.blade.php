@switch($u->standing())
    @case('banned')<span class="pill bad">Banned</span>@break
    @case('suspended')<span class="pill warn">Suspended to {{ $u->moderation_until?->format('d M') }}</span>@break
    @case('held')<span class="pill warn">On hold</span>@break
    @default<span class="pill ok">Normal</span>
@endswitch
