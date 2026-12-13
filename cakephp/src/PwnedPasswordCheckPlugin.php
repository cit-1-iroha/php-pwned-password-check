<?php
declare(strict_types=1);

namespace PwnedPasswordCheck;

use Cake\Core\BasePlugin;
use Cake\Http\MiddlewareQueue;
use PwnedPasswordCheck\Middleware\LeakedNoticeMiddleware;

/**
 * PwnedPasswordCheck プラグイン。
 * ログインに使ったパスワードが流出していた人に、ログインのあとで知らせる処理（ミドルウェア）を追加する。
 */
class PwnedPasswordCheckPlugin extends BasePlugin
{
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        // プラグインのミドルウェアは、アプリのミドルウェアのあとに足されるので、ログインの状態（identity）を読める
        return $middlewareQueue->add(new LeakedNoticeMiddleware());
    }
}
