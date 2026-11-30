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

#[Name('add-mass-items')]
#[Description('Tambahkan item ke rundown misa yang sudah ada — di akhir, atau tepat setelah item tertentu (insert_after_item_id). Item lama tidak diubah selain digeser urutannya.')]
#[IsDestructive(false)]
class AddMassItems extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'mass_id' => ['required', 'integer'],
            'insert_after_item_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1'],
        ] + McpData::massItemRules());

        $mass = Mass::find($data['mass_id']);
        if (! $mass) {
            return Response::error("Misa id {$data['mass_id']} tidak ada.");
        }

        $after = null;
        if (! empty($data['insert_after_item_id'])) {
            $after = $mass->items()->whereKey($data['insert_after_item_id'])->first();
            if (! $after) {
                return Response::error("Item id {$data['insert_after_item_id']} bukan bagian dari misa ini.");
            }
        }

        $prepared = McpData::prepareMassItems($data['items']);
        $count = count($prepared['rows']);

        DB::transaction(function () use ($mass, $after, $prepared, $count) {
            if ($after) {
                // Geser item sesudahnya agar ada ruang
                $mass->items()->where('sort', '>', $after->sort)->increment('sort', $count);
                $sort = $after->sort;
            } else {
                $sort = (int) $mass->items()->max('sort');
            }

            foreach ($prepared['rows'] as $row) {
                $mass->items()->create(['sort' => ++$sort] + $row);
            }
        });

        return Response::json([
            'action' => 'added',
            'added' => $count,
            'mass' => McpData::massDetail($mass, withText: false),
            'notation_warnings' => $prepared['warnings'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mass_id' => $schema->integer()->required()->description('Id misa.'),
            'insert_after_item_id' => $schema->integer()->description('Sisipkan setelah item ini (item_id dari get-mass). Kosong = di akhir rundown.'),
            'items' => $schema->array()->min(1)->items(McpData::massItemSchema($schema))->required()->description('Item rundown berurutan.'),
        ];
    }
}
