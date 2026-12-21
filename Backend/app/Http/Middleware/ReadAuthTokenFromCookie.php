<?php

namespace App\Http\Middleware;

use Closure;

class ReadAuthTokenFromCookie
{
    /**
     * 若请求没有 Authorization 头，则从 HttpOnly cookie 读取 token 并转换为 Bearer 头，
     * 以便 Passport api guard 正常识别登录状态。
     */
    public function handle($request, Closure $next)
    {
        $authorization = (string) $request->headers->get('Authorization', '');
        if (trim($authorization) === '') {
            $token = $request->cookie('lucku_token');
            if (is_string($token) && trim($token) !== '') {
                $request->headers->set('Authorization', 'Bearer ' . trim($token));
            }
        }

        return $next($request);
    }
}
