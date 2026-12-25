<?php

namespace App\Http\Middleware;

use App\Models\BlockedIp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Блокировка IP/CIDR из таблицы blocked_ips.
 * Выполняется самым первым (prepend в bootstrap/app.php) — до редиректов и всего остального.
 */
class BlockBlockedIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();

        $match = BlockedIp::matchFor($ip);

        if ($match !== null) {
            BlockedIp::recordHit($match, '/'.$request->path(), (string) $request->userAgent());

            return response()
                ->view('errors.blocked', [], 403)
                ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
        }

        return $next($request);
    }
}
