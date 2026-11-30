<?php

namespace App\Support;

use App\Models\Mass;

/**
 * Memotong teks misa lengkap (hasil copy dari Word/PDF) menjadi
 * item rundown per header liturgi: LAGU PEMBUKA, TOBAT, dst.
 *
 * - Header boleh huruf kecil ("Lagu pembuka", "Penutup") asalkan satu baris
 *   berisi persis nama header. Baris KAPITAL juga diterima dengan awalan
 *   header (mis. "BACAAN PERTAMA YES 2").
 * - Satu bagian lagu boleh berisi beberapa lagu. Baris judul (baris pendek
 *   setelah baris kosong yang langsung diikuti bait berbutir "•", seperti
 *   hasil copy daftar lagu dari Word) memulai item baru dengan header sama.
 * - Di bagian lagu, butir "•" menjadi pemisah bait dan "Reff"/"Refrain"
 *   menjadi petunjuk kecil "(Refren)".
 */
class MisaTextImporter
{
    /** Header yang dikenali. Header lain yang mirip (awalan sama) juga diterima. */
    public const KNOWN_HEADERS = [
        'PRA-LITURGI', 'PRA- LITURGI', 'RITUS PEMBUKA', 'LAGU PEMBUKA', 'ANTIFON PEMBUKA',
        'TANDA SALIB DAN SALAM PEMBUKA', 'TANDA SALIB', 'SALAM PEMBUKA', 'PENGANTAR',
        'TOBAT', 'DOA TOBAT', 'ABSOLUSI', 'TUHAN KASIHANILAH KAMI', 'KEMULIAAN',
        'DOA PEMBUKA', 'LITURGI SABDA', 'BACAAN PERTAMA', 'BACAAN I', 'MAZMUR TANGGAPAN',
        'BACAAN KEDUA', 'BACAAN II', 'BAIT PENGANTAR INJIL', 'ALLELUYA', 'BACAAN INJIL',
        'INJIL', 'HOMILI', 'SYAHADAT', 'SYAHADAT SINGKAT', 'AKU PERCAYA', 'DOA UMAT',
        'LITURGI EKARISTI', 'PERSIAPAN PERSEMBAHAN', 'LAGU PERSEMBAHAN',
        'MENGHUNJUKKAN BAHAN PERSEMBAHAN', 'DOA PERSIAPAN PERSEMBAHAN',
        'DOA SYUKUR AGUNG', 'PREFASI', 'KUDUS', 'BAPA KAMI', 'EMBOLISME', 'DOA DAMAI',
        'SALAM DAMAI', 'ANAK DOMBA ALLAH', 'PERSIAPAN KOMUNI', 'KOMUNI', 'LAGU KOMUNI',
        'MADAH SYUKUR', 'ANTIFON SESUDAH KOMUNI', 'DOA SESUDAH KOMUNI', 'RITUS PENUTUP',
        'PENGUMUMAN', 'BERKAT', 'PENGUTUSAN', 'LAGU PENUTUP', 'PERAYAAN EKARISTI',
    ];

    /** Sebutan pendek di daftar lagu petugas → header baku. */
    private const ALIASES = [
        'PEMBUKA' => 'LAGU PEMBUKA',
        'PERARAKAN' => 'LAGU PEMBUKA',
        'LAGU PERARAKAN' => 'LAGU PEMBUKA',
        'PERSEMBAHAN' => 'LAGU PERSEMBAHAN',
        'PENUTUP' => 'LAGU PENUTUP',
    ];

    /** Header yang sering muncul sebagai baris lirik — hanya dikenali bila ditulis KAPITAL. */
    private const UPPERCASE_ONLY = ['ALLELUYA'];

    /** Baris petunjuk sikap yang dijadikan blok kecil sendiri. */
    private const CUES = ['BERDIRI', 'DUDUK', 'BERLUTUT'];

    /** Butir daftar dari Word/Docs: •, ·, ●, ◦, ▪, ■, ○, simbol Symbol/Wingdings, atau "-", "*", "–" + spasi. */
    private const BULLET = '/^(?:[\x{2022}\x{00B7}\x{25CF}\x{25E6}\x{25AA}\x{25A0}\x{25CB}\x{2023}\x{2043}\x{2219}\x{F0B7}\x{F0A7}]|[-*\x{2013}](?=\s))\s*/u';

