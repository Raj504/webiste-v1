@extends('admin.layout')

@section('title', 'Blog')
@section('heading', 'Blog')
@section('sub', $publishedCount . ' published · ' . $draftCount . ' draft')

@section('actions')
    <a href="{{ route('admin.blog.create') }}" class="btn btn--primary btn--sm">Write a post</a>
@endsection

@section('content')
    <div class="panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Topic</th>
                    <th>Status</th>
                    <th>Read</th>
                    <th>Published</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($posts as $post)
                    <tr>
                        <td>
                            <a href="{{ route('admin.blog.edit', $post) }}" style="color:inherit;font-weight:600">
                                {{ $post->title }}
                            </a>
                            <br>
                            <span class="t-muted" style="font-size:11px">/blog/{{ $post->slug }}</span>
                        </td>
                        <td>{{ $post->topic }}</td>
                        <td>
                            @if ($post->isPublished())
                                <span class="pill pill--green">Live</span>
                            @else
                                <span class="pill pill--grey">Draft</span>
                            @endif
                        </td>
                        <td>{{ $post->reading_minutes }} min</td>
                        <td class="t-muted" style="font-size:12px">
                            {{ $post->published_at ? $post->published_at->format('d M Y') : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="t-muted text-center" style="padding:32px">
                            No posts yet. Write the first one.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $posts->links('admin.partials.pager') }}
@endsection
