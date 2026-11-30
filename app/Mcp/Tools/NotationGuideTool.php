<?php

namespace App\Mcp\Tools;

use App\Mcp\NotationGuide;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('notation-guide')]
#[Description('Panduan lengkap menulis not angka: sintaks, aturan jumlah token = suku kata, cara membaca partitur cetak/scan, dan aturan partitur SATB (ambil Sopran saja). Baca SEBELUM menyalin not dari partitur atau foto.')]
#[IsReadOnly]
class NotationGuideTool extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::text(NotationGuide::MARKDOWN);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
