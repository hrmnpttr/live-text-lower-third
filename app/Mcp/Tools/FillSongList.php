<?php

namespace App\Mcp\Tools;

use App\Models\Mass;
use App\Support\SongListResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('fill-song-list')]
#[Description('Isi slot lagu rundown dari daftar singkat petugas (sama seperti tombol "Daftar lagu petugas" di admin), mis. "pembuka 300", "misa kita 5", "komuni 425 428". Slot dengan header sama yang sudah ada diisi ulang; sisanya ditambahkan di akhir.')]
class FillSongList extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'mass_id' => ['required', 'integer'],
            'list' => ['required', 'string'],
        ]);

        $mass = Mass::find($data['mass_id']);
        if (! $mass) {
            return Response::error("Misa id {$data['mass_id']} tidak ada.");
        }

        $report = app(SongListResolver::class)->apply($mass, $data['list']);

        return Response::json([
            'filled' => $report['ok'],
            'missing' => $report['missing'],
            'hint' => $report['missing'] === [] ? null
                : 'Lagu yang belum ada di bank: simpan dulu dengan save-library-item (isi code, mis. "PS 300"), lalu ulangi baris itu saja.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mass_id' => $schema->integer()->required()->description('Id misa.'),
            'list' => $schema->string()->required()->description("Satu slot per baris. Kata kunci: pembuka/perarakan, mazmur, persembahan, komuni, madah syukur, penutup + nomor (default buku PS; bisa \"mb 401\") atau judul. \"misa kita 5\" memasang set ordinarium. Contoh:\npembuka 300\nmisa kita 5\nkomuni 425 428\npenutup 500"),
        ];
    }
}
