<?php

namespace App\Filament\Pages;

use App\Events\LiveStateUpdated;
use App\Models\LiveState;
use App\Support\LiveSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Throwable;

/**
 * Pengaturan layar standby output full: tampil saat Clear, "Lower saja",
 * atau belum ada misa yang dipilih. Disimpan di LiveSettings (file JSON).
 */
class Standby extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tv';

    protected static ?string $navigationLabel = 'Layar Standby';

    protected static ?string $title = 'Layar Standby — Output Full';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'standby_mode' => LiveSettings::get('standby_mode', 'black'),
            'standby_image' => LiveSettings::get('standby_image'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Radio::make('standby_mode')
                    ->label('Saat Clear (dan saat Lower saja / belum pilih misa), output full menampilkan')
                    ->options([
                        'black' => 'Hitam polos (bawaan)',
                        'image' => 'Foto standby',
                        'theme' => 'Background tema + judul misa',
                    ])
                    ->descriptions([
                        'black' => 'Layar hitam total, tanpa tulisan apa pun — cocok untuk videotron/proyektor.',
                        'image' => 'Foto di bawah ditampilkan menutup layar penuh, tanpa tulisan.',
                        'theme' => 'Perilaku lama: background, watermark, serta nama misa dan romo di bawah tetap tampil.',
                    ])
                    ->default('black')
                    ->required(),
                FileUpload::make('standby_image')
                    ->label('Foto standby')
                    ->image()
                    ->disk('public')
                    ->directory('standby')
                    ->maxSize(10240)
                    ->helperText('Ideal 1920×1080 (16:9), JPG atau PNG, maks. 10 MB. Foto lain rasio akan dipotong agar menutup layar.'),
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
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $mode = $data['standby_mode'] ?? 'theme';
        $image = $data['standby_image'] ?? null;

        if ($mode === 'image' && blank($image)) {
            Notification::make()->warning()->title('Upload foto dulu untuk mode "Foto standby".')->send();

            return;
        }

        LiveSettings::set([
            'standby_mode' => $mode,
            'standby_image' => filled($image) ? $image : null,
        ]);

        // Kabari output & kontrol yang sedang terbuka; kalau Reverb mati,
        // pengaturan tetap tersimpan dan terpakai saat output resync.
        try {
            broadcast(new LiveStateUpdated(LiveState::current()->payload()));
        } catch (Throwable $e) {
            report($e);
        }

        Notification::make()->success()
            ->title('Layar standby disimpan')
            ->body('Output full yang terbuka langsung memakai pengaturan baru.')
            ->send();
    }
}
