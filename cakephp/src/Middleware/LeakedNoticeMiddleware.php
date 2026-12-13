<?php
declare(strict_types=1);

namespace PwnedPasswordCheck\Middleware;

use Authentication\IdentityInterface;
use Cake\Http\ServerRequest;
use PwnedPasswordCheck\PwnedPasswordCheck;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * ログインに使ったパスワードが流出していた人に、ログイン済みになった最初の画面で知らせる。
 * 2要素認証（php-totp-login など）を使っているときは、2段階目が通ってログイン済みになるまで知らせない。
 */
class LeakedNoticeMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request instanceof ServerRequest) {
            $session = $request->getSession();
            $leakedUserId = $session->read(PwnedPasswordCheck::SESSION_KEY);
            $identity = $request->getAttribute('identity');
            // チェックした本人がログイン済みになったときだけ知らせる
            if (
                $leakedUserId !== null
                && $identity instanceof IdentityInterface
                && (string)$identity->getIdentifier() === (string)$leakedUserId
            ) {
                $request->getFlash()->error(PwnedPasswordCheck::NOTICE_MESSAGE);
                $session->delete(PwnedPasswordCheck::SESSION_KEY);
            }
        }

        return $handler->handle($request);
    }
}
