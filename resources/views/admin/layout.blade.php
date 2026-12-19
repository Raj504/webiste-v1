{{--
    Shell for every admin page.

    A page extends this and fills three slots:
        @section('title')    browser tab title
        @section('heading')  the big title in the topbar
        @section('sub')      the small grey line under it (optional)
        @section('actions')  right-hand side of the topbar, usually filter chips (optional)
        @section('content')  the page itself

    Styling comes entirely from public/css/shared.css — the same stylesheet the
    old Blade owner pages use. Do not pull in the Next app's globals.css; that
    is a light chartreuse theme and this one is dark with an orange brand, so
    mixing them would fight.
--}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    {{-- Admin pages are behind a password and must never be indexed. --}}
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title') – GymXpass Admin</title>
    <link rel="stylesheet" href="{{ asset('css/shared.css') }}">
</head>

<body>
    <div class="dash-layout">

        @include('admin.partials.sidebar')

        <div class="dash-main">

            <header class="dash-topbar">
                <div class="dash-topbar__left">
                    <div class="dash-topbar__title">@yield('heading')</div>
                    <div class="dash-topbar__sub">@yield('sub')</div>
                </div>
                <div class="dash-topbar__right">
                    @yield('actions')
                </div>
            </header>

            <div class="dash-content">
                {{-- Flash message from a redirect, e.g. after pausing a gym. --}}
                @if (session('status'))
                    <div class="callout callout--green mb-20">
                        <span class="callout__icon">✅</span>
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="callout mb-20">
                        <span class="callout__icon">⚠️</span>
                        {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </div>

        </div>
    </div>
</body>

</html>
