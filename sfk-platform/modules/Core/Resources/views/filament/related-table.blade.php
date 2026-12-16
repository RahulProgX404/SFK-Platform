{{--
    A related-record list on a record page (e.g. 入出庫履歴, 仕入履歴), used as a schema View with the view data
    title (optional, shown like a field label), columns (key: label), numeric (keys aligned right), rows (key: value) and urls (record link per row, or null),
    and optionally empty (why / action / href: the empty state of the list). Without rows, a titled list says why it is
    empty and the next step (user 2026-12-16, the 10 states — replacing the earlier "no message" rule); not in print. The title and the table are one element (`sfk-related`), so
    the record page and the entry form put both on a row of their own, the title over the table.
--}}
@once
    <style>
        .sfk-related-table { overflow-x: auto; }
        .sfk-related-table table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .sfk-related-table th { padding: 8px 12px; background: var(--kt-blue-soft); color: var(--kt-label); text-align: start; white-space: nowrap; }
        .sfk-related-table td { padding: 6px 12px; border-top: 1px solid var(--kt-border); color: var(--kt-text); }
        .sfk-related-table .is-number { text-align: end; font-variant-numeric: tabular-nums; }
        .sfk-related-table a { color: var(--kt-blue); }
        .sfk-related-table .sfk-related-icon { width: 1rem; height: 1rem; }
        .sfk-related-title { margin: 0 0 6px; color: var(--kt-label); font-size: .875rem; font-weight: 700; }
    </style>
@endonce

@if (filled($title ?? null) || $rows !== [])
<div class="sfk-related">
@if (filled($title ?? null))
    <p class="sfk-related-title">{{ $title }}</p>
@endif

@if ($rows !== [])
    <div class="sfk-related-table">
        <table>
            <thead>
                <tr>
                    @if (array_filter($urls ?? []) !== [])
                        <th><span class="fi-sr-only">レコード</span></th>
                    @endif
                    @foreach ($columns as $key => $label)
                        <th @class(['is-number' => in_array($key, $numeric ?? [], true)])>{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $index => $row)
                    <tr>
                        @if (array_filter($urls ?? []) !== [])
                            <td>
                                @if (($urls[$index] ?? null) !== null)
                                    <a href="{{ $urls[$index] }}" title="レコードを開く">
                                        <x-filament::icon icon="heroicon-o-document-text" class="sfk-related-icon" />
                                        <span class="fi-sr-only">レコードを開く</span>
                                    </a>
                                @endif
                            </td>
                        @endif
                        @foreach ($columns as $key => $label)
                            <td @class(['is-number' => in_array($key, $numeric ?? [], true)])>{{ $row[$key] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@elseif (filled($title ?? null) && ! (isset($this) && ($this->printMode ?? false)))
    <x-core::empty-state compact
        :why="$empty['why'] ?? $title.'はまだありません。関連するレコードが登録されると、ここに一覧で表示されます。'"
        :action="$empty['action'] ?? null" :href="$empty['href'] ?? null" />
@endif
</div>
@endif
