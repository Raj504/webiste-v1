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
                            The buttons only add or remove the "## " and "- " that the
                            format already uses, so what is typed and what is stored stay
                            the same plain text. There is no rich-text editor here on
                            purpose: one would produce HTML, and the website renders
                            blocks, not markup.
                        --}}
                        <div class="editor">
                            <div class="editor__bar">
                                <button type="button" class="editor__btn" data-prefix="## ">Heading</button>
                                <button type="button" class="editor__btn" data-prefix="- ">Bullet</button>
                                <span class="editor__count" id="body-count"></span>
                            </div>

                            <textarea class="field__input field__input--code editor__area" id="body" name="body"
                                      rows="18" required>{{ old('body', $post->body) }}</textarea>
                        </div>

                        <span class="field__hint">
                            Blank line between paragraphs. A line starting with <strong>##&nbsp;</strong> is a
                            heading, a line starting with <strong>-&nbsp;</strong> is a bullet. Nothing else is
                            read as formatting, and any HTML you paste is shown as plain text rather than used.
                        </span>
                    </div>

                    <div class="field">
                        <label class="field__label">How it will read</label>
                        <div class="post-preview" id="body-preview"></div>
                        <span class="field__hint">
                            Updates as you type. The website sets this in a serif face at a larger size;
                            what matters here is which lines became headings and bullets.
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

    {{--
        The writing box: two buttons and a live preview.

        The parsing below is a copy of BlogPost::bodyBlocks() in
        app/Models/BlogPost.php. The server is what actually decides how a post
        is split up; this is only the picture of it. If you change the format in
        one place, change it in the other.

        Every piece of text goes in with textContent, never innerHTML. That is
        not a detail: it is the same promise the stored format makes, so a post
        with a script tag in it looks like text here as well as on the website.
    --}}
    <script>
        (function () {
            var textarea = document.getElementById('body');
            var preview  = document.getElementById('body-preview');
            var counter  = document.getElementById('body-count');

            if (textarea === null) {
                return;
            }

            // Same figure as BlogPost::WORDS_PER_MINUTE.
            var WORDS_PER_MINUTE = 200;

            /**
             * Splits the written text into blocks: {type:'p'|'h2'|'ul', ...}.
             */
            function toBlocks(text) {
                var blocks    = [];
                var paragraph = [];
                var items     = [];

                function flushParagraph() {
                    if (paragraph.length > 0) {
                        blocks.push({ type: 'p', text: paragraph.join(' ') });
                        paragraph = [];
                    }
                }

                function flushList() {
                    if (items.length > 0) {
                        blocks.push({ type: 'ul', items: items });
                        items = [];
                    }
                }

                var lines = text.replace(/\r\n/g, '\n').split('\n');

                for (var i = 0; i < lines.length; i++) {
                    var line = lines[i].trim();

                    if (line === '') {
                        flushParagraph();
                        flushList();
                        continue;
                    }

                    if (line.indexOf('## ') === 0) {
                        flushParagraph();
                        flushList();
                        blocks.push({ type: 'h2', text: line.slice(3).trim() });
                        continue;
                    }

                    if (line.indexOf('- ') === 0) {
                        flushParagraph();
                        items.push(line.slice(2).trim());
                        continue;
                    }

                    flushList();
                    paragraph.push(line);
                }

                flushParagraph();
                flushList();

                return blocks;
            }

            /**
             * How long the text takes to read, at least a minute. Same sum as
             * BlogPost::readingMinutesFor().
             */
            function readingMinutes(text) {
                var words = text.replace(/## /g, '').replace(/- /g, '')
                    .split(/\s+/).filter(function (word) { return word !== ''; }).length;

                return Math.max(Math.ceil(words / WORDS_PER_MINUTE), 1);
            }

            function redraw() {
                var text   = textarea.value;
                var blocks = toBlocks(text);

                if (counter !== null) {
                    counter.textContent = readingMinutes(text) + ' min read';
                }

                if (preview === null) {
                    return;
                }

                preview.textContent = '';

                if (blocks.length === 0) {
                    var empty = document.createElement('p');
                    empty.className = 'post-preview__empty';
                    empty.textContent = 'Nothing written yet.';
                    preview.appendChild(empty);
                    return;
                }

                for (var i = 0; i < blocks.length; i++) {
                    var block = blocks[i];

                    if (block.type === 'h2') {
                        var heading = document.createElement('div');
                        heading.className = 'post-preview__h2';
                        heading.textContent = block.text;
                        preview.appendChild(heading);
                        continue;
                    }

                    if (block.type === 'ul') {
                        var list = document.createElement('ul');
                        for (var j = 0; j < block.items.length; j++) {
                            var item = document.createElement('li');
                            item.textContent = block.items[j];
                            list.appendChild(item);
                        }
                        preview.appendChild(list);
                        continue;
                    }

                    var para = document.createElement('p');
                    para.textContent = block.text;
                    preview.appendChild(para);
                }
            }

            /**
             * Puts the given prefix on every line the cursor or selection
             * touches, or takes it off when all of them already have it.
             */
            function togglePrefix(prefix) {
                var value = textarea.value;
                var from  = textarea.selectionStart;
                var to    = textarea.selectionEnd;

                // Widen the selection out to whole lines.
                var lineStart = value.lastIndexOf('\n', from - 1) + 1;
                var lineEnd   = value.indexOf('\n', to);
                if (lineEnd === -1) {
                    lineEnd = value.length;
                }

                var lines = value.slice(lineStart, lineEnd).split('\n');

                var allHavePrefix = lines.every(function (line) {
                    return line.trim() === '' || line.indexOf(prefix) === 0;
                });

                var changed = lines.map(function (line) {
                    if (line.trim() === '') {
                        return line;
                    }

                    if (allHavePrefix) {
                        return line.slice(prefix.length);
                    }

                    // Swap one prefix for the other rather than stacking them.
                    var bare = line.replace(/^(## |- )/, '');

                    return prefix + bare;
                }).join('\n');

                textarea.value = value.slice(0, lineStart) + changed + value.slice(lineEnd);

                // Leave the cursor on the lines that were just changed.
                textarea.selectionStart = lineStart;
                textarea.selectionEnd   = lineStart + changed.length;
                textarea.focus();

                redraw();
            }

            var buttons = document.querySelectorAll('.editor__btn');
            for (var b = 0; b < buttons.length; b++) {
                buttons[b].addEventListener('click', function (event) {
                    togglePrefix(event.currentTarget.getAttribute('data-prefix'));
                });
            }

            textarea.addEventListener('input', redraw);

            redraw();
        })();
    </script>
@endsection
