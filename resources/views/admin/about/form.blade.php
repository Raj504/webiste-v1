{{--
    Add a section of the About page, or edit one. Both use this file;
    $section->exists is what tells them apart.

    Note the structure: .panel has no padding of its own, so everything inside
    it goes in a .panel__header or a .panel__body. Fields put straight into a
    .panel sit flush against its edges and the labels get clipped.

    Deleting is its own small form further down, outside the editing form,
    because a form inside another form is not valid HTML and browsers drop
    the inner one.
--}}
@extends('admin.layout')

@section('title', $section->exists ? 'Edit section' : 'New section')
@section('heading', $section->exists ? 'Edit section' : 'New section')
@section('sub', 'On /about as soon as it is saved')

@section('actions')
    <a href="{{ route('admin.about') }}" class="btn btn--ghost btn--sm">Back to the About page</a>
@endsection

@section('content')
    <div style="max-width:860px">

        <form method="POST"
              action="{{ $section->exists ? route('admin.about.update', $section) : route('admin.about.store') }}">
            @csrf

            <div class="panel">
                <div class="panel__header">
                    <div class="panel__title">The section</div>
                </div>

                <div class="panel__body">
                    <div class="field">
                        <label class="field__label" for="heading">Heading</label>
                        <input class="field__input" type="text" id="heading" name="heading"
                               maxlength="200" required autofocus
                               placeholder="Who we are"
                               value="{{ old('heading', $section->heading) }}">
                        <span class="field__hint">
                            Shown above the writing, and the only thing somebody scanning the page reads.
                        </span>
                    </div>

                    @include('admin.partials.writing-field')

                    <div class="save-bar">
                        <span class="save-bar__note">
                            The About page is live, so saving changes it on the next refresh.
                        </span>
                        <button type="submit" class="btn btn--primary">
                            {{ $section->exists ? 'Save changes' : 'Add the section' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>

        @if ($section->exists)
            <div class="panel mt-16">
                <div class="panel__header">
                    <div class="panel__title">Delete</div>
                </div>

                <div class="panel__body">
                    <p class="t-muted" style="font-size:13px;margin:0 0 16px">
                        Deleting removes this section for good. There is no undo and no trash to recover
                        it from, and the About page loses it on its next refresh.
                    </p>

                    <form method="POST" action="{{ route('admin.about.destroy', $section) }}"
                          onsubmit="return confirm('Delete this section for good? This cannot be undone.')">
                        @csrf
                        <button type="submit" class="btn btn--danger">Delete this section</button>
                    </form>
                </div>
            </div>
        @endif

    </div>

    {{-- Built from resources/js/admin-blog-editor.js by: npm run build:admin-editor --}}
    <script src="{{ asset('js/admin-blog-editor.js') }}" defer></script>
@endsection
