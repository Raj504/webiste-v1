{{--
    Write a new post, or edit one that exists. Both use this file; $post->exists
    is what tells them apart.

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
    <form method="POST"
          action="{{ $post->exists ? route('admin.blog.update', $post) : route('admin.blog.store') }}">
        @csrf

        <div class="panel">
            <div class="field">
                <label class="field__label" for="title">Title</label>
                <input class="field__input" type="text" id="title" name="title" maxlength="200" required
                       value="{{ old('title', $post->title) }}">
            </div>

            <div class="field">
                <label class="field__label" for="standfirst">Standfirst</label>
                <textarea class="field__input" id="standfirst" name="standfirst" rows="2" maxlength="300" required
                          placeholder="The sentence or two under the title.">{{ old('standfirst', $post->standfirst) }}</textarea>
                <span class="t-muted" style="font-size:11px">
                    Also what Google and a shared link show, so write it for someone who has not opened the post yet.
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
                    <span class="t-muted" style="font-size:11px">
                        The address: /blog/<strong>{{ $post->slug ?: 'this-part' }}</strong>.
                        Changing it on a live post breaks any link already shared.
                    </span>
                </div>
            </div>

            <div class="field">
                <label class="field__label" for="body">The post</label>
                <textarea class="field__input" id="body" name="body" rows="22" required
                          style="font-family:var(--font-mono,monospace);line-height:1.6">{{ old('body', $post->body) }}</textarea>
                <span class="t-muted" style="font-size:11px">
                    Blank line between paragraphs. A line starting with
                    <strong>##&nbsp;</strong> is a heading, a line starting with
                    <strong>-&nbsp;</strong> is a bullet. Nothing else is read as formatting,
                    and any HTML you paste is shown as plain text rather than used.
                    Reading time is worked out from this when you save.
                </span>
            </div>

            <button type="submit" class="btn btn--primary">
                {{ $post->exists ? 'Save changes' : 'Save draft' }}
            </button>
        </div>
    </form>

    @if ($post->exists)
        <div class="panel mt-20">
            <div class="panel__header">
                <div class="panel__title">
                    {{ $post->isPublished() ? 'On the website' : 'Not on the website yet' }}
                </div>
            </div>

            <p class="t-muted" style="font-size:13px;margin:0 0 16px">
                @if ($post->isPublished())
                    Published {{ $post->published_at->format('d M Y') }}. Taking it down keeps the post here
                    as a draft, so nothing is lost and it can go back up unchanged.
                @else
                    Publishing puts it on the website straight away, dated today.
                @endif
            </p>

            <form method="POST" action="{{ route('admin.blog.publish', $post) }}">
                @csrf
                <button type="submit" class="btn {{ $post->isPublished() ? 'btn--outline' : 'btn--primary' }}">
                    {{ $post->isPublished() ? 'Take off the website' : 'Publish' }}
                </button>
            </form>
        </div>

        <div class="panel mt-20">
            <div class="panel__header">
                <div class="panel__title">Delete</div>
            </div>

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
    @endif
@endsection
