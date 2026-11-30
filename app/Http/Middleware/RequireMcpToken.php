<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lindungi endpoint MCP HTTP dengan token statis dari .env
 * (LITURGIA_MCP_TOKEN). Token kosong = endpoint mati.
 */
class RequireMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('liturgia.mcp_token');

        if ($token === '') {
            return $this->deny('MCP HTTP nonaktif: isi LITURGIA_MCP_TOKEN di .env.', 503);
        }

        $given = (string) ($request->bearerToken() ?? $request->header('X-Liturgia-Token', ''));

        if (! hash_equals($token, $given)) {
            return $this->deny('Token MCP salah atau tidak dikirim.', 401);
        }

        return $next($request);
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'error' => ['code' => -32001, 'message' => $message],
        ], $status);
    }
}
