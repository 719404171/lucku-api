<?php

namespace App\Http\Middleware;

use Closure;

class SetAuthCookie
{
    /**
     * 登录/注册成功后，把返回的 access token 同步写入 HttpOnly cookie。
     * 前端仍可继续使用响应体里的 token（兼容旧版），新版本前端可改为只依赖 cookie。
     */
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        if (!method_exists($response, 'getContent')) {
            return $response;
        }

        $data = json_decode((string) $response->getContent(), true);
        if (!is_array($data)) {
            return $response;
        }

        $token = $data['results']['token'] ?? $data['token'] ?? null;
        if (!is_string($token) || trim($token) === '') {
            return $response;
        }

        $secure = $request->isSecure() || app()->environment('production');
        $minutes = 60 * 24 * 30; // 30 天

        $response->headers->setCookie(
            cookie('lucku_token', $token, $minutes, '/', null, $secure, true, false, 'lax')
        );

        return $response;
    }
}
