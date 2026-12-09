@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\Purchasing\Models\PaymentLine> $payments */
    /** @var \Illuminate\Support\Collection<int, \Modules\Purchasing\Models\PayableMonth> $months */
@endphp

@section('title', 'お支払い状況')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['お支払い状況', null]]])
            <h1>お支払い状況</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.export', 'payments') }}" class="pp-button is-secondary">CSVダウンロード</a>
        </div>
    </div>

    <div class="pp-grid is-2">
        <section class="pp-card">
            <header class="pp-card-head"><h2>お支払い履歴</h2></header>
            @if ($payments->isEmpty())
                <p class="pp-empty">お支払いはまだありません。</p>
            @else
                <div class="pp-table-wrap">
                    <table class="pp-table">
                        <thead>
                            <tr><th>支払日</th><th>金種</th><th class="is-num">支払額</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($payments as $line)
                                <tr>
                                    <td class="pp-num">{{ ($line->withdrawn_on ?? $line->payment->paid_on)->format('Y/m/d') }}</td>
                                    <td>{{ $line->method }}</td>
                                    <td class="is-num">¥{{ number_format($line->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @include('partner-portal::portal.partials.pager', ['items' => $payments])
            @endif
        </section>

        <section class="pp-card">
            <header class="pp-card-head"><h2>月別の残高</h2></header>
            @if ($months->isEmpty())
                <p class="pp-empty">データはまだありません。</p>
            @else
                <div class="pp-table-wrap">
                    <table class="pp-table">
                        <thead>
                            <tr><th>年月</th><th class="is-num">当月仕入額</th><th class="is-num">お支払額</th><th class="is-num">当月残高</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($months as $month)
                                <tr>
                                    <td class="pp-num">{{ $month->month_start->format('Y年n月') }}</td>
                                    <td class="is-num">¥{{ number_format($month->month_total) }}</td>
                                    <td class="is-num">¥{{ number_format($month->paid) }}</td>
                                    <td class="is-num">¥{{ number_format($month->closing_balance) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
