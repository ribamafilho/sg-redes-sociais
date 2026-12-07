@if ($paginator->hasPages())
    <nav class="pager" aria-label="Paginação">
        @if ($paginator->onFirstPage())<span class="muted">Anterior</span>@else<a href="{{ $paginator->previousPageUrl() }}">Anterior</a>@endif
        <span class="muted small">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Próxima</a>@else<span class="muted">Próxima</span>@endif
    </nav>
@endif
