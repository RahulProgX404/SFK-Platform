{{-- The step bar of はじめてご利用の方 (PP-14). $step: 1–3 --}}
<ol class="pp-signup-steps" aria-label="登録の手順">
    @foreach ([1 => '確認', 2 => 'メールアドレス', 3 => 'パスワード'] as $number => $label)
        <li @class(['is-done' => $number < $step, 'is-current' => $number === $step]) @if ($number === $step) aria-current="step" @endif>
            <span class="pp-signup-steps-number">{{ $number }}</span>
            <span>{{ $label }}</span>
        </li>
    @endforeach
</ol>
