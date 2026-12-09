@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Support\Collection<int, \Modules\Sales\Models\ReceivableMonth> $months */
@endphp

@section('title', '取引明細')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['取引明細', null]]])
            <h1>取引明細</h1>
        </div>
        <div class="pp-actions pp-no-print">
            <button type="button" class="pp-button is-secondary" data-print>印刷</button>
        </div>
    </div>

    <section class="pp-card">
        @if ($months->isEmpty())
            <p class="pp-empty">取引明細はまだありません。</p>
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th>年月</th>
                            <th class="is-num">前月残高</th>
                            <th class="is-num">ご入金額</th>
                            <th class="is-num">差引残高</th>
                            <th class="is-num">お買上額（税抜）</th>
                            <th class="is-num">消費税</th>
                            <th class="is-num">当月お買上額</th>
                            <th class="is-num">当月残高</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($months as $month)
                            <tr>
                                <td class="pp-num">{{ $month->month_start->format('Y年n月') }}</td>
                                <td class="is-num">¥{{ number_format($month->previous_balance) }}</td>
                                <td class="is-num">¥{{ number_format($month->received) }}</td>
                                <td class="is-num">¥{{ number_format($month->net_balance) }}</td>
                                <td class="is-num">¥{{ number_format($month->sales_amount) }}</td>
                                <td class="is-num">¥{{ number_format($month->tax_amount + $month->tax_adjustment) }}</td>
                                <td class="is-num">¥{{ number_format($month->month_total) }}</td>
                                <td class="is-num">¥{{ number_format($month->closing_balance) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
