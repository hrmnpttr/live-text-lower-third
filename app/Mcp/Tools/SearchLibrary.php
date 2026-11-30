<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\LibraryItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-library')]
#[Description('Cari konten di bank lagu & doa (lagu, mazmur, ordinarium, doa, dll.) berdasarkan judul atau kode buku. Panggil ini SEBELUM save-library-item agar tidak membuat duplikat.')]
#[IsReadOnly]
class SearchLibrary extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(LibraryItem::TYPES))],
            'set_name' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = LibraryItem::query()
            ->when($data['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($data['set_name'] ?? null, fn ($q, $set) => $q->where('set_name', 'like', '%'.$set.'%'))
            ->when($data['query'] ?? null, function ($q, $term) {
                $compact = mb_strtoupper(str_replace(' ', '', $term));
                $q->where(fn ($w) => $w
                    ->where('title', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%')
                    ->orWhereRaw("UPPER(REPLACE(code, ' ', '')) = ?", [$compact]));
            })
            ->orderBy('type')
            ->orderBy('title');

        $total = (clone $query)->count();
        $items = $query->limit($data['limit'] ?? 20)->get();

        return Response::json([
            'total' => $total,
            'shown' => $items->count(),
            'items' => $items->map(fn (LibraryItem $li) => McpData::librarySummary($li))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Potongan judul atau kode, mis. "Tuhan Memanggil" atau "PS 300".'),
            'type' => $schema->string()->enum(array_keys(LibraryItem::TYPES))->description('Filter jenis konten.'),
            'set_name' => $schema->string()->description('Filter set ordinarium, mis. "Misa Kita 5".'),
            'limit' => $schema->integer()->min(1)->max(100)->description('Maksimal hasil (default 20).'),
        ];
    }
}
