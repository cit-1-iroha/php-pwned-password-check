<?php
/**
 * Plugin Name:       PHP Pwned Password Check
 * Description:       過去に流出したことがあるパスワード（Have I Been Pwned の Pwned Passwords）を使えないようにし、ログインに使っている人には知らせます。実験・検証用です。
 * Version:           0.1.0
 * Requires at least: 7.1
 * Requires PHP:      8.1
 * Author:            CIT
 * License:           MIT
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-pwned-password.php';
require_once __DIR__ . '/includes/class-plugin.php';

\CitPwnedPasswordCheck\Plugin::register();
