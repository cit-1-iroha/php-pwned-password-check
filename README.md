# php-pwned-password-check

[日本語](#日本語) | [English](#english)

## 日本語

過去に流出したことがあるパスワードを使えないようにするための、CakePHP・WordPress 用のプラグインです。ログインに使っているパスワードが流出していた人には、ログインのあとで知らせます。

| フォルダ | 対象 |
| --- | --- |
| `cakephp/` | CakePHP 5（cakephp/authentication を使っているアプリ） |
| `wordpress/` | WordPress 7 |

Laravel は、同じ確認が標準で入っているため、プラグインはありません（下の「Laravel で使う」を見てください）。

6桁の番号でログインする2要素認証のプラグイン [php-totp-login](https://github.com/cit-1-iroha/php-totp-login) と一緒に使えます。一緒に使わなくても動きます。

### 仕組み

[Have I Been Pwned](https://haveibeenpwned.com/) の Pwned Passwords（過去に流出したパスワードの一覧）に問い合わせて調べます。パスワードそのものは外に送りません。

1. パスワードを SHA-1 のハッシュ（元に戻せない、決まった長さの文字の並び）に変える
2. ハッシュの先頭5文字だけを Pwned Passwords に送る
3. 先頭5文字が同じハッシュの、残りの部分の一覧が返ってくる
4. その一覧に、自分のハッシュの残りの部分があるかを、サーバーの中で比べる

問い合わせには `Add-Padding: true` を付け、偽の行を混ぜてもらいます。通信の大きさから、どの5文字で調べたかを推測されにくくするためです。

Pwned Passwords につながらないとき、3秒たっても答えが返らないときは、確認せずに通します。そのときは、ログに記録します。

### 規約

このソフトウェアは OSS として公開しています。利用する前に、次の内容を必ず確認してください。

- 動作保証・安全保証はしません。
- 実験・検証用です。
- 本番で使う場合は、ご自身でカスタマイズ・アップデートしたうえで使ってください。
- このソフトウェアの利用によって損害が発生しても、責任を負いません。

### 動作を確認した環境

次の組み合わせでだけ、動くことを確認しています。

| 対象 | 確認した版 |
| --- | --- |
| CakePHP | CakePHP 5.4.5・cakephp/authentication 3.3.7 と 4.2.1・SQLite |
| WordPress | WordPress 7.1.5・MySQL 8.0.46 |

PHP はどれも 8.4.28 で確認しています。php-totp-login と一緒に入れたときの動きも確認しています。

### CakePHP に入れる

必要なもの：PHP 8.2 以上、Composer、cakephp/authentication

1. このリポジトリの `cakephp` フォルダを、アプリの `plugins/PwnedPasswordCheck` としてコピーする
2. アプリのフォルダで、次を実行する

```bash
composer config repositories.pwned-password-check path plugins/PwnedPasswordCheck
composer require "cit/cakephp-pwned-password-check:@dev"
bin/cake plugin load PwnedPasswordCheck
```

3. パスワードを決めるときに調べるため、ユーザーのテーブル（例：`src/Model/Table/UsersTable.php`）の `validationDefault()` に1行足す

```php
$validator->add('password', 'notPwned', \PwnedPasswordCheck\PwnedPasswordCheck::rule());
```

4. ログインのときに調べるため、ログイン処理に1行足す

```php
$result = $this->Authentication->getResult();
if ($result && $result->isValid()) {
    \PwnedPasswordCheck\PwnedPasswordCheck::checkLogin($this); // ← この1行を足す
    ...
```

- パスワードの入力欄の名前が `password` でないときは、2つ目の引数で名前を渡します（例：`checkLogin($this, 'passwd')`）。
- php-totp-login と一緒に使うときは、`\TotpLogin\TotpLogin::start($this)` の前に足します。

流出していた人には、ログイン済みになったあと、Flash のメッセージ（`$this->Flash->render()` で表示されるお知らせ）で知らせます。

- 表示されるのは、Flash のメッセージを表示する画面です。`$this->Flash->render()` がない画面（CakePHP の最初のトップページなど）では、次に開いた、表示する画面で出ます。
- php-totp-login と一緒に使うときは、6桁の番号が通ってログイン済みになってから知らせます。

### WordPress に入れる

必要なもの：PHP 8.1 以上

1. このリポジトリの `wordpress` フォルダを、`wp-content/plugins/php-pwned-password-check` としてコピーする
2. 管理画面の「プラグイン」で「PHP Pwned Password Check」を有効にする

ログイン処理への書き足しはいりません。

- 流出したパスワードを断るのは、次の画面です。
  - 管理画面での、ユーザーの追加
  - ユーザーの編集画面・プロフィール画面での、パスワードの変更
  - 「パスワードをお忘れですか？」からの再設定
- 次の方法で決めたパスワードは、調べません。
  - REST API・WP-CLI
  - ほかのプラグインの画面
- ログインに使ったパスワードが流出していた人には、管理画面の上にお知らせを出します。パスワードを変えるまで、出し続けます。
- アプリケーションパスワードと XML-RPC でのログインは、調べません。
- プラグインを削除すると、お知らせのために付けた印（ユーザーのメタ情報）も消えます。

### Laravel で使う

Laravel には、同じ Pwned Passwords に問い合わせる入力チェックの規則（`Password::uncompromised()`）が、標準で入っています。パスワードを決めるときは、これを使ってください。

```php
use Illuminate\Validation\Rules\Password;

$request->validate([
    'password' => ['required', Password::min(8)->uncompromised()],
]);
```

ログインのときに調べて知らせる機能は、Laravel にはありません。

### テスト

2つのフォルダの流出を調べるファイル（`cakephp/src/PwnedPassword.php`・`wordpress/includes/class-pwned-password.php`）が、同じように動くかを確かめます。後半では、実際に Pwned Passwords に問い合わせます。

```bash
php tests/check-pwned.php
```

### ライセンス

MIT License（詳しくは `LICENSE` を見てください）

## English

Plugins for CakePHP and WordPress that stop people from using passwords that have appeared in data breaches. Users who log in with such a password are warned after they log in.

| Folder | Target |
| --- | --- |
| `cakephp/` | CakePHP 5 (apps that use cakephp/authentication) |
| `wordpress/` | WordPress 7 |

There is no Laravel plugin, because Laravel already includes the same check (see "Using with Laravel" below).

It works together with [php-totp-login](https://github.com/cit-1-iroha/php-totp-login), a two-factor login plugin that uses 6-digit codes. It also works on its own.

### How it works

It checks passwords against Pwned Passwords (a list of passwords from past data breaches) from [Have I Been Pwned](https://haveibeenpwned.com/). The password itself is never sent.

1. The password is converted into a SHA-1 hash (a fixed-length string that cannot be turned back into the password)
2. Only the first 5 characters of the hash are sent to Pwned Passwords
3. Pwned Passwords returns the remaining parts of all hashes that start with those 5 characters
4. The server checks whether the remaining part of its own hash is in that list

Requests include `Add-Padding: true`, so the response contains fake rows. This makes it harder to guess which 5 characters were requested from the size of the response.

If Pwned Passwords cannot be reached, or does not answer within 3 seconds, the password is allowed without the check, and this is written to the log.

### Terms

This software is published as open source. Please read the following before using it.

- There is no guarantee that it works correctly or that it is secure.
- It is intended for experiments and testing only.
- If you use it in production, customize and update it yourself before doing so.
- We accept no responsibility for any damage caused by using this software.

### Tested environments

It has been confirmed to work only with the following combinations.

| Target | Tested versions |
| --- | --- |
| CakePHP | CakePHP 5.4.5, cakephp/authentication 3.3.7 and 4.2.1, SQLite |
| WordPress | WordPress 7.1.5, MySQL 8.0.46 |

All were tested with PHP 8.4.28. Using it together with php-totp-login has also been tested.

### Installing on CakePHP

Requirements: PHP 8.2 or later, Composer, cakephp/authentication

1. Copy the `cakephp` folder of this repository into your app as `plugins/PwnedPasswordCheck`
2. Run the following in your app folder

```bash
composer config repositories.pwned-password-check path plugins/PwnedPasswordCheck
composer require "cit/cakephp-pwned-password-check:@dev"
bin/cake plugin load PwnedPasswordCheck
```

3. To check passwords when they are set, add one line to `validationDefault()` in your users table (for example, `src/Model/Table/UsersTable.php`)

```php
$validator->add('password', 'notPwned', \PwnedPasswordCheck\PwnedPasswordCheck::rule());
```

4. To check passwords at login, add one line to your login action

```php
$result = $this->Authentication->getResult();
if ($result && $result->isValid()) {
    \PwnedPasswordCheck\PwnedPasswordCheck::checkLogin($this); // ← add this line
    ...
```

- If your password field is not named `password`, pass its name as the second argument (for example, `checkLogin($this, 'passwd')`).
- When you use it with php-totp-login, add it before `\TotpLogin\TotpLogin::start($this)`.

After a user whose password was found logs in, they are warned with a Flash message (shown by `$this->Flash->render()`).

- The message appears on a page that shows Flash messages. If the first page has no `$this->Flash->render()` (such as CakePHP's default home page), it appears on the next page that does.
- When used with php-totp-login, the warning appears only after the 6-digit code is accepted and the user is logged in.

### Installing on WordPress

Requirements: PHP 8.1 or later

1. Copy the `wordpress` folder of this repository to `wp-content/plugins/php-pwned-password-check`
2. Activate "PHP Pwned Password Check" on the Plugins screen

No changes to the login code are needed.

- Breached passwords are rejected on the following screens.
  - Adding a user on the admin screen
  - Changing a password on the user edit screen or the profile screen
  - Resetting a password from "Lost your password?"
- Passwords set in the following ways are not checked.
  - The REST API and WP-CLI
  - Screens of other plugins
- Users who logged in with a breached password see a notice at the top of the admin screens until they change their password.
- Logins with application passwords and over XML-RPC are not checked.
- When the plugin is deleted, the marks it stored for the notice (user meta) are also removed.

### Using with Laravel

Laravel includes a validation rule that checks the same Pwned Passwords (`Password::uncompromised()`). Use it when passwords are set.

```php
use Illuminate\Validation\Rules\Password;

$request->validate([
    'password' => ['required', Password::min(8)->uncompromised()],
]);
```

Laravel has no feature that checks passwords at login and warns the user.

### Test

Checks that the check files in both folders (`cakephp/src/PwnedPassword.php`, `wordpress/includes/class-pwned-password.php`) behave the same. The second half sends real requests to Pwned Passwords.

```bash
php tests/check-pwned.php
```

### License

MIT License (see `LICENSE` for details)
