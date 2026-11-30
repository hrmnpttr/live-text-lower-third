<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan tampilan global yang kecil (skala teks output full, layar
 * standby) disimpan sebagai JSON di storage/app/private — tanpa tabel atau
 * migrasi baru, dan tidak hilang saat cache dibersihkan.
 */
class LiveSettings
{
    private const PATH = 'liturgia-settings.json';

    /** @return array<string, mixed> */
    public static function all(): array
    {
        $disk = Storage::disk('local');

        if (! $disk->exists(self::PATH)) {
            return [];
        }

        $data = json_decode((string) $disk->get(self::PATH), true);

        return is_array($data) ? $data : [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /** @param array<string, mixed> $values */
    public static function set(array $values): void
    {
        Storage::disk('local')->put(
            self::PATH,
            json_encode(array_merge(self::all(), $values), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }
}