    /** Penanda refren: "Reff", "Reff :", "Ref.", "Refrain", "Refren: teks lirik". */
    private const REFRAIN = '/^(?:reff?|refr[ae]in|refren)\s*(?:[.:]\s*(.*))?$/iu';

    /**
     * @return array<int, array{header: ?string, title: ?string, body: string, title_only: bool}>
     */
    public function parse(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $lines = array_map('trim', explode("\n", $text));
        $sections = [];
        $current = null;

        foreach ($lines as $i => $t) {
            if ($t !== '' && ($header = $this->matchHeader($t)) !== null) {
                if ($current !== null) {
                    $sections[] = $this->finalize($current);
                }
                $current = ['header' => $header, 'lines' => [], 'song' => false];
                continue;
            }

            if ($current === null) {
                if ($t === '') {
                    continue;
                }
                $current = ['header' => null, 'lines' => [], 'song' => false];
            }

            // Judul lagu berikutnya di bagian lagu yang sama → item baru, header sama
            if ($this->canHoldSongs($current['header']) && $this->isSongTitleLine($lines, $i)) {
                if ($this->hasText($current['lines'])) {
                    $sections[] = $this->finalize($current);
                    $current = ['header' => $current['header'], 'lines' => [], 'song' => true];
                } else {
                    $current['song'] = true;
                }
            }

            $current['lines'][] = $t;
        }

        if ($current !== null) {
            $sections[] = $this->finalize($current);
        }

        return array_values(array_filter(
            $sections,
            fn (array $s) => $s['header'] !== null || $s['body'] !== '' || $s['title'] !== null
        ));
    }

    /** Import hasil parse menjadi item rundown pada sebuah misa. */
    public function import(Mass $mass, string $text): int
    {
        $sort = (int) $mass->items()->max('sort');
        $count = 0;

        foreach ($this->parse($text) as $section) {
            $mass->items()->create([
                'sort' => ++$sort,
                'header' => $section['header'],
                'title' => $section['title'],
                'body' => $section['body'],
                'display' => 'both',
                'title_only' => $section['title_only'],
            ]);
            $count++;
        }

        return $count;
    }

    /** Kembalikan header baku bila baris ini header, atau null. */
    private function matchHeader(string $t): ?string
    {
        if (mb_strlen($t) > 60) {
            return null;
        }

        $u = preg_replace('/\s+/u', ' ', mb_strtoupper(trim($t, " \t:.")));
        $isUpper = ! preg_match('/\p{Ll}/u', $t);

        if (isset(self::ALIASES[$u])) {
            return self::ALIASES[$u];
        }

        foreach (self::KNOWN_HEADERS as $known) {
            // Huruf kecil hanya bila persis sama, agar baris lirik seperti
            // "Kemuliaan kepada Allah di surga" tidak dianggap header.
            if ($u === $known) {
                return ($isUpper || ! in_array($known, self::UPPERCASE_ONLY, true)) ? $known : null;
            }
            if ($isUpper && str_starts_with($u, $known.' ')) {
                return $u;
            }
        }

        return null;
    }

    /** Bagian yang boleh dipecah per judul lagu: bagian lagu, atau teks sebelum header pertama. */
    private function canHoldSongs(?string $header): bool
    {
        return $header === null || $this->isSongHeader($header);
    }

    private function isSongHeader(?string $header): bool
    {
        $u = mb_strtoupper($header ?? '');

        return str_contains($u, 'LAGU') || str_contains($u, 'MADAH');
    }

    /**
     * Judul lagu berikutnya: baris pendek tanpa tanda baca akhir, didahului
     * baris kosong, dan baris isi berikutnya adalah bait berbutir.
     *
     * @param array<int, string> $lines
     */
    private function isSongTitleLine(array $lines, int $i): bool
    {
        $t = $lines[$i];

        if ($t === '' || mb_strlen($t) > 60 || $this->isBullet($t) || $this->isCue($t)
            || preg_match(self::REFRAIN, $t) || preg_match('/[.,;:!?]$/u', $t)
            || ! preg_match('/\p{L}/u', $t)) {
            return false;
        }

        if ($i > 0 && $lines[$i - 1] !== '') {
            return false;
        }

        for ($j = $i + 1, $n = count($lines); $j < $n; $j++) {
            if ($lines[$j] !== '') {
                return $this->isBullet($lines[$j]);
            }
        }

        return false;
    }

