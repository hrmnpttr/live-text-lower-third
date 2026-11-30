<?php

namespace App\Mcp;

use App\Models\LibraryItem;
use App\Models\Mass;
use App\Models\MassItem;
use App\Models\Theme;
use App\Support\NotationChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Helper bersama untuk tool MCP: bentuk data keluaran, skema & validasi
 * item rundown, serta pencarian referensi bank/tema.
 */
class McpData
{
    // ---------------- Keluaran ----------------

    public static function librarySummary(LibraryItem $li): array
    {
        return [
            'id' => $li->id,
            'type' => $li->type,
            'code' => $li->code,
            'title' => $li->title,
            'set_name' => $li->set_name,
            'tags' => $li->tags ?? [],
            'sections' => collect($li->sections ?? [])->map(fn (array $s, int $i) => [
                'index' => $i,
                'name' => $s['name'] ?? null,
                'has_notation' => trim((string) ($s['notation'] ?? '')) !== '',
                'has_body' => trim((string) ($s['body'] ?? '')) !== '',
            ])->values()->all(),
        ];
    }

    public static function libraryFull(LibraryItem $li): array
    {
        return [
            'id' => $li->id,
            'type' => $li->type,
            'code' => $li->code,
            'title' => $li->title,
            'display_title' => $li->displayTitle(),
            'set_name' => $li->set_name,
            'tags' => $li->tags ?? [],
            'sections' => collect($li->sections ?? [])->map(fn (array $s, int $i) => [
                'index' => $i,
                'name' => $s['name'] ?? null,
                'notation' => $s['notation'] ?? null,
                'body' => $s['body'] ?? null,
            ])->values()->all(),
            'updated_at' => $li->updated_at?->toDateTimeString(),
        ];
    }

    public static function massSummary(Mass $m): array
    {
        return [
            'id' => $m->id,
            'title' => $m->title,
            'celebrated_at' => $m->celebrated_at?->format('Y-m-d H:i'),
            'priest' => $m->priest,
            'theme' => $m->theme?->name,
            'is_template' => (bool) $m->is_template,
            'items_count' => $m->items_count ?? $m->items()->count(),
        ];
    }

    /** @param bool $withText false = tanpa body/notation (ringkas, untuk balasan setelah simpan) */
    public static function massDetail(Mass $m, bool $withText = true): array
    {
        $m->load('items.libraryItem', 'theme');

        return self::massSummary($m) + [
            'notes' => $m->notes,
            'items' => $m->items->map(fn (MassItem $it) => array_filter([
                'item_id' => $it->id,
                'sort' => $it->sort,
                'header' => $it->header,
                'title' => $it->title,
                'library_item' => $it->libraryItem ? [
                    'id' => $it->libraryItem->id,
                    'type' => $it->libraryItem->type,
                    'display_title' => $it->libraryItem->displayTitle(),
                ] : null,
                'section_index' => $it->section_index,
                'body' => $withText ? $it->body : null,
                'notation' => $withText ? $it->notation : null,
                'display' => $it->display,
                'title_only' => (bool) $it->title_only,
                'blocks' => count($it->toCompiledArray()['blocks']),
            ], fn ($v) => $v !== null))->values()->all(),
        ];
    }

    // ---------------- Item rundown ----------------

    /** Skema JSON satu item rundown (dipakai create-mass & add-mass-items). */
    public static function massItemSchema(JsonSchema $schema): ObjectType
    {
        return $schema->object([
            'header' => $schema->string()->description('Nama bagian liturgi, KAPITAL. Mis. LAGU PEMBUKA, TUHAN KASIHANILAH KAMI, MAZMUR TANGGAPAN, BACAAN PERTAMA, LAGU KOMUNI, LAGU PENUTUP.'),
            'title' => $schema->string()->description('Judul tampil. Kosongkan untuk memakai judul dari bank. Untuk bacaan isi mis. "Yesaya 2:1-5".'),
            'library_item_id' => $schema->integer()->description('Id konten bank (dari search-library / save-library-item).'),
            'library_code' => $schema->string()->description('Alternatif id: kode buku di bank, mis. "PS 300" atau "MB 401".'),
            'library_title' => $schema->string()->description('Alternatif id: judul persis di bank.'),
            'section_index' => $schema->integer()->min(0)->description('Hanya tampilkan bagian ke-n dari konten bank (0 = pertama). Kosong = semua bagian.'),
            'body' => $schema->string()->description('Teks manual. Blok tampil dipisah satu baris kosong; baris "(Berdiri)" tampil sebagai petunjuk kecil.'),
            'notation' => $schema->string()->description('Not angka manual (pasangan baris not:/syl:).'),
            'display' => $schema->string()->enum(['both', 'full', 'lower'])->description('Tampil di: both (default), full, lower.'),
            'title_only' => $schema->boolean()->description('true = tampilkan judul saja (mis. bacaan tanpa teks penuh).'),
        ]);
    }

