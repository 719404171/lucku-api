<?php
/*
 * File: SecurityHeaders.php
 * 安全響應頭（X-Frame-Options / nosniff / Referrer-Policy / CSP Report-Only）
 */
namespace App\Http\Middleware;

use Closure;

class SecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        // 防點擊劫持：只允許同源 iframe
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // 防 MIME 嗅探：禁止瀏覽器把檔案猜成 script 執行
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // CSP 先以 Report-Only 觀察，不阻斷頁面；確認無誤後再改為強制執行
        $response->headers->set(
            'Content-Security-Policy-Report-Only',
            "default-src 'self'; img-src 'self' data: https:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'self' https://api.luckutcg.com https://*.wonder.app; frame-ancestors 'self'"
        );

        return $response;
    }
}
