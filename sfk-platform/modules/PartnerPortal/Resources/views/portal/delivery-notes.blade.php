@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\Sales\Models\DeliveryNote> $notes */
@endphp

@section('title', '納品書')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['納品書', null]]])
            <h1>納品書</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.export', 'delivery-notes') }}" class="pp-button is-secondary">CSVダウンロード</a>
        </div>
    </div>

    <section class="pp-card">
        <form class="pp-toolbar" method="GET" action="{{ route('partner.delivery-notes') }}" role="search" data-live-search>
            <input class="pp-input" type="search" name="q" value="{{ $search }}" placeholder="納品書番号・品名・注番で検索" aria-label="検索">
            <input class="pp-input" type="month" name="month" value="{{ $month }}" aria-label="納品月" data-autosubmit>
            <span data-live-part="clear">
                @if ($search !== null || $month !== null)
                    <a href="{{ route('partner.delivery-notes') }}" class="pp-button is-secondary is-small">クリア</a>
                @endif
            </span>
        </form>

        <div data-live-part="results">
        @if ($notes->isEmpty())
            <p class="pp-empty">該当する納品書はありません。</p>
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th>納品書番号</th>
                            <th>納品日</th>
                            <th class="is-num">明細</th>
                            <th class="is-num">金額（税抜）</th>
                            <th class="is-num">消費税</th>
                            <th class="is-num">合計</th>
                            <th class="is-center">PDF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($notes as $note)
                            <tr class="is-link" data-href="{{ route('partner.delivery-notes.show', $note->id) }}">
                                <td class="pp-num"><a href="{{ route('partner.delivery-notes.show', $note->id) }}">{{ $note->number }}</a></td>
                                <td class="pp-num">{{ $note->sold_on?->format('Y/m/d') }}</td>
                                <td class="is-num">{{ number_format((int) $note->getAttribute('lines_count')) }}</td>
                                <td class="is-num">¥{{ number_format((int) $note->subtotal) }}</td>
                                <td class="is-num">¥{{ number_format((int) $note->tax_total) }}</td>
                                <td class="is-num">¥{{ number_format((int) $note->subtotal + (int) $note->tax_total) }}</td>
                                <td class="is-center"><a href="{{ route('partner.delivery-notes.pdf', $note->id) }}" target="_blank" rel="noopener" class="pp-button is-secondary is-small">PDF</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partner-portal::portal.partials.pager', ['items' => $notes])
        @endif
        </div>
    </section>
@endsection
