<?php

namespace App\Filament\Pages;

use App\Events\LiveStateUpdated;
use App\Models\LiveState;
use App\Support\LowerFrame;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Upload desain PNG untuk preset lower third "Gambar (PNG)".
 * Disimpan sebagai file (storage/app/public/lower/frame.png + frame.json),
 * tanpa tabel atau migrasi — lihat App\Support\LowerFrame.
 */
class LowerFrameSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationLabel = 'Bingkai Lower Third';

    protected static ?string $title = 'Bingkai Lower Third — Preset Gambar (PNG)';

    protected static ?string $slug = 'bingkai-lower-third';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $cfg = LowerFrame::settings();
        $slice = self::four(LowerFrame::nums($cfg['slice'] ?? null) ?? [40]);
        $pad = LowerFrame::nums($cfg['padding'] ?? null) ?? [8, 16];
        $margin = LowerFrame::nums($cfg['margin'] ?? null) ?? [0, 110, 46];

        $this->form->fill([
            'frame_image' => LowerFrame::hasImage() ? LowerFrame::PNG : null,
            'slice_top' => $slice[0],
            'slice_right' => $slice[1],
            'slice_bottom' => $slice[2],
            'slice_left' => $slice[3],
            'scale' => (int) ($cfg['scale'] ?? 100),
            'padding_y' => $pad[0],
            'padding_x' => $pad[1] ?? $pad[0],
            'margin_side' => $margin[1] ?? 110,
            'margin_bottom' => $margin[2] ?? ($margin[0] ?? 46),
            'color' => LowerFrame::color($cfg['color'] ?? null),
            'kicker_color' => LowerFrame::color($cfg['kicker_color'] ?? null),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $px = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)->numeric()->integer()->minValue(0)->maxValue(2000)->suffix('px')->required();

        return $schema
            ->components([
                FileUpload::make('frame_image')
                    ->label('Desain PNG')
                    ->image()
                    ->acceptedFileTypes(['image/png'])
                    ->disk('public')
                    ->directory('lower/uploads')
                    ->maxSize(5120)
                    ->helperText('Cukup bentuk box-nya saja (bukan kanvas 1920×1080), PNG transparan, maks. 5 MB. '
                        .'Sudut dijaga utuh; sisi dan tengah ditarik mengikuti panjang teks — buat bagian tengah polos/gradasi. '
                        .'Kosongkan lalu Simpan untuk menghapus bingkai (preset kembali seperti box glass).'),

                Section::make('Potongan sudut')
                    ->description('Ukuran ornamen sudut dalam piksel PNG — bagian ini tidak ikut ditarik. Isi 0 semua = gambar ditarik utuh.')
                    ->schema([
                        Grid::make(4)->schema([
                            $px('slice_top', 'Atas'),
                            $px('slice_right', 'Kanan'),
                            $px('slice_bottom', 'Bawah'),
                            $px('slice_left', 'Kiri'),
                        ]),
                        TextInput::make('scale')
                            ->label('Skala bingkai di layar')
                            ->helperText('100% = sudut tampil seukuran pikselnya. Perkecil bila PNG dibuat besar/retina.')
                            ->numeric()->integer()->minValue(10)->maxValue(400)->suffix('%')->default(100)->required(),
                    ]),

                Section::make('Posisi & teks')
                    ->schema([
                        Grid::make(4)->schema([
                            $px('padding_y', 'Jarak teks atas/bawah'),
                            $px('padding_x', 'Jarak teks kiri/kanan'),
                            $px('margin_bottom', 'Jarak dari bawah layar'),
                            $px('margin_side', 'Jarak dari sisi layar'),
                        ]),
                        Grid::make(2)->schema([
                            ColorPicker::make('color')
                                ->label('Warna teks')
                                ->helperText('Kosong = putih bawaan. Isi bila desain berwarna terang.'),
                            ColorPicker::make('kicker_color')
                                ->label('Warna header')
                                ->helperText('Kosong = ikut warna header/pita di kontrol.'),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Simpan')->submit('save'),
                        Action::make('preview')
                            ->label('Buka output lower')
                            ->color('gray')
                            ->url('/output/lower', shouldOpenInNewTab: true),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $disk = Storage::disk('public');
        $image = $data['frame_image'] ?? null;
        $image = is_array($image) ? (array_values($image)[0] ?? null) : $image;

        if (blank($image)) {
            $disk->delete(LowerFrame::PNG);
        } elseif ($image !== LowerFrame::PNG) {
            // Upload baru → jadikan lower/frame.png (path tetap, cache dibust lewat waktu ubah file)
            $disk->delete(LowerFrame::PNG);
            $disk->move($image, LowerFrame::PNG);
        }

        $scale = max(10, min(400, (int) $data['scale'])) / 100;
        $slice = [(int) $data['slice_top'], (int) $data['slice_right'], (int) $data['slice_bottom'], (int) $data['slice_left']];

        LowerFrame::saveSettings(array_filter([
            'slice' => $slice,
            'scale' => (int) round($scale * 100),
            'width' => array_map(fn (int $n) => (int) round($n * $scale), $slice),
            'padding' => [(int) $data['padding_y'], (int) $data['padding_x']],
            'margin' => [0, (int) $data['margin_side'], (int) $data['margin_bottom']],
            'color' => LowerFrame::color($data['color'] ?? null),
            'kicker_color' => LowerFrame::color($data['kicker_color'] ?? null),
        ], fn ($v) => $v !== null));

        // Versi aset berubah (waktu ubah frame.png/json) → output lower yang terbuka reload sendiri.
        try {
            broadcast(new LiveStateUpdated(LiveState::current()->payload()));
        } catch (Throwable $e) {
            report($e);
        }

        $this->fillForm();

        $size = LowerFrame::hasImage() ? @getimagesize($disk->path(LowerFrame::PNG)) : false;
        Notification::make()->success()
            ->title('Bingkai lower third disimpan')
            ->body($size
                ? "PNG {$size[0]}×{$size[1]} px. Pilih preset \"Gambar (PNG)\" di kontrol; output lower yang terbuka memuat ulang sendiri."
                : 'Bingkai dihapus — preset "Gambar (PNG)" tampil seperti box glass.')
            ->send();
    }

    /** [a] → [a,a,a,a]; [a,b] → [a,b,a,b]; [a,b,c] → [a,b,c,b] (aturan CSS). */
    private static function four(array $v): array
    {
        return match (count($v)) {
            1 => [$v[0], $v[0], $v[0], $v[0]],
            2 => [$v[0], $v[1], $v[0], $v[1]],
            3 => [$v[0], $v[1], $v[2], $v[1]],
            default => array_slice($v, 0, 4),
        };
    }
}
