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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-mass')]
#[Description('Ambil detail satu misa beserta rundown (urutan item, header, judul, konten bank yang dipakai, teks manual, jumlah blok tampil).')]
#[IsReadOnly]
class GetMass extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'mass_id' => ['required', 'integer'],
            'with_text' => ['nullable', 'boolean'],
        ]);

        $mass = Mass::find($data['mass_id']);
        if (! $mass) {
            return Response::error("Misa id {$data['mass_id']} tidak ada.");
        }

        return Response::json(McpData::massDetail($mass, $data['with_text'] ?? true));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mass_id' => $schema->integer()->required()->description('Id misa (dari list-masses).'),
            'with_text' => $schema->boolean()->description('false = tanpa teks manual/notasi (lebih ringkas). Default true.'),
        ];
    }
}
