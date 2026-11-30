<?php

namespace App\Filament\Pages;

use App\Support\McpToken;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Buat / cabut token akses MCP HTTP untuk agen AI (mis. Hermes).
 * Token ditampilkan sekali saat dibuat; yang disimpan hanya hash-nya.
 */
class TokenMcp extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationLabel = 'Token MCP';

    protected static ?string $title = 'Token MCP — Agen AI';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.token-mcp';

    /** Teks token yang baru dibuat — hanya hidup di halaman ini sampai ditutup. */
    public ?string $newToken = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')
                ->label(fn () => McpToken::info()['admin_active'] ? 'Buat token baru' : 'Buat token')
                ->icon('heroicon-o-key')
                ->requiresConfirmation()
                ->modalHeading('Buat token MCP?')
                ->modalDescription(fn () => McpToken::info()['admin_active']
                    ? 'Token lama langsung tidak berlaku — agen yang memakainya harus diisi token baru. Token baru hanya ditampilkan sekali.'
                    : 'Token hanya ditampilkan sekali setelah dibuat. Simpan di konfigurasi agen (Hermes).')
                ->modalSubmitActionLabel('Buat')
                ->action(function (): void {
                    $this->newToken = McpToken::generate();

                    Notification::make()->success()
                        ->title('Token MCP dibuat')
                        ->body('Salin sekarang — token tidak bisa ditampilkan lagi setelah halaman ini ditutup.')
                        ->send();
                }),
            Action::make('revoke')
                ->label('Cabut token')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->visible(fn () => McpToken::info()['admin_active'])
                ->requiresConfirmation()
                ->modalHeading('Cabut token MCP?')
                ->modalDescription('Agen yang memakai token ini tidak bisa terhubung lagi sampai diberi token baru.')
                ->modalSubmitActionLabel('Cabut')
                ->action(function (): void {
                    McpToken::revoke();
                    $this->newToken = null;

                    Notification::make()->success()->title('Token MCP dicabut')->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'info' => McpToken::info(),
            'url' => request()->getSchemeAndHttpHost().'/mcp/liturgia',
            'artisan' => base_path('artisan'),
        ];
    }
}
