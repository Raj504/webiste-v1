@extends('admin.layout')

@section('title', $gym->name)
@section('heading', $gym->name)
@section('sub', 'Gym #' . $gym->id . ' · signed up ' . $gym->created_at->format('d M Y'))

@section('actions')
    <a href="{{ route('admin.gyms') }}" class="btn btn--ghost btn--sm">← All gyms</a>
@endsection

@section('content')

    {{-- Status and the one action on this page.
         The confirm() is deliberate: pausing writes to a live row and takes a
         real gym off the marketplace straight away. --}}
    <div class="panel mb-20">
        <div class="panel__body flex items-center justify-between gap-16 flex-wrap">
            <div class="flex items-center gap-12">
                <span class="pill {{ $gym->status === 'active' ? 'pill--green' : 'pill--grey' }}">
                    {{ $gym->status === 'active' ? 'Live' : ucfirst($gym->status) }}
                </span>
                <span class="t-muted" style="font-size:13px">
                    @if ($gym->status === 'active')
                        Showing in search, on the featured list and on its own page.
                    @else
                        Hidden from search, the featured list and its own page.
                    @endif
                </span>
            </div>

            <form method="POST" action="{{ route('admin.gyms.status', $gym) }}">
                @csrf
                @if ($gym->status === 'active')
                    <input type="hidden" name="status" value="paused">
                    <button type="submit" class="btn btn--danger btn--sm"
                            onclick="return confirm('Pause {{ addslashes($gym->name) }}? It disappears from the marketplace immediately.')">
                        Pause this gym
                    </button>
                @else
                    <input type="hidden" name="status" value="active">
                    <button type="submit" class="btn btn--primary btn--sm"
                            onclick="return confirm('Put {{ addslashes($gym->name) }} back on the marketplace?')">
                        Make live again
                    </button>
                @endif
            </form>
        </div>
    </div>

    {{-- Support access. Opens the owner's account on the website, read only,
         for 60 minutes, and writes a row to the access log. target="_blank" so
         this page stays open to come back to. --}}
    <div class="panel mb-20">
        <div class="panel__header">
            <div class="panel__title">Log in as owner</div>
            <a href="{{ route('admin.impersonations', ['gym_id' => $gym->id]) }}" class="btn btn--ghost btn--sm">
                Access log for this gym
            </a>
        </div>
        <div class="panel__body">
            @if ($gym->owner)
                <p class="t-muted mb-20" style="font-size:13px">
                    Opens the website as {{ $gym->owner->name }}, to see what they see.
                    It stops after 60 minutes and is view only unless you tick "Allow changes".
                    Every visit is written to the access log with your name, the reason and which mode you chose.
                </p>

                <form method="POST" action="{{ route('admin.gyms.impersonate', $gym) }}" target="_blank">
                    @csrf
                    <div class="flex gap-12 flex-wrap items-end">
                        <div class="field" style="margin:0;width:200px">
                            <label class="field__label" for="admin_name">Your name</label>
                            <input class="field__input" type="text" id="admin_name" name="admin_name"
                                   maxlength="100" required
                                   value="{{ old('admin_name', session('admin_operator_name')) }}">
                        </div>
                        <div class="field" style="margin:0;flex:1;min-width:260px">
                            <label class="field__label" for="reason">Why are you opening this account?</label>
                            <input class="field__input" type="text" id="reason" name="reason"
                                   minlength="5" maxlength="500" required
                                   placeholder="Ticket number or a short reason"
                                   value="{{ old('reason') }}">
                        </div>
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;padding-bottom:10px">
                            <input type="checkbox" name="allow_changes" value="1">
                            Allow changes
                        </label>
                        <button type="submit" class="btn btn--primary btn--sm"
                                onclick="return confirm(this.form.allow_changes.checked
                                    ? 'Open the account of {{ addslashes($gym->owner->name) }} WITH CHANGES ALLOWED? Anything you change is a real change to their gym. This is written to the access log.'
                                    : 'Open the account of {{ addslashes($gym->owner->name) }}, view only? This is written to the access log.')">
                            Log in as owner
                        </button>
                    </div>
                </form>
            @else
                <p class="t-muted" style="font-size:13px">This gym has no owner account to open.</p>
            @endif
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">

        {{-- Owner --}}
        <div class="panel">
            <div class="panel__header"><div class="panel__title">Owner</div></div>
            <div class="panel__body">
                <table class="data-table">
                    <tbody>
                        <tr><th>Name</th><td>{{ $gym->owner->name ?? '—' }}</td></tr>
                        <tr><th>Email</th><td>{{ $gym->owner->email ?: '—' }}</td></tr>
                        <tr><th>Phone</th><td>{{ $gym->owner->phone ?: '—' }}</td></tr>
                        <tr><th>UPI</th><td>{{ $gym->upi_id ?: 'no UPI on file' }}</td></tr>
                        <tr><th>User ID</th><td>#{{ $gym->user_id }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Location --}}
        <div class="panel">
            <div class="panel__header"><div class="panel__title">Location</div></div>
            <div class="panel__body">
                <table class="data-table">
                    <tbody>
                        <tr><th>City</th><td>{{ $gym->city ?: '—' }}</td></tr>
                        <tr><th>Area</th><td>{{ $gym->area ?: '—' }}</td></tr>
                        <tr><th>Address</th><td>{{ $gym->address_text ?: '—' }}</td></tr>
                        <tr>
                            <th>Coordinates</th>
                            <td style="font-family:var(--font-mono);font-size:12px">
                                {{ $gym->lat }}, {{ $gym->lng }}
                                <a href="https://www.google.com/maps/search/?api=1&query={{ $gym->lat }},{{ $gym->lng }}"
                                   target="_blank" rel="noopener" class="t-brand" style="margin-left:8px">map ↗</a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Pricing. The three short passes are derived from monthly_rate by
             Gym::getPricingAttribute, so a wrong monthly rate makes every price
             wrong — which is the usual reason a listing needs pausing. --}}
        <div class="panel">
            <div class="panel__header"><div class="panel__title">Pricing</div></div>
            <div class="panel__body">
                <table class="data-table">
                    <tbody>
                        <tr><th>Monthly rate</th><td class="t-brand" style="font-weight:700">₹{{ number_format($gym->monthly_rate) }}</td></tr>
                        @foreach ($gym->pricing as $label => $price)
                            <tr>
                                <th>{{ str_replace('_', ' ', $label) }}</th>
                                <td>₹{{ number_format($price) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                @if ($gym->plans->isNotEmpty())
                    <div class="t-muted mt-12" style="font-size:12px">
                        {{ $gym->plans->count() }} plan{{ $gym->plans->count() === 1 ? '' : 's' }} on file:
                        {{ $gym->plans->pluck('name')->join(', ') }}
                    </div>
                @endif
            </div>
        </div>

        {{-- Opening hours --}}
        <div class="panel">
            <div class="panel__header"><div class="panel__title">Opening hours</div></div>
            <div class="panel__body">
                @if ($gym->operatingHours->isEmpty())
                    <div class="t-muted" style="font-size:13px">None set.</div>
                @else
                    <table class="data-table">
                        <tbody>
                            @foreach ($gym->operatingHours as $hours)
                                <tr>
                                    <th>{{ ucfirst($hours->day) }}</th>
                                    <td>
                                        @if ($hours->is_closed)
                                            <span class="t-muted">Closed</span>
                                        @else
                                            {{ $hours->open_time }} – {{ $hours->close_time }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

    </div>

    {{-- Description --}}
    <div class="panel mt-16">
        <div class="panel__header"><div class="panel__title">Description</div></div>
        <div class="panel__body">
            @if ($gym->description)
                <div style="font-size:14px;line-height:1.7">{{ $gym->description }}</div>
            @else
                <div class="t-muted" style="font-size:13px">No description written.</div>
            @endif

            @if ($gym->amenities->isNotEmpty())
                <div class="flex gap-8 flex-wrap mt-16">
                    @foreach ($gym->amenities as $amenity)
                        <span class="pill pill--grey">{{ $amenity->name }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Photos, cover first (the images relation is already ordered by
         sort_order). --}}
    <div class="panel mt-16">
        <div class="panel__header">
            <div class="panel__title">Photos ({{ $gym->images->count() }})</div>
        </div>
        <div class="panel__body">
            @if ($gym->images->isEmpty())
                <div class="t-muted" style="font-size:13px">
                    No photos. A listing with no photos is the usual reason to get in touch with the owner.
                </div>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px">
                    @foreach ($gym->images as $index => $image)
                        <a href="{{ $image->url() }}" target="_blank" rel="noopener">
                            <img src="{{ $image->url() }}" alt=""
                                 style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:var(--r-md);border:1px solid var(--border-1)">
                            @if ($index === 0)
                                <span class="t-muted" style="font-size:11px">cover</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

@endsection
