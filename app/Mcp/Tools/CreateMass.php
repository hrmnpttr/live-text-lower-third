<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\Mass;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('create-mass')]
#[Description('Buat planning misa BARU beserta rundown. Bisa mulai dari template (from_template_id) lalu ditambah item; item lagu cukup merujuk konten bank (library_item_id / library_code). Tidak pernah menimpa misa yang sudah ada.')]
#[IsDestructive(false)]
class CreateMass extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'celebrated_at' => ['nullable', 'date'],
            'priest' => ['nullable', 'string', 'max:255'],
            'theme' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'is_template' => ['nullable', 'boolean'],
            'from_template_id' => ['nullable', 'integer'],
        ] + McpData::massItemRules());

        $date = McpData::parseDate($data['celebrated_at'] ?? null);
        $duplicate = Mass::where('title', $data['title'])
            ->when($date, fn ($q) => $q->where('celebrated_at', $date), fn ($q) => $q->whereNull('celebrated_at'))
            ->first();
        if ($duplicate) {
            return Response::error("Misa \"{$duplicate->title}\" pada jadwal itu sudah ada (id {$duplicate->id}). Pakai add-mass-items / update-mass untuk mengubahnya.");
        }

        $template = null;
        if (! empty($data['from_template_id'])) {
            $template = Mass::with('items')->find($data['from_template_id']);
            if (! $template) {
                return Response::error("Misa/template id {$data['from_template_id']} tidak ada.");
            }
        }

        $theme = McpData::findTheme($data['theme'] ?? null);
        $prepared = McpData::prepareMassItems($data['items'] ?? []);

        $mass = DB::transaction(function () use ($data, $date, $theme, $template, $prepared) {
            $mass = Mass::create([
                'title' => trim($data['title']),
                'celebrated_at' => $date,
                'priest' => McpData::blankToNull($data['priest'] ?? null),
                'theme_id' => $theme?->id ?? $template?->theme_id,
                'notes' => McpData::blankToNull($data['notes'] ?? null),
                'is_template' => (bool) ($data['is_template'] ?? false),
            ]);

            $sort = 0;
            foreach ($template?->items ?? [] as $it) {
                $mass->items()->create(['sort' => ++$sort] + $it->only([
                    'header', 'title', 'library_item_id', 'section_index', 'body',
                    'notation', 'image_path', 'images', 'background_path', 'display', 'title_only',
                ]));
            }
            foreach ($prepared['rows'] as $row) {
                $mass->items()->create(['sort' => ++$sort] + $row);
            }

            return $mass;
        });

        return Response::json([
            'action' => 'created',
            'mass' => McpData::massDetail($mass, withText: false),
            'notation_warnings' => $prepared['warnings'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required()->description('Nama misa, mis. "Misa Pesta 1 Desember 2026".'),
            'celebrated_at' => $schema->string()->description('Jadwal, format "YYYY-MM-DD HH:MM".'),
            'priest' => $schema->string()->description('Romo selebran.'),
            'theme' => $schema->string()->description('Nama tema atau kunci warna (hijau/ungu/putih/merah/pink). Lihat list-themes.'),
            'notes' => $schema->string()->description('Catatan untuk operator.'),
            'is_template' => $schema->boolean()->description('true = jadikan template mingguan.'),
            'from_template_id' => $schema->integer()->description('Salin rundown dari misa/template ini dulu (lihat list-masses templates_only=true).'),
            'items' => $schema->array()->items(McpData::massItemSchema($schema))->description('Item rundown berurutan, ditaruh setelah item hasil salinan template.'),
        ];
    }
}
