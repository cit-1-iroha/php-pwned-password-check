<?php
/**
 * プラグインを削除したときに、ユーザーに付けた印（流出したパスワードでログインした人の印）を消す。
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_metadata('user', 0, 'php_pwned_password_check_leaked', '', true);
