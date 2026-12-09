{{-- Paging of a portal list: 全N件 and the page links (at most 7). --}}
@php /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator $items */ @endphp
@if ($items->total() > 0)
    <div class="pp-pager">
        <span class="pp-num">全{{ number_format($items->total()) }}件中 {{ number_format($items->firstItem()) }}–{{ number_format($items->lastItem()) }}件</span>
        @if ($items->lastPage() > 1)
            <nav aria-label="ページ">
                @php($from = max(1, min($items->currentPage() - 3, $items->lastPage() - 6)))
                @if ($items->currentPage() > 1)
                    <a href="{{ $items->previousPageUrl() }}" aria-label="前のページ">‹</a>
                @endif
                @for ($page = $from; $page <= min($items->lastPage(), $from + 6); $page++)
                    @if ($page === $items->currentPage())
                        <span class="is-current">{{ $page }}</span>
                    @else
                        <a href="{{ $items->url($page) }}">{{ $page }}</a>
                    @endif
                @endfor
                @if ($items->hasMorePages())
                    <a href="{{ $items->nextPageUrl() }}" aria-label="次のページ">›</a>
                @endif
            </nav>
        @endif
    </div>
@endif
