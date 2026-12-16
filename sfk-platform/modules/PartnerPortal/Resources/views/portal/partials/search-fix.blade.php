{{-- A search shown with its typo fixed (PortalPageController::corrected, user 2026-12-16): what happened in one plain
     sentence, then the search as typed (?exact=1) and クリア. Styles: Core states.css (.sfk-search-fix). --}}
@if (filled($typedAs ?? null))
    <div class="sfk-search-fix" role="status">
        <svg class="sfk-search-fix-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" /></svg>
        <p class="sfk-search-fix-text">「{{ $typedAs }}」に一致するものがなかったため、近い言葉<strong>「{{ $search }}」</strong>の結果を表示しています。</p>
        <span class="sfk-search-fix-actions">
            <a href="{{ request()->fullUrlWithQuery(['q' => $typedAs, 'exact' => 1, 'page' => null]) }}">「{{ $typedAs }}」で検索し直す</a>
            <a href="{{ request()->fullUrlWithQuery(['q' => null, 'exact' => null, 'page' => null]) }}">検索をクリア</a>
        </span>
    </div>
@endif
