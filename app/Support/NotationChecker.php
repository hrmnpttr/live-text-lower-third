<?php

namespace App\Support;

/**
 * Memeriksa markup not angka (baris "not:" / "syl:") sebelum disimpan.
 * Aturan token sama dengan renderer public/liturgia/js/notangka.js:
 * tiap token not (bukan birama) memakai tepat satu suku kata.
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

    /** Hitung token not (tanpa birama) seperti parseTokens() di notangka.js. */
    public function countNoteTokens(string $not, array &$problems = []): int
    {
        $count = 0;

        foreach (preg_split('/\s+/', trim($not)) ?: [] as $t) {
            if ($t === '' || $t === '|' || $t === '||') {
                continue;
            }

            $core = $t;
            if (str_starts_with($core, '(')) {
                $core = substr($core, 1);
            }
            if (str_ends_with($core, ')')) {
                $core = substr($core, 0, -1);
            }
            if (str_starts_with($core, '[[')) {
                if (! str_ends_with($core, ']]')) {
                    $problems[] = "\"{$t}\" garis dobel belum ditutup ]]";
                }
                $core = substr($core, 2, -2);
            } elseif (str_starts_with($core, '[')) {
                if (! str_ends_with($core, ']')) {
                    $problems[] = "\"{$t}\" garis atas belum ditutup ]";
                }
                $core = substr($core, 1, -1);
            }

            if (preg_match('/[^0-7.\',]/', $core)) {
                $problems[] = "\"{$t}\" berisi karakter selain 0-7 . ' ,";
            }

            if (preg_match('/[0-9.]/', $core)) {
                $count++;
            }
        }

        return $count;
    }

    public function countSyllables(string $syl): int
    {
        return count(array_filter(
            preg_split('/\s+/', trim($syl)) ?: [],
            fn (string $s) => $s !== '' && $s !== '|' && $s !== '||'
        ));
    }

    /** @param array<int, string> $warnings */
    private function checkPair(string $not, string $syl, int $blockNo, int $lineNo, array &$warnings): void
    {
        $problems = [];
        $notes = $this->countNoteTokens($not, $problems);
        $syls = $this->countSyllables($syl);

        foreach ($problems as $p) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$p}";
        }

        if ($notes !== $syls) {
            $warnings[] = "Blok {$blockNo} baris {$lineNo}: {$notes} token not vs {$syls} suku kata — tambah \"_\" untuk not tanpa suku kata, atau gabungkan not dalam [..] / (..).";
        }
    }
}
