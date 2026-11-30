<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\Mass;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update-mass')]
#[Description('Ubah data misa (nama, jadwal, romo, tema, catatan, status template). Hanya field yang dikirim yang diubah; rundown tidak disentuh.')]
class UpdateMass extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'mass_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'celebrated_at' => ['nullable', 'date'],
            'priest' => ['nullable', 'string', 'max:255'],
            'theme' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'is_template' => ['nullable', 'boolean'],
        ]);
        $args = $request->all();

        $mass = Mass::find($data['mass_id']);
        if (! $mass) {
            return Response::error("Misa id {$data['mass_id']} tidak ada.");
        }

        if (array_key_exists('title', $args) && McpData::blankToNull($data['title'] ?? null) !== null) {
            $mass->title = trim($data['title']);
        }
        if (array_key_exists('celebrated_at', $args)) {
            $mass->celebrated_at = McpData::parseDate($data['celebrated_at'] ?? null);
        }
        foreach (['priest', 'notes'] as $key) {
            if (array_key_exists($key, $args)) {
                $mass->{$key} = McpData::blankToNull($data[$key] ?? null);
            }
        }
        if (array_key_exists('theme', $args)) {
            $mass->theme_id = McpData::findTheme($data['theme'] ?? null)?->id;
        }
        if (array_key_exists('is_template', $args)) {
            $mass->is_template = (bool) $data['is_template'];
        }
        $mass->save();

        return Response::json([
            'action' => 'updated',
            'mass' => McpData::massSummary($mass->refresh()->loadCount('items')),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mass_id' => $schema->integer()->required()->description('Id misa.'),
            'title' => $schema->string()->description('Nama misa baru.'),
            'celebrated_at' => $schema->string()->description('Jadwal "YYYY-MM-DD HH:MM" (kosongkan untuk menghapus jadwal).'),
            'priest' => $schema->string()->description('Romo selebran.'),
            'theme' => $schema->string()->description('Nama tema atau kunci warna (kosong = tema default).'),
            'notes' => $schema->string()->description('Catatan.'),
            'is_template' => $schema->boolean()->description('Status template.'),
        ];
    }
}
