<?php

namespace App\Mcp\Tools;

use App\Models\Theme;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-themes')]
#[Description('Daftar tema tampilan (warna liturgi). Nama tema atau kunci warnanya (hijau, ungu, putih, merah, pink) dipakai di create-mass/update-mass.')]
#[IsReadOnly]
class ListThemes extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json([
            'items' => Theme::orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (Theme $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'color_key' => $t->color_key,
                    'is_default' => (bool) $t->is_default,
                ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
