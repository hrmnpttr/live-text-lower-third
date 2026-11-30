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

#[Name('list-masses')]
#[Description('Daftar planning misa (terbaru dulu), termasuk template mingguan yang bisa dipakai sebagai dasar create-mass.')]
#[IsReadOnly]
class ListMasses extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'templates_only' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $masses = Mass::query()
            ->with('theme')
            ->withCount('items')
            ->when($data['query'] ?? null, fn ($q, $t) => $q->where('title', 'like', '%'.$t.'%'))
            ->when($data['templates_only'] ?? false, fn ($q) => $q->where('is_template', true))
            ->orderByDesc('is_template')
            ->orderByDesc('celebrated_at')
            ->limit($data['limit'] ?? 20)
            ->get();

        return Response::json([
            'items' => $masses->map(fn (Mass $m) => McpData::massSummary($m))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Potongan nama misa.'),
            'templates_only' => $schema->boolean()->description('true = hanya template.'),
            'limit' => $schema->integer()->min(1)->max(100)->description('Maksimal hasil (default 20).'),
        ];
    }
}
