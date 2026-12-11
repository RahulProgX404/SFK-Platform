{{-- 確認番号 of はじめてご利用の方 (PP-14). --}}
<x-mail::message>
{{ $partner }} 様

取引先ポータルの登録画面に、次の確認番号を入力してください。

<x-mail::panel>
<span style="font-size: 28px; font-weight: 700; letter-spacing: 6px;">{{ $code }}</span>
</x-mail::panel>

有効期限は{{ $minutes }}分です。

お心当たりがない場合は、このメールを破棄してください。

{{ $company }}
</x-mail::message>
