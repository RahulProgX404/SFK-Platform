{{--
    The title band of a record's sheet on the record pages of the apps (AppViewRecord::showsRecordHead(); styles in
    core::filament.detail-styles): the record's title (注番, 売上No, 取引先名, …), the top of the sheet its sections continue.
    @var string|\Illuminate\Contracts\Support\Htmlable $title
--}}
<header class="sfk-record-head">
    <h2 class="sfk-record-head-title">{{ $title }}</h2>
</header>
