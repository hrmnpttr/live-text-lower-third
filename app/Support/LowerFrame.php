<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Bingkai PNG untuk preset lower third "gambar" (9-slice / CSS border-image).
 *
 * Disimpan sebagai file di disk "public" — tanpa tabel atau migrasi:
 *   lower/frame.png   desain box (bukan kanvas 1920×1080)
 *   lower/frame.json  pengaturan, mis.
 *   {
 *     "slice":   [60, 80, 60, 80],  // ukuran sudut dalam piksel PNG (urutan CSS: atas kanan bawah kiri). 0 = ditarik utuh
 *     "width":   [60, 80, 60, 80],  // tebal bingkai di layar (px). Default = slice
 *     "padding": [8, 16],           // jarak teks dari tepi dalam bingkai (px)
 *     "margin":  [0, 110, 46],      // posisi box di layar (px)
 *     "color":   "#1b1b1b",         // warna teks (opsional)
 *     "kicker_color": "#8a5a00"     // warna header (opsional)
 *   }
 *
 * Diisi dari Admin → Bingkai Lower Third, atau ditaruh manual.
 */
class LowerFrame
{
    public const PNG = 'lower/frame.png';

    public const JSON = 'lower/frame.json';

    /** Path absolut — dipakai LiveState::assetBuild agar output reload saat bingkai diganti. */
    public static function absolutePaths(): array
    {
        return [storage_path('app/public/'.self::PNG), storage_path('app/public/'.self::JSON)];
    }

    /** Pengaturan mentah dari frame.json ([] bila belum ada / rusak). */
    public static function settings(): array
    {
        $disk = Storage::disk('public');
        if (! $disk->exists(self::JSON)) {
            return [];
        }
        $data = json_decode((string) $disk->get(self::JSON), true);

        return is_array($data) ? $data : [];
    }

    public static function saveSettings(array $settings): void
    {
        Storage::disk('public')->put(
            self::JSON,
            json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    public static function hasImage(): bool
    {
        return Storage::disk('public')->exists(self::PNG);
    }

    /**
     * Nilai siap-CSS untuk halaman output lower, atau null bila PNG belum ada
     * (preset "gambar" lalu tampil seperti box glass).
     */
    public static function forOutput(): ?array
    {
        if (! self::hasImage()) {
            return null;
        }

        $cfg = self::settings();
        $slice = self::nums($cfg['slice'] ?? null) ?? [40];

        return [
            'url' => '/storage/'.self::PNG.'?v='.Storage::disk('public')->lastModified(self::PNG),
            'slice' => implode(' ', $slice),
            'width' => self::px(self::nums($cfg['width'] ?? null) ?? $slice),
            'padding' => self::px(self::nums($cfg['padding'] ?? null) ?? [8, 16]),
            'margin' => self::px(self::nums($cfg['margin'] ?? null) ?? [0, 110, 46]),
            'color' => self::color($cfg['color'] ?? null),
            'kicker_color' => self::color($cfg['kicker_color'] ?? null),
        ];
    }

    /** Hanya angka ≥ 0 (maks. 4) yang lolos — nilai ini ditulis ke CSS. */
    public static function nums(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        $out = [];
        foreach (array_slice(is_array($value) ? $value : [$value], 0, 4) as $n) {
            if (! is_numeric($n) || $n < 0) {
                return null;
            }
            $out[] = (int) round((float) $n);
        }

        return $out ?: null;
    }

    public static function color(mixed $c): ?string
    {
        return is_string($c) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : null;
    }

    private static function px(array $list): string
    {
        return implode(' ', array_map(fn (int $n) => $n.'px', $list));
    }
}
