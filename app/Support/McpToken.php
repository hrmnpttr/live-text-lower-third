<?php

namespace App\Support;

/**
 * Token akses endpoint MCP HTTP (/mcp/liturgia).
 *
 * Dua sumber yang sama-sama berlaku:
 * - token dari Admin → Token MCP: hanya hash SHA-256 yang disimpan (LiveSettings),
 *   teks aslinya ditampilkan sekali saat dibuat;
 * - LITURGIA_MCP_TOKEN di .env (cara lama, tetap didukung).
 * Tidak ada keduanya = endpoint MCP HTTP mati.
 */
class McpToken
{
    /** Buat token baru (menggantikan token admin lama). Mengembalikan teks token — tampilkan sekali saja. */
    public static function generate(): string
    {
        $plain = 'lgl_'.bin2hex(random_bytes(24));

        LiveSettings::set([
            'mcp_token_hash' => hash('sha256', $plain),
            'mcp_token_hint' => substr($plain, -4),
            'mcp_token_created_at' => now()->format('Y-m-d H:i'),
        ]);

        return $plain;
    }

    public static function revoke(): void
    {
        LiveSettings::set([
            'mcp_token_hash' => null,
            'mcp_token_hint' => null,
            'mcp_token_created_at' => null,
        ]);
    }

    /** @return array{admin_active: bool, hint: ?string, created_at: ?string, env_active: bool, enabled: bool} */
    public static function info(): array
    {
        $adminActive = filled(LiveSettings::get('mcp_token_hash'));
        $envActive = (string) config('liturgia.mcp_token') !== '';

        return [
            'admin_active' => $adminActive,
            'hint' => $adminActive ? LiveSettings::get('mcp_token_hint') : null,
            'created_at' => $adminActive ? LiveSettings::get('mcp_token_created_at') : null,
            'env_active' => $envActive,
            'enabled' => $adminActive || $envActive,
        ];
    }

    public static function enabled(): bool
    {
        return self::info()['enabled'];
    }

    public static function check(string $given): bool
    {
        if ($given === '') {
            return false;
        }

        $env = (string) config('liturgia.mcp_token');
        if ($env !== '' && hash_equals($env, $given)) {
            return true;
        }

        $hash = LiveSettings::get('mcp_token_hash');

        return is_string($hash) && $hash !== '' && hash_equals($hash, hash('sha256', $given));
    }
}
