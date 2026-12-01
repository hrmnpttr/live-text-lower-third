<?php

namespace App\Support;

/**
 * Memeriksa markup not angka (baris "not:" / "syl:") sebelum disimpan.
 * Aturan kolom sama dengan renderer public/liturgia/js/notangka.js:
 * tiap kolom not (dipisah spasi, juga di dalam [ ]) memakai tepat satu suku kata;
 * kolom titik "." saja boleh tanpa suku kata.
 */
class NotationChecker
{
    /**
     * @return array{blocks: int, lines: int, warnings: array<int, string>}
     */
    public function check(?string $markup): array
    {
        $result = ['blocks' => 0, 'lines' => 0, 'warnings' => []];

        if ($markup === null || trim($markup) === '') {
            return $result;
        }

        $chunks = preg_split('/\n\s*\n/', str_replace("\r\n", "\n", trim($markup))) ?: [];

        foreach ($chunks as $b => $chunk) {
            $blockNo = $b + 1;
            $pending = []; // baris not yang belum dipasangkan dengan syl
            $hasPair = false;

            foreach (explode("\n", trim($chunk)) as $raw) {
                $line = trim($raw);
                if ($line === '') {
                    continue;
                }

                if (str_starts_with($line, 'not:')) {
                    $pending[] = trim(substr($line, 4));
                } elseif (str_starts_with($line, 'syl:')) {
                    $syl = trim(substr($line, 4));
                    if ($pending === []) {
                        $result['warnings'][] = "Blok {$blockNo}: baris syl tanpa not di atasnya: \"".mb_strimwidth($syl, 0, 40, '…').'"';
                    } else {
                        if (count($pending) > 1) {
                            // Beberapa baris not untuk satu baris lirik = partitur SATB disalin utuh
                            $result['warnings'][] = "Blok {$blockNo}: ".count($pending).' baris not berturut-turut untuk satu baris syl — '
                                .'sepertinya partitur SATB. Ambil hanya baris Sopran (paling atas) dan hapus baris Alto/Tenor/Bas.';
                            $result['lines'] += count($pending) - 1;
                        }
                        // Renderer memasangkan syl dengan baris not terakhir; cek baris teratas (Sopran) bila SATB
                        $this->checkPair($pending[0], $syl, $blockNo, $result['lines'] + 1, $result['warnings']);
                    }
                    $result['lines']++;
                    $hasPair = true;
                    $pending = [];
                } else {
                    $result['warnings'][] = "Blok {$blockNo}: baris diabaikan (harus diawali \"not:\" atau \"syl:\"): \"".mb_strimwidth($line, 0, 40, '…').'"';
                }
            }

            if ($pending !== []) {
                $result['warnings'][] = count($pending) > 1
                    ? "Blok {$blockNo}: ".count($pending).' baris not tanpa syl di akhir blok — kalau ini partitur SATB, ambil baris Sopran saja dan tambahkan syl.'
                    : "Blok {$blockNo}: baris not terakhir tanpa syl.";
                $result['lines'] += count($pending);
            }

            if ($hasPair || $pending !== []) {
                $result['blocks']++;
            }
        }

        return $result;
    }

    /**
     * Pecah baris not menjadi kolom seperti parseTokens() di notangka.js:
     * spasi memisahkan kolom (juga di dalam [ ]), birama tidak dihitung.
     * Kolom yang isinya hanya titik "." ditandai dot = true (tidak wajib suku kata).
     *
     * @param  array<int, string>  $problems
     * @return array<int, array{dot: bool, digits: int, group: int, seg: int}>
     */
    public function parseColumns(string $not, array &$problems = []): array
    {
        foreach (preg_split('/\s+/', trim($not)) ?: [] as $t) {
            if ($t !== '' && preg_match('#[^0-7.\',\[\]()|/\\\\]#', $t)) {
                $problems[] = "\"{$t}\" berisi karakter selain 0-7 . ' , / \\ [ ] ( ) |";
            }
        }

        $columns = [];
        $depth = 0;
        $gid = 0;    // id grup kurung terluar
        $seg = 0;    // potongan antar garis birama
        $cur = null; // null = tidak ada kolom terbuka; selain itu: jumlah angka (bukan titik) di kolom
        $curGroup = 0;
        $slur = 0;   // kedalaman kurung lengkung ( )

        $end = function () use (&$cur, &$columns, &$curGroup, &$seg): void {
            if ($cur !== null) {
                $columns[] = ['dot' => $cur === 0, 'digits' => $cur, 'group' => $curGroup, 'seg' => $seg];
                $cur = null;
            }
        };

        foreach (str_split($not) as $c) {
            if (ctype_space($c)) {
                $end();
            } elseif ($c === '|') {
                $end();
                $seg++;
            } elseif ($c === '[') {
                $end();
                if ($depth === 0) {
                    $gid++;
                }
                $depth++;
            } elseif ($c === ']') {
                $end();
                if ($depth === 0) {
                    $problems[] = 'ada "]" tanpa pasangan "["';
                } else {
                    $depth--;
                }
            } elseif ($c === '(') {
                $slur++;
            } elseif ($c === ')') {
                if ($slur === 0) {
                    $problems[] = 'ada ")" tanpa pasangan "(" — lengkung tidak tergambar';
                } else {
                    $slur--;
                }
            } elseif (ctype_digit($c) || $c === '.') {
                if ($cur === null) {
                    $curGroup = $depth > 0 ? $gid : 0;
                }
                $cur = ($cur ?? 0) + ($c === '.' ? 0 : 1);
            }
        }
        $end();

        if ($depth > 0) {
            $problems[] = "{$depth} kurung \"[\" belum ditutup \"]\"";
        }
        if ($slur > 0) {
            $problems[] = "{$slur} lengkung \"(\" belum ditutup \")\" — lengkung akan sampai ujung baris";
        }

        return $columns;
    }

