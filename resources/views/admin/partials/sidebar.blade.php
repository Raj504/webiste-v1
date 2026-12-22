{{--
    Admin sidebar. Shaped like partials/gym-sidebar.blade.php (the owner one) so
    both use the same sidebar__* classes out of shared.css.

    Which link is highlighted is worked out from the current route name, so a
    page does not have to remember to tell the sidebar where it is. The *
    on admin.gyms* keeps "Gyms" lit on the single-gym page too.
--}}
<aside class="sidebar">
    <div class="sidebar__logo">
        <span class="sidebar__wordmark">GymXpass<span>.</span></span>
        <span class="sidebar__badge">Admin</span>
    </div>

    <nav class="sidebar__nav">
        <a href="{{ route('admin.gyms') }}"
           class="sidebar__item {{ request()->routeIs('admin.gyms*') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">🏋️</span> Gyms
        </a>
        <a href="{{ route('admin.impersonations') }}"
           class="sidebar__item {{ request()->routeIs('admin.impersonations') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">🔑</span> Access log
        </a>
        <a href="{{ route('admin.bookings') }}"
           class="sidebar__item {{ request()->routeIs('admin.bookings') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">📅</span> Bookings
        </a>

        <a href="{{ route('admin.blog') }}"
           class="sidebar__item {{ request()->routeIs('admin.blog*') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">📝</span> Blog
        </a>

        <a href="{{ route('admin.about') }}"
           class="sidebar__item {{ request()->routeIs('admin.about*') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">📄</span> About page
        </a>

        <div class="sidebar__section-label">Money</div>

        <a href="{{ route('admin.settlements') }}"
           class="sidebar__item {{ request()->routeIs('admin.settlements*') ? 'is-active' : '' }}">
            <span class="sidebar__item-icon">💰</span> Settlements
        </a>
    </nav>

    <div class="sidebar__footer">
        <div class="sidebar__profile">
            <div class="sidebar__gym-avatar">🔑</div>
            <div>
                <div class="sidebar__gym-name">Platform admin</div>
                <div class="sidebar__gym-status">Internal · signed in</div>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.logout') }}" class="mt-12">
            @csrf
            <button type="submit" class="btn btn--ghost btn--sm btn--full">Sign out</button>
        </form>
    </div>
</aside>
