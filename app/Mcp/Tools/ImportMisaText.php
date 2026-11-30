<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\Mass;
use App\Models\MassItem;
use App\Support\MisaTextImporter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('import-misa-text')]
#[Description('Potong teks misa/daftar lagu lengkap (hasil copy Word/PDF) per header liturgi menjadi item rundown — sama seperti "Import teks" di admin. Default dry_run=true: hanya pratinjau, tidak menyimpan. dry_run=false menambahkan hasilnya di akhir rundown misa mass_id.')]
#[IsDestructive(false)]
class ImportMisaText extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'text' => ['required', 'string'],
            'mass_id' => ['nullable', 'integer'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $importer = app(MisaTextImporter::class);
        $sections = $importer->parse($data['text']);
        $preview = array_map(fn (array $s) => [
            'header' => $s['header'],
            'title' => $s['title'],
            'title_only' => $s['title_only'],
            'blocks' => max(1, count(MassItem::splitTextBlocks($s['body']))),
            'body_start' => mb_strimwidth(str_replace("\n", ' / ', $s['body']), 0, 120, '…'),
        ], $sections);

        if ($data['dry_run'] ?? true) {
            return Response::json([
                'dry_run' => true,
                'items' => $preview,
                'hint' => 'Periksa header/judul. Bila sudah benar, panggil lagi dengan dry_run=false dan mass_id.',
            ]);
        }

        if (empty($data['mass_id'])) {
            return Response::error('mass_id wajib untuk menyimpan. Buat misa dulu dengan create-mass.');
        }
        $mass = Mass::find($data['mass_id']);
        if (! $mass) {
            return Response::error("Misa id {$data['mass_id']} tidak ada.");
        }

        $count = $importer->import($mass, $data['text']);

        return Response::json([
            'dry_run' => false,
            'added' => $count,
            'mass' => McpData::massDetail($mass, withText: false),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'text' => $schema->string()->required()->description('Teks lengkap. Header sebaris sendiri (boleh huruf kecil: "Lagu pembuka", "Penutup"); bait berbutir (•) memisahkan lagu dalam satu bagian.'),
            'mass_id' => $schema->integer()->description('Misa tujuan (wajib bila dry_run=false).'),
            'dry_run' => $schema->boolean()->description('Default true = pratinjau saja.'),
        ];
    }
}
