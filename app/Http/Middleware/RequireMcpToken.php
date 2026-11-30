<?php

namespace App\Http\Middleware;

use App\Support\McpToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lindungi endpoint MCP HTTP dengan token: dibuat di Admin → Token MCP,
 * atau LITURGIA_MCP_TOKEN di .env. Tanpa token sama sekali = endpoint mati.
 */
class RequireMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! McpToken::enabled()) {
            return $this->deny('MCP HTTP nonaktif: buat token di Admin → Token MCP (atau isi LITURGIA_MCP_TOKEN di .env).', 503);
        }

        $given = (string) ($request->bearerToken() ?? $request->header('X-Liturgia-Token', ''));

        if (! McpToken::check($given)) {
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
