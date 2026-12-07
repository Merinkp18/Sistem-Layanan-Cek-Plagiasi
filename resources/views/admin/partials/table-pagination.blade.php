@if ($paginator->hasPages())
    @php
        $lastPage = $paginator->lastPage();
        $currentPage = $paginator->currentPage();
        $startPage = max(1, $currentPage - 1);
        $endPage = min($lastPage, $currentPage + 1);
        $pageItems = [];

        if ($lastPage <= 5) {
            $pageItems = range(1, $lastPage);
        } else {
            if ($startPage > 1) {
                $pageItems[] = 1;
                if ($startPage > 2) {
                    $pageItems[] = '...';
                }
            }
            foreach (range($startPage, $endPage) as $pageNumber) {
                $pageItems[] = $pageNumber;
            }
            if ($endPage < $lastPage) {
                if ($endPage < $lastPage - 1) {
                    $pageItems[] = '...';
                }
                $pageItems[] = $lastPage;
            }
        }
    @endphp
    <nav class="admin-submissions-pagination admin-table-pagination" aria-label="{{ $label }}">
        <div>
            @if ($paginator->previousPageUrl())
                <a aria-label="Halaman sebelumnya" href="{{ $paginator->previousPageUrl() }}{{ $fragment ?? '' }}">‹</a>
            @else
                <span aria-hidden="true">‹</span>
            @endif
            @foreach ($pageItems as $pageNumber)
                @if ($pageNumber === '...')
                    <span class="pagination-ellipsis" aria-hidden="true">…</span>
                @elseif ($pageNumber === $currentPage)
                    <strong aria-current="page">{{ $pageNumber }}</strong>
                @else
                    <a aria-label="Halaman {{ $pageNumber }}" href="{{ $paginator->url($pageNumber) }}{{ $fragment ?? '' }}">{{ $pageNumber }}</a>
                @endif
            @endforeach
            @if ($paginator->nextPageUrl())
                <a aria-label="Halaman berikutnya" href="{{ $paginator->nextPageUrl() }}{{ $fragment ?? '' }}">›</a>
            @else
                <span aria-hidden="true">›</span>
            @endif
        </div>
    </nav>
@endif
