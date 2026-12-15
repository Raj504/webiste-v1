@extends('admin.layout')

@section('title', 'About page')
@section('heading', 'About page')
@section('sub', $sections->count() . ' ' . Str::plural('section', $sections->count()) . ' · live on /about')

@section('actions')
    <a href="{{ route('admin.about.create') }}" class="btn btn--primary btn--sm">Add a section</a>
@endsection

@section('content')
    <div class="panel">
        <div class="panel__header">
            <h2 class="panel__title">In reading order</h2>
            <span class="t-muted" style="font-size:12px">Saving changes the website straight away</span>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:56px">Order</th>
                    <th>Heading</th>
                    <th>Updated</th>
                    <th style="width:210px"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sections as $index => $section)
                    <tr>
                        <td class="t-muted t-tabular">{{ $index + 1 }}</td>
                        <td>
                            <a href="{{ route('admin.about.edit', $section) }}" class="row-link">
                                {{ $section->heading }}
                            </a>
                        </td>
                        <td class="t-muted" style="font-size:12px">
                            {{ $section->updated_at->format('d M Y') }}
                        </td>
                        <td>
                            {{-- Each arrow is its own form: a GET that changed
                                 the order would be followed by any crawler. --}}
                            <div style="display:flex;gap:6px;justify-content:flex-end">
                                <a href="{{ route('admin.about.edit', $section) }}"
                                   class="btn btn--outline btn--sm">Edit</a>

                                <form method="POST" action="{{ route('admin.about.move', $section) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="btn btn--ghost btn--sm"
                                            title="Move up" @disabled($loop->first)>↑</button>
                                </form>

                                <form method="POST" action="{{ route('admin.about.move', $section) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="btn btn--ghost btn--sm"
                                            title="Move down" @disabled($loop->last)>↓</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="t-muted" style="padding:28px 0;text-align:center">
                            No sections yet. The About page shows its headings and nothing else.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