    /** Jumlah kolom not yang butuh suku kata (kolom titik saja tidak dihitung). */
    public function countNoteTokens(string $not, array &$problems = []): int
    {
        return count(array_filter($this->parseColumns($not, $problems), fn (array $c) => ! $c['dot']));
    }

    /**
     * Suku kata seperti parseSyls() di notangka.js: kurung [ ] menandai grup.
     *
     * @return array<int, array{s: string, g: int, first: bool, size: int}>
     */
    public function parseSyllables(string $syl): array
    {
        $out = [];
        $sizes = [];
        $depth = 0;
        $gid = 0;

        foreach (preg_split('/\s+/', trim($syl)) ?: [] as $t) {
            if ($t === '' || $t === '|' || $t === '||') {
                continue;
            }
            $open = strlen($t) - strlen(ltrim($t, '['));
            $t = ltrim($t, '[');
            $close = strlen($t) - strlen(rtrim($t, ']'));
            $t = rtrim($t, ']');

            if ($open > 0 && $depth === 0) {
                $gid++;
            }
            $depth += $open;
            if ($t !== '') {
                $g = $depth > 0 ? $gid : 0;
                $out[] = ['s' => $t, 'g' => $g];
                if ($g) {
                    $sizes[$g] = ($sizes[$g] ?? 0) + 1;
                }
            }
            $depth = max(0, $depth - $close);
        }

        foreach ($out as $i => $item) {
            $out[$i] = [
                's' => $item['s'],
                'first' => $item['g'] > 0 && ($i === 0 || $out[$i - 1]['g'] !== $item['g']),
                'size' => $item['g'] > 0 ? $sizes[$item['g']] : 1,
                'g' => $item['g'],
            ];
        }

        return $out;
    }

    /** @param array<int, string> $warnings */
    private function checkPair(string $not, string $syl, int $blockNo, int $lineNo, array &$warnings): void
    {
        $problems = [];
        $columns = $this->parseColumns($not, $problems);
        $syls = $this->parseSyllables($syl);

        foreach ($problems as $p) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$p}";
        }

        // Seperti pairBest() di notangka.js: titik memakai "_" (format lama) hanya bila itu lebih pas
        $plain = $this->simulate($columns, $syls, false);
        $best = $plain;
        if ($plain['need'] !== $plain['have']) {
            $old = $this->simulate($columns, $syls, true);
            if (abs($old['need'] - $old['have']) < abs($plain['need'] - $plain['have'])) {
                $best = $old;
            }
        }
        ['need' => $need, 'have' => $have] = $best;
        foreach ($best['groups'] as $g) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$g}";
        }

        if ($need > $have) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$need} not vs {$have} suku kata — kurang ".($need - $have)
                .'. Tambah suku kata atau "_" (not tanpa lirik), atau gabungkan not satu suku kata tanpa spasi, mis. [54].';
        } elseif ($need < $have) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$need} not vs {$have} suku kata — lebih ".($have - $need)
                .'. Bila tiap not punya suku kata sendiri: pisahkan not dengan spasi, mis. [5 4], atau kelompokkan di syl, mis. not [54] + syl [da- mai].';
        }
    }

    /**
     * Pasangkan kolom dengan suku kata seperti pairColumns() di notangka.js.
     *
     * @param  array<int, array{dot: bool, digits: int, group: int, seg: int}>  $columns
     * @param  array<int, array{s: string, g: int, first: bool, size: int}>  $syls
     * @return array{need: int, have: int, groups: array<int, string>}
     */
    private function simulate(array $columns, array $syls, bool $dotsTakeUnderscore): array
    {
        $si = 0;
        $need = 0;
        $dotUnderscore = 0;
        $groups = [];
        $n = count($columns);

        for ($i = 0; $i < $n; $i++) {
            $col = $columns[$i];
            $sy = $syls[$si] ?? null;

            if ($col['dot']) {
                if ($dotsTakeUnderscore && $sy !== null && $sy['s'] === '_' && $sy['g'] === 0) {
                    $si++;
                    $dotUnderscore++;
                }

                continue;
            }

            if ($sy === null || ! $sy['first']) {
                $need++;
                if ($sy !== null) {
                    $si++;
                }

                continue;
            }

            // Grup syl [ ] -> grup not [ ] yang dimulai di kolom ini
            $end = $i;
            while ($col['group'] > 0 && $end + 1 < $n
                && $columns[$end + 1]['group'] === $col['group'] && $columns[$end + 1]['seg'] === $col['seg']) {
                $end++;
            }
            $noteCols = 0;
            $digits = 0;
            for ($a = $i; $a <= $end; $a++) {
                if (! $columns[$a]['dot']) {
                    $noteCols++;
                    $digits += $columns[$a]['digits'];
                }
            }
            $k = $sy['size'];
            if ($k > $noteCols && $k !== $digits) {
                $words = implode(' ', array_column(array_slice($syls, $si, $k), 's'));
                $groups[] = "grup syl [{$words}] berisi {$k} suku kata, padahal grup not di bawahnya hanya {$noteCols} kolom ({$digits} angka).";
            }
            $need += $k;
            $si += $k;
            $i = $end;
        }

        return ['need' => $need, 'have' => count($syls) - $dotUnderscore, 'groups' => $groups];
    }
}
