@extends('admin.layout')

@section('title', 'Access log')
@section('heading', 'Access log')
@section('sub', number_format($visits->total()) . ' times an owner account was opened')

@section('actions')
    @if ($gymId)
        <a href="{{ route('admin.impersonations') }}" class="btn btn--ghost btn--sm">Show all gyms</a>
    @endif
@endsection

@section('content')

    <div class="callout mb-20">
        <span class="callout__icon">🔑</span>
        Every "Log in as owner" is listed here. The name is what the team member typed in,
        because the admin panel has one shared password. The IP address is the check on it.
    </div>

    <div class="panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Who</th>
                    <th>Gym</th>
                    <th>Reason</th>
                    <th>Mode</th>
                    <th>Status</th>
                    <th>IP address</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($visits as $visit)
                    @php
                        $label = $visit->statusLabel();
                        $pillClass = [
                            'active'     => 'pill--green',
                            'waiting'    => 'pill--yellow',
                            'signed_out' => 'pill--grey',
                            'expired'    => 'pill--grey',
                            'unused'     => 'pill--grey',
                        ][$label];
                        $labelText = [
                            'active'     => 'Open now',
                            'waiting'    => 'Link not opened yet',
                            'signed_out' => 'Signed out',
                            'expired'    => 'Time ran out',
                            'unused'     => 'Never opened',
                        ][$label];
                    @endphp
                    <tr>
                        <td class="t-muted" style="font-size:12px">
                            {{ $visit->created_at->format('d M Y, h:i A') }}
                        </td>
                        <td>{{ $visit->admin_name }}</td>
                        <td>
                            <a href="{{ route('admin.gyms.show', $visit->gym_id) }}" style="color:inherit">
                                {{ $visit->gym_name }}
                            </a><br>
                            <span class="t-muted" style="font-size:11px">as {{ $visit->owner_name }}</span>
                        </td>
                        <td style="max-width:320px;font-size:13px">{{ $visit->reason }}</td>
                        <td>
                            @if ($visit->read_only)
                                <span class="pill pill--grey">View only</span>
                            @else
                                <span class="pill pill--red">Changes allowed</span>
                            @endif
                        </td>
                        <td>
                            <span class="pill {{ $pillClass }}">{{ $labelText }}</span>
                            @if ($visit->started_at)
                                <br>
                                <span class="t-muted" style="font-size:11px">
                                    opened {{ $visit->started_at->format('h:i A') }}
                                    @if ($visit->ended_at)
                                        · ended {{ $visit->ended_at->format('h:i A') }}
                                    @endif
                                </span>
                            @endif
                        </td>
                        <td class="t-muted" style="font-family:var(--font-mono);font-size:12px"
                            title="{{ $visit->user_agent }}">
                            {{ $visit->ip_address ?: '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="t-muted text-center" style="padding:32px">
                            No one has opened an owner account yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $visits->links('admin.partials.pager') }}
@endsection
