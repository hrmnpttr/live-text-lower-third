<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\MassItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update-mass-item')]
#[Description('Ubah satu item rundown (header, judul, konten bank, teks manual, not angka, tampilan, urutan). Hanya field yang dikirim yang diubah.')]
class UpdateMassItem extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'clear_library' => ['nullable', 'boolean'],
        ] + collect(McpData::massItemRules('item'))
            ->mapWithKeys(fn ($rules, $key) => [str_replace('item.*.', '', $key) => $rules])
            ->except(['item', 'item.*'])
            ->all());
        $args = $request->all();

        $item = MassItem::find($data['item_id']);
        if (! $item) {
            return Response::error("Item rundown id {$data['item_id']} tidak ada.");
        }

        // Gabungkan nilai lama dengan field yang dikirim, lalu validasi ulang bersama
        $merged = $item->only(['header', 'title', 'library_item_id', 'section_index', 'body', 'notation', 'display', 'title_only']);
        $libraryChanged = false;
        foreach (['library_item_id', 'library_code', 'library_title'] as $ref) {
            if (! empty($args[$ref])) {
                unset($merged['library_item_id']);
                $merged[$ref] = $data[$ref];
                $libraryChanged = true;
                break;
            }
        }
        if (! empty($data['clear_library'])) {
            $merged['library_item_id'] = null;
            $merged['section_index'] = null;
            $libraryChanged = true;
        }
        if ($libraryChanged && ! array_key_exists('title', $args)) {
            $merged['title'] = null; // ikut judul konten bank yang baru
        }
        foreach (['header', 'title', 'section_index', 'body', 'notation', 'display', 'title_only'] as $key) {
            if (array_key_exists($key, $args)) {
                $merged[$key] = $data[$key] ?? null;
            }
        }

        $prepared = McpData::prepareMassItems([$merged], 'item');
        $row = $prepared['rows'][0];
        if (array_key_exists('sort', $args) && $data['sort'] !== null) {
            $row['sort'] = $data['sort'];
        }
        $item->update($row);

        return Response::json([
            'action' => 'updated',
            'mass' => McpData::massDetail($item->mass, withText: false),
            'notation_warnings' => $prepared['warnings'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'item_id' => $schema->integer()->required()->description('Id item rundown (item_id dari get-mass).'),
            'header' => $schema->string()->description('Nama bagian liturgi, KAPITAL. Mis. LAGU KOMUNI.'),
            'title' => $schema->string()->description('Judul tampil (kosong = ikut judul konten bank).'),
            'library_item_id' => $schema->integer()->description('Ganti konten bank (id).'),
            'library_code' => $schema->string()->description('Ganti konten bank lewat kode, mis. "PS 300".'),
            'library_title' => $schema->string()->description('Ganti konten bank lewat judul persis.'),
            'clear_library' => $schema->boolean()->description('true = lepas konten bank (pakai teks manual saja).'),
            'section_index' => $schema->integer()->min(0)->description('Hanya bagian ke-n dari konten bank.'),
            'body' => $schema->string()->description('Teks manual (blok dipisah baris kosong).'),
            'notation' => $schema->string()->description('Not angka manual (not:/syl:).'),
            'display' => $schema->string()->enum(['both', 'full', 'lower'])->description('Tampil di.'),
            'title_only' => $schema->boolean()->description('Tampilkan judul saja.'),
            'sort' => $schema->integer()->min(0)->description('Nomor urut baru (urutan dibaca naik).'),
        ];
    }
}
