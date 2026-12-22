@php
    $adminNav = [
        ['layout-dashboard', 'Overview', route('admin.dashboard')],
        ['shield-check', 'Verification queue', route('admin.verification.index')],
        ['message-square', 'CRM issues', route('admin.crm.index')],
        ['shield', 'Disputes', route('admin.disputes.index')],
        ['trending-up', 'Monitor', route('admin.monitor.index')],
        ['star', 'Reviews', route('admin.reviews.index')],
        ['sliders-horizontal', 'Commission rules', route('admin.settings.commission.index')],
        ['badge-check', 'Bio review', route('admin.bio.index')],
        ['wallet', 'Ledger', route('admin.ledger.index')],
        ['users', 'Partners', route('admin.partners.index')],
        ['check', 'Claims', route('admin.referral.claims.index')],
        ['gift', 'Payouts', route('admin.referral.payouts.index')],
        ['user', 'Users', route('admin.users.index')],
        ['megaphone', 'Campaigns', route('admin.campaigns.index')],
        ['badge-check', 'Subscriptions', route('admin.subscriptions.index')],
        ['settings', 'Platform settings', route('admin.settings.platform.index')],
        ['film', 'Rate floors', route('admin.clipping.floors')],
        ['circle-alert', 'Clipping flags', route('admin.clipping.flags')],
        ['key-round', 'Admins', route('admin.admins.index')],
        ['clock', 'Audit log', route('admin.audit.index')],
        ['timer', 'Scheduler health', route('admin.scheduler-health.index')],
        ['user-plus', 'Invite codes', route('admin.invite-codes.index')],
        ['sparkles', 'Challenges', route('admin.challenges.index')],
    ];
@endphp
<nav class="tabs" style="margin-top:16px;flex-wrap:wrap" aria-label="Admin">
    @foreach ($adminNav as [$icon, $label, $href])
        <a href="{{ $href }}" style="text-decoration:none"><span class="{{ ($href === route('admin.dashboard') ? request()->url() === $href : request()->fullUrlIs($href.'*')) ? 'on' : '' }}" style="display:inline-flex;align-items:center;gap:6px"><x-icon :name="$icon" :size="14" />{{ $label }}</span></a>
    @endforeach
</nav>
