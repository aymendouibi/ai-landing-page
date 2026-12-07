<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Reset password — AI Landing Page</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <style>
        :root { color-scheme: light dark; --bg:#F8FAFC; --card:#FFFFFF; --ink:#0F172A; --muted:#64748B; --border:#E2E8F0; --brand:#4F46E5; --err:#B91C1C; --ok:#047857; }
        @media (prefers-color-scheme: dark) { :root { --bg:#080C14; --card:#141D32; --ink:#F1F5F9; --muted:#94A3B8; --border:rgba(255,255,255,.1); --err:#FCA5A5; --ok:#6EE7B7; } }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px 16px; background:var(--bg); color:var(--ink); font-family:-apple-system, BlinkMacSystemFont, "Segoe UI", Inter, sans-serif; }
        .card { width:100%; max-width:420px; background:var(--card); border:1px solid var(--border); border-radius:20px; padding:32px 24px; }
        h1 { margin:0 0 8px; font-size:24px; }
        p { margin:0 0 24px; color:var(--muted); line-height:1.5; }
        label { display:block; font-weight:600; font-size:14px; margin:16px 0 6px; }
        input { width:100%; padding:12px 14px; border-radius:12px; border:1px solid var(--border); background:transparent; color:var(--ink); font-size:16px; }
        button { width:100%; margin-top:24px; padding:14px; border:0; border-radius:12px; background:var(--brand); color:#fff; font-size:16px; font-weight:700; cursor:pointer; }
        .error { color:var(--err); font-size:14px; margin-top:12px; }
        .ok { color:var(--ok); font-weight:600; }
    </style>
</head>
<body>
<main class="card">
@if (!empty($done))
    <h1>Password updated</h1>
    <p class="ok">Your password has been changed. Open the app and log in with your new password.</p>
@else
    <h1>Choose a new password</h1>
    <p>Enter the email for your account and pick a new password (at least 8 characters).</p>
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">
        <label for="password">New password</label>
        <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif
        <button type="submit">Update password</button>
    </form>
@endif
</main>
</body>
</html>
