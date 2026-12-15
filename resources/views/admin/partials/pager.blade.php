{{--
    Pagination for the admin lists.

    Laravel 9's built-in pagination views are written for Tailwind, and there is
    no Tailwind on this side — the admin pages load public/css/shared.css. So
    calling ->links() with no argument renders bare unstyled markup. Every admin
    list calls ->links('admin.partials.pager') instead and gets this.

    Prev / next plus a count, not numbered pages: an operator scanning a list
    does not jump to page 7, and this needs no new CSS.

    Use: {{ $gyms->links('admin.partials.pager') }}
--}}
@if ($paginator->hasPages())
    <div class="flex items-center justify-between gap-12 mt-16 flex-wrap">

        <div class="t-muted" style="font-size:12px">
            Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}
            of {{ number_format($paginator->total()) }}
        </div>

        <div class="flex gap-8">
            @if ($paginator->onFirstPage())
                <span class="btn btn--ghost btn--sm" style="opacity:0.4">← Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="btn btn--ghost btn--sm">← Previous</a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="btn btn--ghost btn--sm">Next →</a>
            @else
                <span class="btn btn--ghost btn--sm" style="opacity:0.4">Next →</span>
            @endif
        </div>

    </div>
@endif
