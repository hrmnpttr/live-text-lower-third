<?php

namespace App\Mcp\Tools;

use App\Mcp\McpData;
use App\Models\LibraryItem;
use App\Models\MassItem;
use App\Support\NotationChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('save-library-item')]
#[Description('Buat konten baru di bank (lagu, mazmur, ordinarium, doa, dll.) lengkap dengan bagian-bagiannya; tiap bagian boleh berisi lirik (body) dan/atau not angka (notation). Kalau konten dengan kode/judul sama sudah ada, tool menolak kecuali overwrite=true atau id diisi.')]
class SaveLibraryItem extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'type' => ['required_without:id', 'nullable', Rule::in(array_keys(LibraryItem::TYPES))],
            'title' => ['required_without:id', 'nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
            'set_name' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'sections' => ['required_without:id', 'nullable', 'array', 'min:1'],
            'sections.*' => ['array'],
            'sections.*.name' => ['nullable', 'string', 'max:100'],
            'sections.*.notation' => ['nullable', 'string'],
            'sections.*.body' => ['nullable', 'string'],
            'overwrite' => ['nullable', 'boolean'],
        ]);
        $args = $request->all();

        $sections = null;
        if (isset($data['sections'])) {
            $sections = [];
            foreach (array_values($data['sections']) as $i => $s) {
                $section = [
                    'name' => McpData::blankToNull($s['name'] ?? null),
                    'notation' => McpData::blankToNull($s['notation'] ?? null),
                    'body' => McpData::blankToNull($s['body'] ?? null),
                ];
                if ($section['notation'] === null && $section['body'] === null) {
                    throw ValidationException::withMessages(["sections.{$i}" => 'Bagian kosong — isi body (lirik) dan/atau notation (not angka).']);
                }
                $sections[] = $section;
            }
        }

        $code = McpData::blankToNull($data['code'] ?? null);

        if (! empty($data['id'])) {
            $li = LibraryItem::find($data['id']);
            if (! $li) {
                return Response::error("Konten bank id {$data['id']} tidak ada.");
            }
            $clash = $code !== null ? McpData::findByCode($code) : null;
            if ($clash && $clash->id !== $li->id) {
                return Response::error("Kode \"{$code}\" sudah dipakai konten lain: id {$clash->id} ".$clash->displayTitle().'.');
            }
            $action = 'updated';
        } else {
            $existing = $code !== null
                ? McpData::findByCode($code)
                : LibraryItem::where('type', $data['type'])
                    ->whereNull('code')
                    ->whereRaw('LOWER(title) = ?', [mb_strtolower(trim($data['title']))])
                    ->first();

            if ($existing && ! ($data['overwrite'] ?? false)) {
                return Response::error(
                    "Sudah ada di bank: id {$existing->id} [{$existing->type}] ".$existing->displayTitle()
                    .'. Tanyakan pengguna dulu; kirim ulang dengan overwrite=true untuk menimpa, '
                    .'atau pakai judul/kode lain bila memang konten berbeda.'
                );
            }

            $li = $existing ?? new LibraryItem;
            $action = $existing ? 'overwritten' : 'created';
        }

        // Update parsial: hanya kunci yang dikirim yang diubah
        foreach (['type', 'title', 'set_name'] as $key) {
            if (array_key_exists($key, $args) && ($key === 'set_name' || McpData::blankToNull($data[$key] ?? null) !== null)) {
                $li->{$key} = McpData::blankToNull($data[$key] ?? null);
            }
        }
        if (array_key_exists('tags', $args)) {
            $li->tags = array_values(array_filter(array_map('trim', $data['tags'] ?? [])));
        }
        if (array_key_exists('code', $args)) {
            $li->code = $code;
        }
        if ($sections !== null) {
            $li->sections = $sections;
        }
        $li->save();

        // Laporan: peringatan notasi + jumlah blok tampil per bagian
        $checker = app(NotationChecker::class);
        $warnings = [];
        $blocks = [];
        foreach ($li->sections ?? [] as $i => $s) {
            $label = $s['name'] ?? "#{$i}";
            foreach ($checker->check($s['notation'] ?? null)['warnings'] as $w) {
                $warnings[] = "Bagian {$label}: {$w}";
            }
            $blocks[] = [
                'section' => $label,
                'blocks' => count(MassItem::compileNotation($s['notation'] ?? null))
                    + count(MassItem::splitTextBlocks($s['body'] ?? null)),
            ];
        }

        return Response::json([
            'action' => $action,
            'item' => McpData::librarySummary($li->refresh()),
            'display_blocks' => $blocks,
            'notation_warnings' => $warnings,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Isi untuk mengubah konten yang sudah ada (dari search-library). Hanya field yang dikirim yang diubah.'),
            'type' => $schema->string()->enum(array_keys(LibraryItem::TYPES))->description('Jenis konten. Wajib bila membuat baru.'),
            'title' => $schema->string()->description('Judul lagu/doa. Untuk ordinarium sertakan nama bagian, mis. "Kemuliaan (Misa Kita V)". Wajib bila membuat baru.'),
            'code' => $schema->string()->description('Kode buku bila ada, mis. "PS 300", "MB 401". Dipakai untuk memanggil lagu lewat nomor.'),
            'set_name' => $schema->string()->description('Khusus ordinarium: nama set, mis. "Misa Kita 5" — agar satu set bisa dipasang sekaligus lewat fill-song-list.'),
            'tags' => $schema->array()->items($schema->string())->description('Tag bebas, mis. ["adven", "komuni"].'),
            'sections' => $schema->array()->min(1)->items($schema->object([
                'name' => $schema->string()->description('Nama bagian: "Bait 1", "Refren", "Ayat 1". Boleh kosong untuk lagu satu bagian.'),
                'notation' => $schema->string()->description("Not angka opsional, pasangan baris not:/syl:. Contoh:\nnot: 1 2 | 3 3 [.3] ([43]) ||\nsyl: Sung- guh | ba- ik me- nya-"),
                'body' => $schema->string()->description('Lirik/teks. Pisahkan blok tampil dengan satu baris kosong (ideal 2 baris per blok).'),
            ]))->description('Bagian dalam urutan nyanyi. Kalau refren diulang setelah tiap bait, tulis bagian Refren berulang. Wajib bila membuat baru; bila dikirim saat update, menggantikan semua bagian lama.'),
            'overwrite' => $schema->boolean()->description('true = timpa konten lama yang kode/judulnya sama. Minta persetujuan pengguna dulu.'),
        ];
    }
}
