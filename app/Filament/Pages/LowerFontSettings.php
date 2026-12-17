<?php

namespace App\Filament\Pages;

use App\Events\LiveStateUpdated;
use App\Models\LiveState;
use App\Support\LowerFont;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Font, ukuran, dan tebal huruf output lower third.
 * Disimpan sebagai file (lihat App\Support\LowerFont) — tanpa tabel/migrasi.
 */
class LowerFontSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static ?string $navigationLabel = 'Font Lower Third';

    protected static ?string $title = 'Font Lower Third';

    protected static ?string $slug = 'font-lower-third';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $cfg = LowerFont::settings();
        $d = LowerFont::DEFAULTS;

        $this->form->fill([
            'font' => LowerFont::fontPath($cfg['font'] ?? null),
            'text_size' => LowerFont::size($cfg['text_size'] ?? null, $d['text_size']),
            'text_weight' => LowerFont::weight($cfg['text_weight'] ?? null, $d['text_weight']),
            'kicker_size' => LowerFont::size($cfg['kicker_size'] ?? null, $d['kicker_size']),
            'kicker_weight' => LowerFont::weight($cfg['kicker_weight'] ?? null, $d['kicker_weight']),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $size = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)->numeric()->integer()->minValue(10)->maxValue(160)->suffix('px')->required();
        $weight = fn (string $name, string $label) => Select::make($name)
            ->label($label)->options(LowerFont::WEIGHTS)->required()->native();

        return $schema
            ->components([
                FileUpload::make('font')
                    ->label('File font')
                    ->disk('public')
                    ->directory(LowerFont::FONT_DIR)
                    ->maxSize(10240)
                    ->rule('extensions:'.implode(',', array_keys(LowerFont::FORMATS)))
                    // Nama file disimpan = ULID + ekstensi font yang dikenal saja
                    // (tidak memakai nama/ekstensi bebas dari pengguna).
                    ->getUploadedFileNameForStorageUsing(function (TemporaryUploadedFile $file): string {
                        $ext = strtolower($file->getClientOriginalExtension());

                        return Str::ulid().'.'.(isset(LowerFont::FORMATS[$ext]) ? $ext : 'bin');
                    })
                    ->helperText('TTF, OTF, WOFF, atau WOFF2, maks. 10 MB. Font ikut dikirim ke OBS, jadi tidak perlu dipasang di PC output. '
                        .'Kosongkan lalu Simpan untuk kembali ke font bawaan. Pastikan lisensi font mengizinkan dipakai untuk siaran.'),

                Section::make('Teks / lirik')
                    ->schema([
                        Grid::make(2)->schema([
                            $size('text_size', 'Ukuran'),
                            $weight('text_weight', 'Tebal huruf'),
                        ]),
                    ]),

                Section::make('Header (judul kecil di atas teks)')
                    ->schema([
                        Grid::make(2)->schema([
                            $size('kicker_size', 'Ukuran'),
                            $weight('kicker_weight', 'Tebal huruf'),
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
                        Action::make('reset')
                            ->label('Kembalikan bawaan')
                            ->color('gray')
                            ->requiresConfirmation()
                            ->action(fn () => $this->resetToDefault()),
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
        $font = $data['font'] ?? null;
        $font = is_array($font) ? (array_values($font)[0] ?? null) : $font;
        $font = LowerFont::fontPath($font);

        $this->deleteOldFont($font);

        $d = LowerFont::DEFAULTS;
        LowerFont::save([
            'font' => $font,
            'text_size' => LowerFont::size($data['text_size'] ?? null, $d['text_size']),
            'text_weight' => LowerFont::weight($data['text_weight'] ?? null, $d['text_weight']),
            'kicker_size' => LowerFont::size($data['kicker_size'] ?? null, $d['kicker_size']),
            'kicker_weight' => LowerFont::weight($data['kicker_weight'] ?? null, $d['kicker_weight']),
        ]);

        $this->broadcastAndNotify($font
            ? 'Font '.basename($font).' dipakai di lower third.'
            : 'Memakai font bawaan.');
    }

    public function resetToDefault(): void
    {
        $this->deleteOldFont(null);
        Storage::disk('local')->delete(LowerFont::SETTINGS);
        $this->broadcastAndNotify('Font dan ukuran kembali ke bawaan.');
    }

    /** Hapus file font lama yang tidak dipakai lagi. */
    private function deleteOldFont(?string $keep): void
    {
        $old = LowerFont::fontPath(LowerFont::settings()['font'] ?? null);
        if ($old && $old !== $keep) {
            Storage::disk('public')->delete($old);
        }
    }

    private function broadcastAndNotify(string $body): void
    {
        // Versi aset berubah (waktu ubah lower-font.json) → output lower yang terbuka reload sendiri.
        try {
            broadcast(new LiveStateUpdated(LiveState::current()->payload()));
        } catch (Throwable $e) {
            report($e);
        }

        $this->fillForm();

        Notification::make()->success()
            ->title('Font lower third disimpan')
            ->body($body.' Output lower yang terbuka memuat ulang sendiri.')
            ->send();
    }
}
