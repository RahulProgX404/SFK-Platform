{{-- アカウントの切り替え succeeded inside the dialog: the whole window opens the new account's portal. --}}
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <title>アカウントの切り替え</title>
    @include('core::auth.account-history-script')
</head>
<body>
    <script>
        (() => {
            const url = @js($url);
            (window.top === window ? window : window.top).location.replace(url);
        })();
    </script>
    <noscript><a href="{{ $url }}">続ける</a></noscript>
</body>
</html>
