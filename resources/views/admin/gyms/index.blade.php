@extends('admin.layout')

@section('title', 'Gyms')
@section('heading', 'Gyms')
@section('sub', $activeCount . ' live · ' . $pausedCount . ' paused')

@section('actions')
    <a href="{{ route('admin.gyms') }}" class="chip {{ $status === null ? 'is-active' : '' }}">All</a>
    <a href="{{ route('admin.gyms', ['status' => 'active']) }}" class="chip {{ $status === 'active' ? 'is-active' : '' }}">Live</a>
    <a href="{{ route('admin.gyms', ['status' => 'paused']) }}" class="chip {{ $status === 'paused' ? 'is-active' : '' }}">Paused</a>
@endsection

@section('content')
    <div class="panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Gym</th>
                    <th>Where</th>
                    <th>Owner</th>
                    <th>Monthly</th>
                    <th>Photos</th>
                    <th>Status</th>
                    <th>Signed up</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($gyms as $gym)
                    <tr>
                        <td>
                            <a href="{{ route('admin.gyms.show', $gym) }}" style="color:inherit;font-weight:600">
                                {{ $gym->name }}
                            </a>
                            <br>
                            <span class="t-muted" style="font-size:11px">#{{ $gym->id }}</span>
                        </td>
                        <td>
                            {{ $gym->city ?: '—' }}
                            @if ($gym->area)
                                <br><span class="t-muted" style="font-size:11px">{{ $gym->area }}</span>
                            @endif
                        </td>
                        <td>
                            {{ $gym->owner->name ?? '—' }}<br>
                            <span class="t-muted" style="font-size:11px">
                                {{ $gym->owner->email ?? $gym->owner->phone ?? 'no contact' }}
                            </span>
                        </td>
                        <td>₹{{ number_format($gym->monthly_rate) }}</td>
                        <td>
                            {{-- No photos is the loudest sign a listing needs a look, so it
                                 is called out rather than printed as a quiet "0". --}}
                            @if ($gym->images_count === 0)
                                <span class="pill pill--red">None</span>
                            @else
                                {{ $gym->images_count }}
                            @endif
                        </td>
                        <td>
                            <span class="pill {{ $gym->status === 'active' ? 'pill--green' : 'pill--grey' }}">
                                {{ $gym->status === 'active' ? 'Live' : ucfirst($gym->status) }}
                            </span>
                        </td>
                        <td class="t-muted" style="font-size:12px">
                            {{ $gym->created_at->format('d M Y') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="t-muted text-center" style="padding:32px">No gyms found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $gyms->links('admin.partials.pager') }}
@endsection
