@extends('admin.layout')

@section('title', 'Bookings')
@section('heading', 'Bookings')
@section('sub', number_format($bookings->total()) . ' matching')

@section('content')

    {{-- Filters. One GET form, so every filter ends up in the URL and the page
         can be bookmarked or sent to someone. --}}
    <form method="GET" action="{{ route('admin.bookings') }}" class="panel mb-20">
        <div class="panel__body flex gap-12 flex-wrap items-center">

            <input type="text" name="q" value="{{ $search }}"
                   class="field__input" style="width:220px"
                   placeholder="Booking ref or phone">

            <select name="status" class="field__input" style="width:150px">
                <option value="">Any status</option>
                @foreach (['pending', 'paid', 'cancelled', 'expired'] as $option)
                    <option value="{{ $option }}" {{ $status === $option ? 'selected' : '' }}>
                        {{ ucfirst($option) }}
                    </option>
                @endforeach
            </select>

            <select name="gym_id" class="field__input" style="width:200px">
                <option value="">Any gym</option>
                @foreach ($gyms as $id => $name)
                    <option value="{{ $id }}" {{ (string) $gymId === (string) $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>

            <input type="date" name="from" value="{{ $from }}" class="field__input" style="width:160px">
            <span class="t-muted" style="font-size:12px">to</span>
            <input type="date" name="to" value="{{ $to }}" class="field__input" style="width:160px">

            <button type="submit" class="btn btn--primary btn--sm">Filter</button>
            <a href="{{ route('admin.bookings') }}" class="btn btn--ghost btn--sm">Clear</a>
        </div>
    </form>

    <div class="panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Booking Ref</th>
                    <th>Traveler</th>
                    <th>Gym</th>
                    <th>Plan</th>
                    <th>Dates</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Booked</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td style="font-family:var(--font-mono);font-size:12px">
                            {{ $booking->booking_ref }}
                            @if ($booking->razorpay_payment_id)
                                <br><span class="t-muted" style="font-size:10px">{{ $booking->razorpay_payment_id }}</span>
                            @endif
                        </td>
                        <td>
                            {{ $booking->user->name ?? '—' }}<br>
                            <span class="t-muted" style="font-size:11px">{{ $booking->user->phone ?? '' }}</span>
                        </td>
                        <td>
                            @if ($booking->gym)
                                <a href="{{ route('admin.gyms.show', $booking->gym_id) }}" style="color:inherit">
                                    {{ $booking->gym->name }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $booking->plan->name ?? '—' }}</td>
                        <td style="font-size:12px">
                            {{ $booking->start_date->format('d M') }} – {{ $booking->end_date->format('d M Y') }}
                        </td>
                        <td>₹{{ number_format($booking->amount) }}</td>
                        <td>
                            {{-- paid is the normal happy state, pending means the
                                 traveller never finished paying. --}}
                            @php
                                $pillClass = [
                                    'paid'      => 'pill--green',
                                    'pending'   => 'pill--yellow',
                                    'cancelled' => 'pill--red',
                                    'expired'   => 'pill--grey',
                                ][$booking->status] ?? 'pill--grey';
                            @endphp
                            <span class="pill {{ $pillClass }}">{{ ucfirst($booking->status) }}</span>
                        </td>
                        <td class="t-muted" style="font-size:12px">
                            {{ $booking->created_at->format('d M Y, h:i A') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="t-muted text-center" style="padding:32px">No bookings found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $bookings->links('admin.partials.pager') }}
@endsection