    private function isBullet(string $t): bool
    {
        return preg_match(self::BULLET, $t) === 1;
    }

    private function isCue(string $t): bool
    {
        return preg_match('/^\(.*\)$/u', $t) === 1;
    }

    /** @param array<int, string> $lines */
    private function hasText(array $lines): bool
    {
        foreach ($lines as $line) {
            if ($line !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Bait berbutir → dipisah baris kosong; "Reff" → petunjuk "(Refren)".
     *
     * @param array<int, string> $lines
     * @return array<int, string>
     */
    private function normalizeStanzas(array $lines): array
    {
        // Kalau SEMUA baris lirik berbutir, butir itu penanda baris (bukan
        // awal bait) — cukup dibuang, pemecahan blok diserahkan ke auto-rapi.
        $lyrics = array_filter($lines, fn (string $l) => $l !== '' && ! preg_match(self::REFRAIN, $l));
        $bulleted = array_filter($lyrics, fn (string $l) => $this->isBullet($l));
        $bulletStartsStanza = count($bulleted) < count($lyrics);

        $out = [];

        foreach ($lines as $line) {
            $isBullet = $this->isBullet($line);
            $isRefrain = ! $isBullet && preg_match(self::REFRAIN, $line, $m);

            if ((($isBullet && $bulletStartsStanza) || $isRefrain) && $out !== [] && end($out) !== '') {
                $out[] = '';
            }

            if ($isBullet) {
                $line = trim((string) preg_replace(self::BULLET, '', $line));
                if ($line !== '') {
                    $out[] = $line;
                }
            } elseif ($isRefrain) {
                $out[] = '(Refren)';
                if (trim($m[1] ?? '') !== '') {
                    $out[] = trim($m[1]);
                }
            } else {
                $out[] = $line;
            }
        }

        return $out;
    }

    /**
     * @param array{header: ?string, lines: array<int, string>, song: bool} $section
     * @return array{header: ?string, title: ?string, body: string, title_only: bool}
     */
    private function finalize(array $section): array
    {
        $lines = $section['lines'];

        // Buang baris kosong di awal/akhir
        while ($lines !== [] && trim($lines[0]) === '') {
            array_shift($lines);
        }
        while ($lines !== [] && trim(end($lines)) === '') {
            array_pop($lines);
        }

        // Petunjuk sikap → beri kurung agar tampil sebagai cue kecil
        $lines = array_map(function (string $line) {
            $u = mb_strtoupper(trim($line));
            return in_array($u, self::CUES, true) ? '('.ucfirst(mb_strtolower($u)).')' : $line;
        }, $lines);

        $isSong = $section['song'] || $this->isSongHeader($section['header']);

        // Deteksi judul lagu: baris pertama pendek, bukan kapital semua,
        // bukan butir bait / refren / cue — hanya untuk lagu
        $title = null;
        if ($isSong && $lines !== []) {
            $first = trim($lines[0]);
            if ($first !== '' && mb_strlen($first) <= 60
                && $first !== mb_strtoupper($first)
                && ! preg_match('/[.:;,]$/', $first)
                && ! $this->isBullet($first) && ! $this->isCue($first)
                && ! preg_match(self::REFRAIN, $first)) {
                $title = $first;
                array_shift($lines);
                while ($lines !== [] && trim($lines[0]) === '') {
                    array_shift($lines);
                }
            }
        }

        if ($isSong) {
            $lines = $this->normalizeStanzas($lines);
        }

        // Rapikan: maksimal satu baris kosong beruntun
        $body = preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines));
        $body = trim($body ?? '');

        return [
            'header' => $section['header'],
            'title' => $title,
            'body' => $body,
            'title_only' => $body === '',
        ];
    }
}
