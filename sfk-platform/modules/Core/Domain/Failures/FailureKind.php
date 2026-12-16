<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Failures;

/**
 * Why something did not work, told the same way on every screen (user 2026-12-16, the 10 states): what failed, whose
 * fault it is (the person's input, their access rights, the session, the network, this system or an outside service)
 * and what to do now. The error pages (core::errors.page), the error box of the screens (Core states.js, from the JSON
 * of Failures::json()) and the 取引先ポータル read these texts; nothing else words a failure.
 */
enum FailureKind: string
{
    case Input = 'input';
    case Permission = 'permission';
    case Session = 'session';
    case NotFound = 'not-found';
    case TooMany = 'too-many';
    case Ours = 'ours';
    case ThirdParty = 'third-party';
    case Maintenance = 'maintenance';
    case Network = 'network';

    public static function fromStatus(int $status): self
    {
        return match (true) {
            $status === 401, $status === 419 => self::Session,
            $status === 403 => self::Permission,
            $status === 404, $status === 410 => self::NotFound,
            $status === 429 => self::TooMany,
            $status === 503 => self::Maintenance,
            $status === 502, $status === 504 => self::ThirdParty,
            $status >= 400 && $status < 500 => self::Input,
            default => self::Ours,
        };
    }

    /** What failed (the heading). */
    public function title(): string
    {
        return match ($this) {
            self::Input => '送信された内容を受け付けられませんでした',
            self::Permission => 'この操作を行う権限がありません',
            self::Session => 'ログインの有効期限が切れました',
            self::NotFound => 'ページが見つかりません',
            self::TooMany => '操作が続いたため、少しお待ちください',
            self::Ours => 'システムで問題が発生しました',
            self::ThirdParty => '外部サービスとの通信に失敗しました',
            self::Maintenance => 'ただいまメンテナンス中です',
            self::Network => 'サーバーに接続できませんでした',
        };
    }

    /** Whose fault it is, as a short tag. */
    public function whose(): string
    {
        return match ($this) {
            self::Input => '入力内容',
            self::Permission => 'アクセス権',
            self::Session => 'ログイン',
            self::NotFound => 'リンク先',
            self::TooMany => '利用制限',
            self::Ours => 'システム側',
            self::ThirdParty => '外部サービス',
            self::Maintenance => 'システム側',
            self::Network => '通信環境',
        };
    }

    /** Why it happened, in one sentence that says whose fault it is. */
    public function cause(): string
    {
        return match ($this) {
            self::Input => '送信された内容に、受け付けられない値が含まれていました。',
            self::Permission => 'あなたのアカウントには、この画面または操作の権限が設定されていません。システムの不具合ではありません。',
            self::Session => '一定時間操作がなかったため、安全のためにログインが切れました。',
            self::NotFound => 'リンク先のレコードが削除されたか、アドレスが変わった可能性があります。',
            self::TooMany => '短い時間に同じ操作が続いたため、不正利用を防ぐ制限がかかりました。',
            self::Ours => 'システム側の問題です。あなたの操作に誤りはありません。',
            self::ThirdParty => 'メール送信やファイル保存などに使う外部サービスが、一時的に応答していません。あなたの操作に誤りはありません。',
            self::Maintenance => 'システムの更新作業を行っています。',
            self::Network => 'インターネット接続が切れているか、不安定です。',
        };
    }

    /** What to do now. */
    public function fix(): string
    {
        return match ($this) {
            self::Input => '入力内容を確認して、もう一度送信してください。',
            self::Permission => '必要な場合は「権限を依頼する」で管理者に依頼してください。前の画面に戻って作業を続けることもできます。',
            self::Session => 'もう一度ログインしてください。入力中の内容はこのブラウザに保存してあり、ログイン後に同じ画面で元に戻ります。',
            self::NotFound => '一覧から探し直すか、ホームから開き直してください。',
            self::TooMany => '1分ほど待ってから、もう一度お試しください。',
            self::Ours => '入力した内容はそのまま残っています。もう一度お試しください。続く場合は、参照番号を添えて管理者に連絡してください。',
            self::ThirdParty => '入力した内容はそのまま残っています。数分待ってから、もう一度お試しください。',
            self::Maintenance => '数分後にもう一度お試しください。入力した内容はそのまま残っています。',
            self::Network => '接続を確認してから「再試行」を押してください。入力した内容はそのまま残っています。',
        };
    }

    /** Trying the same thing again may work (the screens offer 再試行). */
    public function retryable(): bool
    {
        return in_array($this, [self::Ours, self::ThirdParty, self::Maintenance, self::Network, self::TooMany], true);
    }

    /** @return array{kind: string, title: string, whose: string, cause: string, fix: string, retry: bool} */
    public function toArray(): array
    {
        return [
            'kind' => $this->value,
            'title' => $this->title(),
            'whose' => $this->whose(),
            'cause' => $this->cause(),
            'fix' => $this->fix(),
            'retry' => $this->retryable(),
        ];
    }
}
