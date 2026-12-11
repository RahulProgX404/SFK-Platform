{{--
    Description of a delete confirmation (Modules\Core\Filament\Support\DeleteImpact): what is deleted with the records,
    then — as a warning — what deleting does to the records of other apps (RecordDeletion::impact()). A reference the
    model reviews (RecordDeletion::reviewUnlinking(), e.g. the 売上 of a 受注) lists its records as links, opened in a new tab so the
    confirmation stays; with several records deleted they are grouped by the record they belong to.
    $description: text or null; $impact: list of [app, text, blocks, groups?, hidden?].
--}}
@if (filled($description))
    <span class="sfk-delete-text">{{ $description }}</span>
@endif
@if ($impact !== [])
    <span class="sfk-delete-impact" role="alert">
        <span class="sfk-delete-impact-title">
            <x-filament::icon icon="heroicon-m-exclamation-triangle" />
            次のアプリのレコードにも影響します
        </span>
        @foreach ($impact as $row)
            <span @class(['sfk-delete-impact-row', 'is-blocking' => $row['blocks']])>
                <span class="sfk-delete-impact-app">{{ $row['app'] }}</span>
                <span>{{ $row['text'] }}</span>
            </span>
            @if (($row['groups'] ?? []) !== [])
                <span class="sfk-delete-links">
                    @foreach ($row['groups'] as $group)
                        <span class="sfk-delete-links-group">
                            @if ($group['owner'] !== null)
                                <span class="sfk-delete-links-owner">{{ $group['owner'] }}</span>
                            @endif
                            <span class="sfk-delete-links-list">
                                @foreach ($group['links'] as $link)
                                    <a href="{{ $link['url'] }}" target="_blank" rel="noopener" class="sfk-delete-link">{{ $link['label'] }}</a>
                                @endforeach
                            </span>
                        </span>
                    @endforeach
                    @if (($row['hidden'] ?? 0) > 0)
                        <span class="sfk-delete-links-more">ほか{{ $row['hidden'] }}件</span>
                    @endif
                </span>
            @endif
        @endforeach
    </span>
@endif
