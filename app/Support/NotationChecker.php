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
            $pending = null;
            $hasPair = false;

            foreach (explode("\n", trim($chunk)) as $raw) {
                $line = trim($raw);
                if ($line === '') {
                    continue;
                }

                if (str_starts_with($line, 'not:')) {
                    if ($pending !== null) {
                        $result['warnings'][] = "Blok {$blockNo}: baris not tanpa syl: \"".mb_strimwidth($pending, 0, 40, '…').'"';
                        $result['lines']++;
                    }
                    $pending = trim(substr($line, 4));
                } elseif (str_starts_with($line, 'syl:')) {
                    $syl = trim(substr($line, 4));
                    if ($pending === null) {
                        $result['warnings'][] = "Blok {$blockNo}: baris syl tanpa not di atasnya: \"".mb_strimwidth($syl, 0, 40, '…').'"';
                    } else {
                        $this->checkPair($pending, $syl, $blockNo, $result['lines'] + 1, $result['warnings']);
                    }
                    $result['lines']++;
                    $hasPair = true;
                    $pending = null;
                } else {
                    $result['warnings'][] = "Blok {$blockNo}: baris diabaikan (harus diawali \"not:\" atau \"syl:\"): \"".mb_strimwidth($line, 0, 40, '…').'"';
                }
            }

            if ($pending !== null) {
                $result['warnings'][] = "Blok {$blockNo}: baris not terakhir tanpa syl.";
                $result['lines']++;
            }

            if ($hasPair || $pending !== null) {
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
