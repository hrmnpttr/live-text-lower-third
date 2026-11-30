<?php

namespace App\Mcp\Tools;

use App\Models\MassItem;
use App\Support\NotationChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('check-notation')]
#[Description('Periksa markup not angka (pasangan baris not:/syl:) tanpa menyimpan apa pun: jumlah token not harus sama dengan jumlah suku kata per baris. Pakai sebelum save-library-item untuk lagu bernada.')]
#[IsReadOnly]
class CheckNotation extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['notation' => ['required', 'string']]);

        $result = app(NotationChecker::class)->check($data['notation']);
        $compiled = MassItem::compileNotation($data['notation']);

        return Response::json($result + [
            'ok' => $result['warnings'] === [],
            // Hasil parse yang akan dirender: per blok, per baris {not, syl}
            'parsed' => array_map(fn (array $b) => $b['lines'], $compiled),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'notation' => $schema->string()->required()->description("Markup not angka, mis.\nnot: 1 2 | 3 3 [.3] ([43]) ||\nsyl: Sung- guh | ba- ik me- nya-"),
        ];
    }
}
