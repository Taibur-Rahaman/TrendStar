<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>TrendStar one-time setup</title>
<style>
    body { font-family: system-ui, sans-serif; background: #faf7f2; color: #1c1917; margin: 0; padding: 32px 16px; }
    main { max-width: 640px; margin: 0 auto; }
    h1 { font-size: 22px; }
    h2 { font-size: 17px; margin-top: 28px; }
    section { background: #fff; border: 1px solid #e7e5e4; border-radius: 16px; padding: 20px; margin-top: 16px; }
    label { display: block; margin: 10px 0; font-size: 14px; }
    input { display: block; width: 100%; box-sizing: border-box; margin-top: 4px; padding: 9px 10px; border: 1px solid #d6d3d1; border-radius: 8px; font-size: 15px; }
    button { margin-top: 12px; padding: 10px 18px; border: 0; border-radius: 999px; background: #ea580c; color: #fff; font-size: 15px; cursor: pointer; }
    .ok { background: #dcfce7; border: 1px solid #86efac; border-radius: 10px; padding: 12px; }
    .err { background: #fee2e2; border: 1px solid #fca5a5; border-radius: 10px; padding: 12px 12px 12px 28px; }
    pre { background: #f5f5f4; border-radius: 10px; padding: 12px; overflow-x: auto; white-space: pre-wrap; font-size: 13px; }
    .note { color: #57534e; font-size: 14px; }
</style>
</head>
<body>
<main>
    <h1>TrendStar one-time setup</h1>
    <p class="note">Run the pending migrations and create the first admin account. This page is temporary and is removed after use.</p>

    @if (session('status'))
        <p class="ok">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <ul class="err">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section>
        <h2>Pending migrations</h2>
        @if (count($pendingMigrations) === 0)
            <p>None &mdash; the database is up to date.</p>
        @else
            <ul>
                @foreach ($pendingMigrations as $migration)
                    <li>{{ $migration }}</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('setup-once.migrate') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button type="submit">Run pending migrations</button>
        </form>
        @if (session('migrate_output'))
            <pre>{{ session('migrate_output') }}</pre>
        @endif
    </section>

    <section>
        <h2>Create first admin</h2>
        @if ($adminExists)
            <p>An admin account already exists &mdash; this form is disabled.</p>
        @else
            <form method="post" action="{{ route('setup-once.admin') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label>Email
                    <input type="email" name="email" value="{{ old('email', 'omixsolutions@gmail.com') }}" required>
                </label>
                <label>Name
                    <input type="text" name="name" value="{{ old('name', 'Taibur Rahaman') }}" required>
                </label>
                <label>Password (min 12 characters)
                    <input type="password" name="password" required minlength="12" autocomplete="new-password">
                </label>
                <label>Confirm password
                    <input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password">
                </label>
                <p class="note">Created as a super admin. Sign in at /admin/login afterwards.</p>
                <button type="submit">Create first admin</button>
            </form>
        @endif
    </section>
</main>
</body>
</html>
