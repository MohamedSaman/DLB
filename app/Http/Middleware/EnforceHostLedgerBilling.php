<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class EnforceHostLedgerBilling
{
    public function handle(Request $request, Closure $next): Response
    {
        $baseUrl = rtrim((string) config('services.hostledger.url'), '/');
        $apiKey = trim((string) config('services.hostledger.key'));

        if ($baseUrl === '' || $apiKey === '') {
            return $next($request);
        }

        // Allow users to sign out even if suspended
        if ($request->is('logout')) {
            return $next($request);
        }

        $simulateDate = trim((string) config('services.hostledger.simulate_date', ''));
        $ttl = max(0, (int) config('services.hostledger.cache_ttl', 15));
        $cacheKey = 'hostledger_status_' . sha1($baseUrl . '|' . $apiKey . '|' . $simulateDate);

        $fetcher = function () use ($baseUrl, $apiKey, $simulateDate): ?array {
            try {
                $query = [];
                if ($simulateDate !== '') {
                    $query['simulate_date'] = $simulateDate;
                }

                $res = Http::timeout(3)
                    ->acceptJson()
                    ->withHeaders(['X-Client-Key' => $apiKey])
                    ->get("{$baseUrl}/api/v1/widget/status", $query);

                return $res->successful() ? $res->json('status') : null;
            } catch (\Throwable) {
                return null;
            }
        };

        $status = $ttl > 0 ? Cache::get($cacheKey) : null;

        if (! is_array($status)) {
            $status = $fetcher();
            if (is_array($status) && $ttl > 0) {
                Cache::put($cacheKey, $status, $ttl);
            }
        }

        $scriptTag = $this->buildScriptTag($baseUrl, $apiKey, $simulateDate);

        // STRICT SERVER-SIDE ENFORCEMENT:
        // When suspended or expired/locked, NEVER execute controllers, Livewire sales, or render POS HTML.
        if (($status['locked'] ?? false) === true) {
            if ($request->expectsJson() || $request->hasHeader('X-Livewire') || $request->is('api/*')) {
                return response()->json([
                    'message' => $status['headline'] ?? 'Hosting account is suspended or expired.',
                    'state' => $status['state'] ?? 'locked',
                ], 402);
            }

            $headline = e((string) ($status['headline'] ?? 'Hosting Subscription Locked'));
            $message = e((string) ($status['message'] ?? 'Access to this POS system is currently locked. Please settle your hosting charge to continue.'));

            $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$headline}</title>
    <style>
        html, body { margin: 0; padding: 0; height: 100%; background: #0f172a; color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif; }
        .fallback { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; text-align: center; }
        .card { max-width: 440px; background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 28px; }
        .card h1 { margin: 0 0 10px; font-size: 20px; color: #ffffff; }
        .card p { margin: 0; font-size: 14px; line-height: 1.6; color: #cbd5e1; }
    </style>
</head>
<body>
    <div class="fallback">
        <div class="card">
            <h1>{$headline}</h1>
            <p>{$message}</p>
        </div>
    </div>
    {$scriptTag}
</body>
</html>
HTML;

            return response($html, 402)
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        // ACTIVE or 3-DAY WARNING: render page normally and auto-inject widget into any HTML layout missing it
        $response = $next($request);

        $contentType = (string) $response->headers->get('Content-Type', '');
        if (
            str_contains($contentType, 'text/html')
            && is_string($content = $response->getContent())
            && stripos($content, 'billing-widget.js') === false
        ) {
            $pos = strripos($content, '</body>');
            if ($pos !== false) {
                $response->setContent(substr_replace($content, $scriptTag . "\n", $pos, 0));
            }
        }

        return $response;
    }

    private function buildScriptTag(string $baseUrl, string $apiKey, string $simulateDate): string
    {
        $attrs = sprintf(
            'src="%s/js/billing-widget.js" data-key="%s"',
            e($baseUrl),
            e($apiKey)
        );

        if ($simulateDate !== '') {
            $attrs .= sprintf(' data-simulate-date="%s"', e($simulateDate));
        }

        return "<script {$attrs}></script>";
    }
}
