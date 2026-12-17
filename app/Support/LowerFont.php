<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Font, ukuran, dan tebal huruf output lower third — diatur dari
 * Admin → Font Lower Third. Tanpa tabel/migrasi:
 *   storage/app/private/lower-font.json   pengaturan
 *   storage/app/public/lower/fonts/*       file font yang di-upload
 *
 * Font di-upload (bukan nama font sistem) supaya tampil sama di PC mana pun,
 * termasuk browser source OBS di komputer lain.
 */
class LowerFont
{
    public const SETTINGS = 'lower-font.json';

    public const FONT_DIR = 'lower/fonts';

    /** Ekstensi → format @font-face. */
    public const FORMATS = [
        'woff2' => 'woff2',
        'woff' => 'woff',
        'ttf' => 'truetype',
        'otf' => 'opentype',
    ];

    public const WEIGHTS = [
        300 => 'Tipis (300)',
        400 => 'Normal (400)',
        500 => 'Medium (500)',
        600 => 'Semi tebal (600)',
        700 => 'Tebal (700)',
        800 => 'Ekstra tebal (800)',
        900 => 'Hitam (900)',
    ];

    /** Bawaan liturgia.css saat belum diatur. */
    public const DEFAULTS = [
        'text_size' => 38,
        'text_weight' => 400,
        'kicker_size' => 24,
        'kicker_weight' => 400,
    ];

    /** File yang memicu reload output lower saat berubah (LiveState::assetBuild). */
    public static function watchPaths(): array
    {
        return [Storage::disk('local')->path(self::SETTINGS)];
    }

    public static function settings(): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::SETTINGS)) {
            return [];
        }
        $data = json_decode((string) $disk->get(self::SETTINGS), true);

        return is_array($data) ? $data : [];
    }

    public static function save(array $settings): void
    {
        Storage::disk('local')->put(
            self::SETTINGS,
            json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    /** Path font tersimpan yang sah (di folder font, ekstensi dikenal, file ada), atau null. */
    public static function fontPath(mixed $path): ?string
    {
        if (! is_string($path) || ! str_starts_with($path, self::FONT_DIR.'/') || str_contains($path, '..')) {
            return null;
        }
        if (! isset(self::FORMATS[strtolower(pathinfo($path, PATHINFO_EXTENSION))])) {
            return null;
        }

        return Storage::disk('public')->exists($path) ? $path : null;
    }

    public static function size(mixed $value, int $default): int
    {
        return is_numeric($value) ? max(10, min(160, (int) $value)) : $default;
    }

    public static function weight(mixed $value, int $default): int
    {
        return isset(self::WEIGHTS[(int) $value]) ? (int) $value : $default;
    }

    /**
     * Nilai siap-CSS untuk halaman output lower, atau null bila belum
     * pernah diatur (tampilan bawaan liturgia.css tidak disentuh).
     */
    public static function forOutput(): ?array
    {
        $cfg = self::settings();
        if ($cfg === []) {
            return null;
        }

        $font = self::fontPath($cfg['font'] ?? null);

        return [
            'font_url' => $font ? '/storage/'.$font.'?v='.Storage::disk('public')->lastModified($font) : null,
            'font_format' => $font ? self::FORMATS[strtolower(pathinfo($font, PATHINFO_EXTENSION))] : null,
            'text_size' => self::size($cfg['text_size'] ?? null, self::DEFAULTS['text_size']),
            'text_weight' => self::weight($cfg['text_weight'] ?? null, self::DEFAULTS['text_weight']),
            'kicker_size' => self::size($cfg['kicker_size'] ?? null, self::DEFAULTS['kicker_size']),
            'kicker_weight' => self::weight($cfg['kicker_weight'] ?? null, self::DEFAULTS['kicker_weight']),
        ];
    }
}
