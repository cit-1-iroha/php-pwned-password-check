<?php
declare(strict_types=1);

namespace PwnedPasswordCheck;

use Authentication\IdentityInterface;
use Cake\Controller\Controller;
use Cake\Http\Client;
use Cake\Log\Log;
use Throwable;

/**
 * アプリから呼ぶところ。
 * - パスワードを決めるとき：rule() を、ユーザーのテーブルの入力チェックに足す（流出していれば断る）
 * - ログインのとき：checkLogin() を、ID・パスワードが通ったところで呼ぶ（流出していれば、ログインのあとに知らせる）
 */
final class PwnedPasswordCheck
{
    /** ログインに使ったパスワードが流出していた人の ID を、知らせるまで置いておくセッションのキー */
    public const SESSION_KEY = 'PwnedPasswordCheck.leakedUserId';

    public const REJECT_MESSAGE = 'このパスワードは、過去に流出したことがあります。別のパスワードにしてください。';

    public const NOTICE_MESSAGE = 'ログインに使ったパスワードは、過去に流出したことがあります。別のパスワードに変えてください。';

    /**
     * 入力チェックの規則。ユーザーのテーブル（UsersTable など）の validationDefault() で、次のように使う。
     *
     *     $validator->add('password', 'notPwned', \PwnedPasswordCheck\PwnedPasswordCheck::rule());
     *
     * 調べられなかったとき（問い合わせ先につながらないなど）は通す。
     *
     * @return array<string, mixed>
     */
    public static function rule(): array
    {
        return [
            'rule' => static fn(mixed $value): bool => !is_string($value) || $value === '' || self::isLeaked($value) !== true,
            'message' => self::REJECT_MESSAGE,
        ];
    }

    /**
     * ログインの処理で、ID・パスワードが通ったところで呼ぶ。
     * 流出していれば、その人の ID をセッションに置いておき、ログイン済みになった次の画面で知らせる（ログインは止めない）。
     *
     *     $result = $this->Authentication->getResult();
     *     if ($result && $result->isValid()) {
     *         \PwnedPasswordCheck\PwnedPasswordCheck::checkLogin($this);
     *
     * @param string $field パスワードの入力欄の名前
     */
    public static function checkLogin(Controller $controller, string $field = 'password'): void
    {
        $request = $controller->getRequest();
        $session = $request->getSession();
        // 前にほかの人が残したものを、別の人に知らせないように、先に消す
        $session->delete(self::SESSION_KEY);

        $identity = $request->getAttribute('identity');
        $password = $request->getData($field);
        if (!$identity instanceof IdentityInterface || !is_string($password) || $password === '') {
            return;
        }
        if (self::isLeaked($password) === true) {
            $session->write(self::SESSION_KEY, (string)$identity->getIdentifier());
        }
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
        try {
            $response = (new Client(['timeout' => PwnedPassword::TIMEOUT]))->get(PwnedPassword::URL . $prefix, [], [
                'headers' => [
                    // 毎回 800〜1,000 件の偽の行（回数が0）を混ぜてもらい、通信の大きさから調べた内容を推測されにくくする
                    'Add-Padding' => 'true',
                    'User-Agent' => PwnedPassword::USER_AGENT,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('PwnedPasswordCheck: 流出の確認の問い合わせに失敗したため、確認せずに通しました。' . $e->getMessage());

            return null;
        }
        if (!$response->isOk()) {
            Log::warning(sprintf('PwnedPasswordCheck: 流出の確認の問い合わせが失敗したため（HTTP %d）、確認せずに通しました。', $response->getStatusCode()));

            return null;
        }

        return $response->getStringBody();
    }
}