    /** Aturan validasi untuk array item di bawah kunci $key. */
    public static function massItemRules(string $key = 'items'): array
    {
        return [
            $key => ['array'],
            "{$key}.*" => ['array'],
            "{$key}.*.header" => ['nullable', 'string', 'max:255'],
            "{$key}.*.title" => ['nullable', 'string', 'max:255'],
            "{$key}.*.library_item_id" => ['nullable', 'integer'],
            "{$key}.*.library_code" => ['nullable', 'string', 'max:255'],
            "{$key}.*.library_title" => ['nullable', 'string', 'max:255'],
            "{$key}.*.section_index" => ['nullable', 'integer', 'min:0'],
            "{$key}.*.body" => ['nullable', 'string'],
            "{$key}.*.notation" => ['nullable', 'string'],
            "{$key}.*.display" => ['nullable', 'in:both,full,lower'],
            "{$key}.*.title_only" => ['nullable', 'boolean'],
        ];
    }

    /**
     * Ubah input item menjadi baris siap simpan. Semua referensi bank
     * dicek dulu — kalau ada yang tidak ketemu, lempar error dan tidak ada
     * yang disimpan.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array{rows: array<int, array<string, mixed>>, warnings: array<int, string>}
     */
    public static function prepareMassItems(array $items, string $key = 'items'): array
    {
        $rows = [];
        $errors = [];
        $warnings = [];
        $checker = app(NotationChecker::class);

        foreach (array_values($items) as $i => $in) {
            $label = "{$key}.{$i}";
            $li = null;

            if (! empty($in['library_item_id'])) {
                $li = LibraryItem::find($in['library_item_id']);
                if (! $li) {
                    $errors["{$label}.library_item_id"] = "Konten bank id {$in['library_item_id']} tidak ada.";
                }
            } elseif (! empty($in['library_code'])) {
                $li = self::findByCode($in['library_code']);
                if (! $li) {
                    $errors["{$label}.library_code"] = "Kode \"{$in['library_code']}\" belum ada di bank — simpan dulu dengan save-library-item.";
                }
            } elseif (! empty($in['library_title'])) {
                $li = LibraryItem::whereRaw('LOWER(title) = ?', [mb_strtolower(trim($in['library_title']))])->first();
                if (! $li) {
                    $errors["{$label}.library_title"] = "Judul \"{$in['library_title']}\" belum ada di bank — cek dengan search-library.";
                }
            }

            $sectionIndex = $in['section_index'] ?? null;
            if ($li && $sectionIndex !== null && ! isset(($li->sections ?? [])[$sectionIndex])) {
                $errors["{$label}.section_index"] = "Konten \"{$li->title}\" tidak punya bagian ke-{$sectionIndex}.";
            }

            $notation = self::blankToNull($in['notation'] ?? null);
            foreach ($checker->check($notation)['warnings'] as $w) {
                $warnings[] = "{$label} (".($in['header'] ?? 'tanpa header')."): {$w}";
            }

            $body = self::blankToNull($in['body'] ?? null);
            $header = self::blankToNull($in['header'] ?? null);
            $title = self::blankToNull($in['title'] ?? null) ?? $li?->displayTitle();

            if ($header === null && $title === null && $li === null && $body === null && $notation === null) {
                $errors[$label] = 'Item kosong — isi minimal header, title, konten bank, body, atau notation.';
            }

            $rows[] = [
                'header' => $header !== null ? mb_strtoupper($header) : null,
                'title' => $title,
                'library_item_id' => $li?->id,
                'section_index' => $sectionIndex,
                'body' => $body,
                'notation' => $notation,
                'display' => $in['display'] ?? 'both',
                // Tanpa isi apa pun → tampil judul/header saja
                'title_only' => (bool) ($in['title_only'] ?? ($li === null && $body === null && $notation === null)),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['rows' => $rows, 'warnings' => $warnings];
    }

    // ---------------- Referensi ----------------

    public static function findByCode(string $code): ?LibraryItem
    {
        $code = trim($code);

        return LibraryItem::where('code', $code)->first()
            ?? LibraryItem::whereRaw("UPPER(REPLACE(code, ' ', '')) = ?", [mb_strtoupper(str_replace(' ', '', $code))])->first();
    }

    /** Tema berdasarkan nama persis atau kunci warna (hijau, ungu, putih, merah, pink). */
    public static function findTheme(?string $value): ?Theme
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $theme = Theme::where('name', $value)->first()
            ?? Theme::where('color_key', mb_strtolower(trim($value)))->orderByDesc('is_default')->first();

        if (! $theme) {
            throw ValidationException::withMessages([
                'theme' => "Tema \"{$value}\" tidak ada. Pilihan: ".Theme::pluck('name')->implode(', ').'.',
            ]);
        }

        return $theme;
    }

    public static function parseDate(?string $value): ?Carbon
    {
        return $value === null || trim($value) === '' ? null : Carbon::parse($value);
    }

    public static function blankToNull(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = trim(str_replace("\r\n", "\n", (string) $v));

        return $v === '' ? null : $v;
    }
}
