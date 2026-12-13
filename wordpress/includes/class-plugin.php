<?php
declare(strict_types=1);

namespace CitPwnedPasswordCheck;

use WP_Error;
use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * - パスワードを決めるとき（管理画面でのユーザーの追加・変更、パスワードの再設定）：流出していれば断る
 * - ログインのとき：流出していれば、管理画面で知らせる（ログインは止めない）
 * 調べられなかったとき（問い合わせ先につながらないなど）は、どちらも通す。
 */
final class Plugin
{
    /** ログインに使ったパスワードが流出していた人に付ける印（ユーザーのメタ情報） */
    public const META_KEY = 'php_pwned_password_check_leaked';

    private const REJECT_MESSAGE = '<strong>エラー:</strong> このパスワードは、過去に流出したことがあります。別のパスワードにしてください。';

    public static function register(): void
    {
        add_action('user_profile_update_errors', [self::class, 'checkProfile'], 10, 3);
        add_action('validate_password_reset', [self::class, 'checkReset'], 10, 2);
        // WordPress のパスワードの確認（優先度 20）と、ほかのプラグインの確認が終わったあとに動かす
        add_filter('authenticate', [self::class, 'checkLogin'], 1000, 3);
        add_action('wp_set_password', [self::class, 'onPasswordChanged'], 10, 2);
        add_action('admin_notices', [self::class, 'notice']);
    }

    /**
     * 管理画面で、ユーザーを追加するとき・パスワードを変えるとき。
     * $user->user_pass は、新しいパスワードが入力されたときだけある。
     */
    public static function checkProfile($errors, $update, $user): void
    {
        if (!$errors instanceof WP_Error || $errors->has_errors() || !is_object($user)
            || !isset($user->user_pass) || !is_string($user->user_pass) || $user->user_pass === '') {
            return;
        }
        if (self::isLeaked(wp_unslash($user->user_pass)) === true) {
            $errors->add('pass', self::REJECT_MESSAGE, ['form-field' => 'pass1']);
        }
    }

    /**
     * 「パスワードをお忘れですか？」からの再設定のとき。
     */
    public static function checkReset($errors, $user): void
    {
        $pass = $_POST['pass1'] ?? '';
        if (!$errors instanceof WP_Error || $errors->has_errors() || !is_string($pass) || $pass === '') {
            return;
        }
        if (self::isLeaked(wp_unslash($pass)) === true) {
            $errors->add('password_reset_mismatch', self::REJECT_MESSAGE);
        }
    }

    /**
     * ログインのとき。ID・パスワードが通った人だけを調べる。
     * アプリケーションパスワードと XML-RPC のログインは、人が決めたパスワードではない・回数が多いので、調べない。
     */
    public static function checkLogin($user, $username, $password)
    {
        if (!$user instanceof WP_User || !is_string($password) || $password === ''
            || did_action('application_password_did_authenticate')
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
            return $user;
        }
        $leaked = self::isLeaked(wp_unslash($password));
        if ($leaked === true) {
            update_user_meta($user->ID, self::META_KEY, 1);
        } elseif ($leaked === false) {
            delete_user_meta($user->ID, self::META_KEY);
        }

        return $user;
    }

    /**
     * パスワードが変わったら、印を消す。
     */
    public static function onPasswordChanged($password, $userId): void
    {
        delete_user_meta((int)$userId, self::META_KEY);
    }

    /**
     * 印が付いている人に、管理画面の上で知らせる。パスワードを変えるまで出し続ける。
     */
    public static function notice(): void
    {
        $userId = get_current_user_id();
        if ($userId === 0 || !get_user_meta($userId, self::META_KEY, true)) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>ログインに使ったパスワードは、過去に流出したことがあります。<a href="%s">プロフィール</a>の画面で、別のパスワードに変えてください。</p></div>',
            esc_url(admin_url('profile.php'))
        );
    }

    /**
     * 流出していれば true、していなければ false、調べられなかったら null。
     */
    public static function isLeaked(string $password): ?bool
    {
        return PwnedPassword::check($password, [self::class, 'fetch']);
    }

    /**
     * ハッシュの先頭5文字で問い合わせて、返ってきた一覧を返す。失敗したら null。
     */
    public static function fetch(string $prefix): ?string
    {
        $response = wp_remote_get(PwnedPassword::URL . $prefix, [
            'timeout' => PwnedPassword::TIMEOUT,
            'user-agent' => PwnedPassword::USER_AGENT,
            // 毎回 800〜1,000 件の偽の行（回数が0）を混ぜてもらい、通信の大きさから調べた内容を推測されにくくする
            'headers' => ['Add-Padding' => 'true'],
        ]);
        if (is_wp_error($response)) {
            error_log('PHP Pwned Password Check: 流出の確認の問い合わせに失敗したため、確認せずに通しました。' . $response->get_error_message());

            return null;
        }
        $code = (int)wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            error_log(sprintf('PHP Pwned Password Check: 流出の確認の問い合わせが失敗したため（HTTP %d）、確認せずに通しました。', $code));

            return null;
        }

        return wp_remote_retrieve_body($response);
    }
}
