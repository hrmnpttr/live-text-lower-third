<?php

namespace App\Models;

use App\Support\LiveSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class LiveState extends Model
{
    /** Skala teks output full dalam persen (disimpan di LiveSettings — tanpa kolom/migrasi baru). */
    public const FULL_SCALE_MIN = 50;

    public const FULL_SCALE_MAX = 300;

    /** Layar standby output full: background tema (perilaku lama), hitam polos, atau foto. */
    public const STANDBY_MODES = ['theme', 'black', 'image'];

    /** Background output full saat tayang: tema (perilaku lama) atau hitam polos tanpa judul misa. */
    public const FULL_BG_MODES = ['theme', 'black'];

    protected $fillable = [
        'mass_id', 'item_index', 'block_index', 'mode', 'paused',
        'preset', 'align', 'badge', 'theme_id', 'quick', 'updated_by',
    ];

    protected $casts = [
        'quick' => 'array',
        'paused' => 'boolean',
    ];

    public function mass(): BelongsTo
    {
        return $this->belongsTo(Mass::class);
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(['id' => 1]);
    }

    /** Tema efektif: override live > tema misa > tema default. */
    public function effectiveTheme(): ?Theme
    {
        return $this->theme
            ?? $this->mass?->theme
            ?? Theme::query()->where('is_default', true)->first()
            ?? Theme::query()->first();
    }

    public static function fullScale(): int
    {
        return (int) LiveSettings::get('full_scale', 100);
    }

    public static function setFullScale(int $percent): int
    {
        $percent = max(self::FULL_SCALE_MIN, min(self::FULL_SCALE_MAX, $percent));
        LiveSettings::set(['full_scale' => $percent]);

        return $percent;
    }

    /**
     * Layar standby output full — tampil saat Clear, "Lower saja", atau
     * belum ada misa/item. Mode "image" tanpa foto jatuh ke "theme".
     *
     * @return array{mode: string, image: ?string, has_image: bool}
     */
    public static function standby(): array
    {
        $mode = (string) LiveSettings::get('standby_mode', 'theme');
        $path = LiveSettings::get('standby_image');
        $hasImage = is_string($path) && $path !== '' && Storage::disk('public')->exists($path);

        if (! in_array($mode, self::STANDBY_MODES, true) || ($mode === 'image' && ! $hasImage)) {
            $mode = 'theme';
        }

        return [
            'mode' => $mode,
            'image' => $hasImage ? asset('storage/'.$path) : null,
            'has_image' => $hasImage,
        ];
    }

    public static function setStandbyMode(string $mode): void
    {
        if (in_array($mode, self::STANDBY_MODES, true)) {
            LiveSettings::set(['standby_mode' => $mode]);
        }
    }

    public static function fullBackground(): string
    {
        $mode = (string) LiveSettings::get('full_background', 'theme');

        return in_array($mode, self::FULL_BG_MODES, true) ? $mode : 'theme';
    }

    public static function setFullBackground(string $mode): void
    {
        if (in_array($mode, self::FULL_BG_MODES, true)) {
            LiveSettings::set(['full_background' => $mode]);
        }
    }

    public function payload(): array
    {
        return [
            'full_scale' => self::fullScale(),
            'full_bg' => self::fullBackground(),
            'standby' => self::standby(),
            'mass_id' => $this->mass_id,
            'item' => (int) $this->item_index,
            'block' => (int) $this->block_index,
            'mode' => $this->mode,
            'paused' => (bool) $this->paused,
            'preset' => $this->preset,
            'align' => $this->align ?: 'center',
            'badge' => $this->badge ?: 'accent',
            'quick' => $this->quick,
            'theme' => $this->effectiveTheme()?->toPayload(),
            'updated_by' => $this->updated_by,
            'v' => $this->updated_at?->getTimestampMs(),
        ];
    }
}
