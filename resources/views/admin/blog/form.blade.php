{{--
    Write a new post, or edit one that exists. Both use this file; $post->exists
    is what tells them apart.

    Note the structure: .panel has no padding of its own, so everything inside
    it goes in a .panel__header or a .panel__body. Fields put straight into a
    .panel sit flush against its edges and the labels get clipped.

    The whole form is capped at a readable width. The admin area is a full-width
    dashboard, and a text input stretched across a 1900px monitor is unusable.

    Publishing and deleting are their own small forms further down, outside the
    editing form, because a form inside another form is not valid HTML and
    browsers drop the inner one.
--}}
@extends('admin.layout')

@section('title', $post->exists ? 'Edit post' : 'New post')
@section('heading', $post->exists ? 'Edit post' : 'New post')
@section('sub', $post->exists
    ? ($post->isPublished() ? 'Live at /blog/' . $post->slug : 'Draft — not on the website')
    : 'Saved as a draft first; publishing is a separate button')

@section('actions')
    <a href="{{ route('admin.blog') }}" class="btn btn--ghost btn--sm">Back to all posts</a>
@endsection

@section('content')
    <div style="max-width:860px">

        <form method="POST"
              action="{{ $post->exists ? route('admin.blog.update', $post) : route('admin.blog.store') }}">
            @csrf

            <div class="panel">
                <div class="panel__header">
                    <div class="panel__title">The post</div>
                    @if ($post->exists)
                        <span class="pill {{ $post->isPublished() ? 'pill--green' : 'pill--grey' }}">
                            {{ $post->isPublished() ? 'Live' : 'Draft' }}
                        </span>
                    @endif
                </div>

                <div class="panel__body">
                    <div class="field">
                        <label class="field__label" for="title">Title</label>
                        <input class="field__input" type="text" id="title" name="title" maxlength="200" required
                               value="{{ old('title', $post->title) }}">
                    </div>

                    <div class="field">
                        <label class="field__label" for="standfirst">Standfirst</label>
                        <textarea class="field__input" id="standfirst" name="standfirst" rows="3" maxlength="300"
                                  required
                                  placeholder="The sentence or two under the title.">{{ old('standfirst', $post->standfirst) }}</textarea>
                        <span class="field__hint">
                            Also what Google and a shared link show, so write it for someone who has not
                            opened the post yet.
                        </span>
                    </div>

                    <div class="field--row">
                        <div class="field">
                            <label class="field__label" for="topic">Topic</label>
                            <select class="field__input" id="topic" name="topic" required>
                                @foreach ($topics as $topic)
                                    <option value="{{ $topic }}" @selected(old('topic', $post->topic) === $topic)>
                                        {{ $topic }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="field">
                            <label class="field__label" for="slug">Slug</label>
                            <input class="field__input" type="text" id="slug" name="slug" maxlength="180"
                                   placeholder="left blank, built from the title"
                                   value="{{ old('slug', $post->slug) }}">
                            <span class="field__hint">
                                The address: /blog/<strong>{{ $post->slug ?: 'this-part' }}</strong>.
                                Changing it on a live post breaks any link already shared.
                            </span>
                        </div>
                    </div>

                    <div class="field">
                        <label class="field__label" for="body">The writing</label>

                        {{--
                            A TipTap editor. What gets saved is the editor's own document, as
                            JSON, in the textarea below — no HTML is ever stored, and the server
                            rebuilds that document from an allowlist on save, so this toolbar is
                            a convenience rather than the thing keeping the website safe.

                            The textarea is the field that actually posts. The script hides it
                            once the editor is up; if the script fails to load it stays visible
                            and the form still submits.
                        --}}
                        <div class="editor">
                            <div class="editor__bar">
                                <button type="button" class="editor__btn" data-action="undo" title="Undo">Undo</button>
                                <button type="button" class="editor__btn" data-action="redo" title="Redo">Redo</button>

                                <span class="editor__sep" aria-hidden="true"></span>

                                <button type="button" class="editor__btn" data-action="heading2" aria-pressed="false" title="Big heading">H2</button>
                                <button type="button" class="editor__btn" data-action="heading3" aria-pressed="false" title="Small heading">H3</button>
                                <button type="button" class="editor__btn" data-action="bulletList" aria-pressed="false" title="Bulleted list">&bull; List</button>
                                <button type="button" class="editor__btn" data-action="orderedList" aria-pressed="false" title="Numbered list">1. List</button>
                                <button type="button" class="editor__btn" data-action="sinkListItem" title="Indent the list item">Indent</button>
                                <button type="button" class="editor__btn" data-action="liftListItem" title="Outdent the list item">Outdent</button>
                                <button type="button" class="editor__btn" data-action="blockquote" aria-pressed="false" title="Quote">Quote</button>

                                <span class="editor__sep" aria-hidden="true"></span>

                                <button type="button" class="editor__btn editor__btn--bold" data-action="bold" aria-pressed="false" title="Bold">B</button>
                                <button type="button" class="editor__btn editor__btn--italic" data-action="italic" aria-pressed="false" title="Italic">I</button>
                                <button type="button" class="editor__btn editor__btn--strike" data-action="strike" aria-pressed="false" title="Strikethrough">S</button>
                                <button type="button" class="editor__btn editor__btn--code" data-action="code" aria-pressed="false" title="Code">&lt;/&gt;</button>
                                <button type="button" class="editor__btn editor__btn--underline" data-action="underline" aria-pressed="false" title="Underline">U</button>
                                <button type="button" class="editor__btn editor__btn--highlight" data-action="highlight" aria-pressed="false" title="Highlight">H</button>
                                <button type="button" class="editor__btn" data-action="link" aria-pressed="false" title="Link">Link</button>

                                <span class="editor__sep" aria-hidden="true"></span>

                                <button type="button" class="editor__btn" data-action="superscript" aria-pressed="false" title="Superscript">x&sup2;</button>
                                <button type="button" class="editor__btn" data-action="subscript" aria-pressed="false" title="Subscript">x&#8322;</button>

                                <span class="editor__sep" aria-hidden="true"></span>

                                <button type="button" class="editor__btn" data-action="alignLeft" aria-pressed="false" title="Align left">Left</button>
                                <button type="button" class="editor__btn" data-action="alignCenter" aria-pressed="false" title="Centre">Centre</button>
                                <button type="button" class="editor__btn" data-action="alignRight" aria-pressed="false" title="Align right">Right</button>
                                <button type="button" class="editor__btn" data-action="alignJustify" aria-pressed="false" title="Justify">Justify</button>

                                <span class="editor__sep" aria-hidden="true"></span>

                                <button type="button" class="editor__btn" data-action="image" title="Add a picture">Add picture</button>

                                <span class="editor__count" id="body-count"></span>
                            </div>

                            <div class="editor__surface" id="body-editor"></div>

                            {{-- Opened by the toolbar button; never shown. --}}
                            <input type="file" id="body-image" class="editor__file"
                                   accept="image/jpeg,image/png,image/webp"
                                   data-endpoint="{{ route('admin.blog.images') }}">

                            <textarea class="field__input field__input--code editor__area" id="body" name="body"
                                      rows="18" required>{{ old('body', json_encode($document)) }}</textarea>
                        </div>

                        <span class="field__hint">
                            Headings, lists, quotes, bold, italics, underline, strikethrough, code,
                            highlight, superscript, subscript, alignment, links and pictures. A link
                            has to start with https://, http:// or mailto: — anything else is refused
                            and the words stay as ordinary writing. Pictures must be JPG, PNG or WebP
                            and under 4MB.
                        </span>
                    </div>

                    <div class="save-bar">
                        <span class="save-bar__note">
                            {{ $post->exists && $post->isPublished()
                                ? 'This post is live, so saving changes the website straight away.'
                                : 'Saving keeps it a draft. Nothing reaches the website yet.' }}
                        </span>
                        <button type="submit" class="btn btn--primary">
                            {{ $post->exists ? 'Save changes' : 'Save draft' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>

        @if ($post->exists)
            <div class="panel mt-16">
                <div class="panel__header">
                    <div class="panel__title">
                        {{ $post->isPublished() ? 'On the website' : 'Not on the website yet' }}
                    </div>
                </div>

                <div class="panel__body">
                    <p class="t-muted" style="font-size:13px;margin:0 0 16px">
                        @if ($post->isPublished())
                            Published {{ $post->published_at->format('d M Y') }}. Taking it down keeps the post
                            here as a draft, so nothing is lost and it can go back up unchanged.
                        @else
                            Publishing puts it on the website straight away, dated today.
                        @endif
                    </p>

                    <form method="POST" action="{{ route('admin.blog.publish', $post) }}">
                        @csrf
                        <button type="submit"
                                class="btn {{ $post->isPublished() ? 'btn--outline' : 'btn--primary' }}">
                            {{ $post->isPublished() ? 'Take off the website' : 'Publish' }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="panel mt-16">
                <div class="panel__header">
                    <div class="panel__title">Delete</div>
                </div>

                <div class="panel__body">
                    <p class="t-muted" style="font-size:13px;margin:0 0 16px">
                        Deleting removes the post for good. There is no undo and no trash to recover it from.
                        To hide it instead, take it off the website above.
                    </p>

                    <form method="POST" action="{{ route('admin.blog.destroy', $post) }}"
                          onsubmit="return confirm('Delete this post for good? This cannot be undone.')">
                        @csrf
                        <button type="submit" class="btn btn--danger">Delete this post</button>
                    </form>
                </div>
            </div>
        @endif

    </div>

    {{-- Built from resources/js/admin-blog-editor.js by: npm run build:admin-editor --}}
    <script src="{{ asset('js/admin-blog-editor.js') }}" defer></script>
@endsection
