{{--
    Admin sign-in.

    Standalone, not admin/layout.blade.php: there is no sidebar to show to
    somebody who is not signed in yet.
--}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Sign in – GymXpass Admin</title>
    <link rel="stylesheet" href="{{ asset('css/shared.css') }}">
</head>

<body>
    <div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px">
        <div style="width:100%;max-width:380px">

            <div class="text-center mb-24">
                <div class="t-display" style="font-size:26px">
                    GymXpass<span class="t-brand">.</span>
                </div>
                <div class="t-muted" style="font-size:13px;margin-top:4px">Internal admin</div>
            </div>

            @if (session('status'))
                <div class="callout callout--green mb-16">
                    <span class="callout__icon">✅</span>
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="callout mb-16">
                    <span class="callout__icon">⚠️</span>
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="panel">
                <div class="panel__body">
                    <form method="POST" action="{{ route('admin.login.attempt') }}">
                        @csrf

                        <div class="field">
                            <label class="field__label" for="username">Username</label>
                            <input id="username" name="username" type="text"
                                   class="field__input" value="{{ old('username') }}"
                                   autocomplete="username" autofocus required>
                        </div>

                        <div class="field">
                            <label class="field__label" for="password">Password</label>
                            <input id="password" name="password" type="password"
                                   class="field__input" autocomplete="current-password" required>
                        </div>

                        <button type="submit" class="btn btn--primary btn--full">Sign in</button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</body>

</html>
