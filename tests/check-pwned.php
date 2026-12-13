<?php
declare(strict_types=1);

/**
 * 2つのフォルダの流出を調べるファイル（cakephp/src/PwnedPassword.php・wordpress/includes/class-pwned-password.php）が、
 * 同じように動くかを確かめるテスト。
 * 使い方: php tests/check-pwned.php
 *
 * 前半は、インターネットにつながずに、ハッシュの分け方と一覧の読み方を確かめる。
 * 後半は、実際に Pwned Passwords に問い合わせる（つながらなければ「とばし」と表示する）。
 */

$root = dirname(__DIR__);
require $root . '/cakephp/src/PwnedPassword.php';
require $root . '/wordpress/includes/class-pwned-password.php';

$classes = [
    'cakephp' => \PwnedPasswordCheck\PwnedPassword::class,
    'wordpress' => \CitPwnedPasswordCheck\PwnedPassword::class,
];

$failed = 0;
$check = function (string $name, mixed $actual, mixed $expected) use (&$failed): void {
    $ok = $actual === $expected;
    if (!$ok) {
        $failed++;
    }
    printf("%s  %s（結果: %s / 期待: %s）\n", $ok ? 'OK' : 'NG', $name, json_encode($actual), json_encode($expected));
};

// password123 の SHA-1 は CBFDAC6008F9CAB4083784CBD1874F76618D2A97
$prefix = 'CBFDA';
$suffix = 'C6008F9CAB4083784CBD1874F76618D2A97';
$other = '000DD0BFD801860C09116B9AAD880B125F1';

foreach ($classes as $label => $class) {
    echo "== {$label}\n";
    $check('ハッシュを先頭5文字と残りに分ける', $class::split('password123'), [$prefix, $suffix]);
    $check('一覧にある（回数が1以上）', $class::found("{$other}:53\r\n{$suffix}:5\r\n", $suffix), true);
    $check('一覧にある（小文字の行）', $class::found(strtolower($suffix) . ':5', $suffix), true);
    $check('回数が0の行（偽の行）は数えない', $class::found("{$other}:53\r\n{$suffix}:0", $suffix), false);
    $check('一覧にない', $class::found("{$other}:53", $suffix), false);
    $check('一覧の形でない（エラーの画面など）', $class::found('<html>error</html>', $suffix), null);
    $check('空の答え', $class::found('', $suffix), null);
    $check('問い合わせに失敗したら null', $class::check('password123', fn(string $p): ?string => null), null);
    $check('先頭5文字だけを渡す', $class::check('password123', function (string $p) use ($prefix, $suffix): ?string {
        return $p === $prefix ? "{$suffix}:1" : null;
    }), true);
    $check('空のパスワードは調べない', $class::check('', fn(string $p): ?string => "{$suffix}:1"), null);
}

echo "== 実際に問い合わせる\n";
$fetch = function (string $prefix): ?string {
    $context = stream_context_create(['http' => [
        'timeout' => 3,
        'header' => "Add-Padding: true\r\nUser-Agent: php-pwned-password-check-test\r\n",
    ]]);
    $body = @file_get_contents('https://api.pwnedpasswords.com/range/' . $prefix, false, $context);

    return is_string($body) ? $body : null;
};
if ($fetch('00000') === null) {
    echo "とばし  Pwned Passwords につながらないため、実際の問い合わせは確かめていません。\n";
} else {
    $random = bin2hex(random_bytes(32));
    foreach ($classes as $label => $class) {
        $check("{$label}: password123 は流出あり", $class::check('password123', $fetch), true);
        $check("{$label}: でたらめな64文字は流出なし", $class::check($random, $fetch), false);
    }
}

echo $failed === 0 ? "\nすべて OK\n" : "\nNG が {$failed} 件あります\n";
exit($failed === 0 ? 0 : 1);
