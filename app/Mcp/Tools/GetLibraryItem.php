<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\LibraryItem;
use App\Support\NotationChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-library-item')]
#[Description('Ambil isi lengkap satu konten bank: semua bagian (bait/refren/ayat) beserta lirik dan not angka, plus peringatan notasi bila ada.')]
#[IsReadOnly]
class GetLibraryItem extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['id' => ['required', 'integer']]);

        $li = LibraryItem::find($data['id']);
        if (! $li) {
            return Response::error("Konten bank id {$data['id']} tidak ada.");
        }

        $checker = app(NotationChecker::class);
        $warnings = [];
        foreach ($li->sections ?? [] as $i => $s) {
            foreach ($checker->check($s['notation'] ?? null)['warnings'] as $w) {
                $warnings[] = 'Bagian '.($s['name'] ?? "#{$i}").": {$w}";
            }
        }

        return Response::json(McpData::libraryFull($li) + ['notation_warnings' => $warnings]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('Id konten bank.'),
        ];
    }
}
