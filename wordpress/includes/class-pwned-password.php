<?php
declare(strict_types=1);

namespace CitPwnedPasswordCheck;

/**
 * パスワードが、過去に流出したパスワードの一覧（Have I Been Pwned の Pwned Passwords）にあるかを調べる。
 *
 * パスワードそのものは外に送らない。SHA-1 のハッシュの先頭5文字だけを送り、
 * 返ってきた「先頭5文字が同じハッシュの、残りの部分」の一覧に、自分の残りの部分があるかを、このサーバーの中で比べる。
 * https://haveibeenpwned.com/API/v3#PwnedPasswords
 */
final class PwnedPassword
{
    /** 問い合わせ先。最後に、ハッシュの先頭5文字を付ける */
    public const URL = 'https://api.pwnedpasswords.com/range/';
    /** 答えを待つ秒数。過ぎたら「調べられなかった」として通す */
    public const TIMEOUT = 3;
    /** 問い合わせのときに名乗る名前 */
    public const USER_AGENT = 'php-pwned-password-check';

    /**
     * パスワードの SHA-1 のハッシュを、先頭5文字と残りの35文字に分ける（どちらも大文字）。
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $password): array
    {
        $hash = strtoupper(sha1($password));

        return [substr($hash, 0, 5), substr($hash, 5)];
    }

    /**
     * 返ってきた一覧（1行が「残りの部分:流出データに出てきた回数」）に、$suffix があるか。
     * 一覧の形になっていなければ null（調べられなかった）。
     * 回数が0の行は、どの5文字で調べたかを通信の大きさから推測されないように混ぜてある偽の行なので、数えない。
     */
    public static function found(string $body, string $suffix): ?bool
    {
        $suffix = strtoupper($suffix);
        $valid = 0;
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            if (preg_match('/^([0-9A-Fa-f]{35}):(\d+)$/', trim($line), $m) !== 1) {
                continue;
            }
            $valid++;
            if (strtoupper($m[1]) === $suffix && (int)$m[2] > 0) {
                return true;
            }
        }

        return $valid > 0 ? false : null;
    }

    /**
     * 流出していれば true、していなければ false、調べられなかったら null を返す。
     * $fetch は、ハッシュの先頭5文字を受け取って、返ってきた一覧の文字列を返す（失敗したら null）。
     *
     * @param callable(string): ?string $fetch
     */
    public static function check(string $password, callable $fetch): ?bool
    {
        if ($password === '') {
            return null;
        }
        [$prefix, $suffix] = self::split($password);
        $body = $fetch($prefix);
        if (!is_string($body)) {
            return null;
        }

        return self::found($body, $suffix);
    }
}
