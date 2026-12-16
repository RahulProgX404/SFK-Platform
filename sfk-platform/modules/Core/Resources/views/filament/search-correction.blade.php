{{-- A search shown with its typo fixed (AppListRecords → Concerns\Lists\ListEmptyState, user 2026-12-16): what happened
     in one sentence — nothing matched what was typed, so the nearest spelling was searched — then the way back to the
     words as typed and 検索を解除. Styles: Core states.css (.sfk-search-fix). --}}
<div class="sfk-search-fix" role="status">
    <svg class="sfk-search-fix-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" /></svg>
    <p class="sfk-search-fix-text">「{{ $page->searchTypedAs }}」に一致するレコードがなかったため、近い表記の<strong>「{{ $page->tableSearch }}」</strong>で検索しました。</p>
    <span class="sfk-search-fix-actions">
        <button type="button" wire:click="searchAsTyped">「{{ $page->searchTypedAs }}」のまま検索する</button>
        <button type="button" wire:click="clearListSearch">検索を解除</button>
    </span>
</div>
