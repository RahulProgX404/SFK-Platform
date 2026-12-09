@php($company = (string) config('partner-portal.company.name'))
<div class="pp-auth-brand">
    <span class="pp-brand-mark" aria-hidden="true">{{ mb_substr($company, 0, 2) }}</span>
    <span>
        <strong>{{ $company }}</strong>
        <span>取引先ポータル</span>
    </span>
</div>
