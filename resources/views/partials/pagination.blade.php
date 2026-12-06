@if ($paginator->hasPages())
    <nav class="row gap8" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="btn gh sm" style="opacity:.45">Previous</span>
        @else
            <a class="btn gh sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
        @endif
        <span class="sm mute">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn gh sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
        @else
            <span class="btn gh sm" style="opacity:.45">Next</span>
        @endif
    </nav>
@endif
