{{-- 取引先ポータルのご案内 (PP-14): printed and posted to a 取引先 with its 初回ログインコード. --}}
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>取引先ポータルのご案内 | {{ $partner->name }}</title>
    <link rel="stylesheet" href="{{ \App\Modules\Filament\BasePanelProvider::FONT_STYLESHEET }}">
    <style>
        @page { size: A4; margin: 20mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f5; color: #1f2937; font-family: 'Noto Sans JP', sans-serif; font-size: 15px; line-height: 1.8; }
        .sheet { width: 210mm; min-height: 297mm; margin: 24px auto; padding: 20mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .12); }
        .tools { text-align: center; margin: 24px 0 0; }
        .tools button { height: 44px; padding: 0 28px; border: 0; border-radius: 6px; background: #05467E; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .to { font-size: 18px; font-weight: 700; }
        .from { text-align: right; }
        h1 { margin: 28px 0 20px; font-size: 22px; text-align: center; letter-spacing: .1em; }
        table { width: 100%; margin: 20px 0; border-collapse: collapse; }
        th, td { padding: 12px 16px; border: 1px solid #9ca3af; text-align: left; }
        th { width: 34%; background: #f3f4f6; font-weight: 700; }
        td.code { font-size: 26px; font-weight: 700; letter-spacing: .12em; font-variant-numeric: tabular-nums; }
        ol { padding-left: 1.4em; }
        .note { margin-top: 24px; font-size: 13px; color: #4b5563; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } .tools { display: none; } }
    </style>
</head>
<body>
    <div class="tools"><button type="button" onclick="window.print()">印刷する</button></div>
    <div class="sheet">
        <p class="to">{{ $partner->name }} 御中</p>
        <p class="from">{{ now()->format('Y年n月j日') }}<br>{{ $company }}</p>

        <h1>取引先ポータルのご案内</h1>

        <p>平素より格別のお引き立てを賜り、厚く御礼申し上げます。<br>
        納品書・請求書のご確認やお問い合わせができる「取引先ポータル」をご用意いたしました。下記の内容で初回登録をお願いいたします。</p>

        <table>
            <tr><th>アドレス</th><td>{{ $url }}</td></tr>
            <tr><th>取引先コード</th><td class="code">{{ $partner->code }}</td></tr>
            <tr><th>初回ログインコード</th><td class="code">{{ $code }}</td></tr>
            <tr><th>有効期限</th><td>{{ $expiresAt }}</td></tr>
        </table>

        <p><strong>ご登録の手順</strong></p>
        <ol>
            <li>上記のアドレスを開き、「初回ログインコードのご案内」を選びます。</li>
            <li>取引先コードと初回ログインコードを入力します。</li>
            <li>メールアドレスを入力し、届いた6桁の確認番号とパスワードを入力すると、ご利用いただけます。</li>
        </ol>
        <p>次回からは、メールアドレスとパスワードでログインできます。</p>

        <p class="note">初回ログインコードは一度だけ使えます。有効期限が過ぎた場合やご不明な点は、当社の担当者までお問い合わせください。</p>
    </div>
</body>
</html>
