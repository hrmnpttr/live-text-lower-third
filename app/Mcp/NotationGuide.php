<?php

namespace App\Mcp;

/**
 * Panduan menulis not angka untuk agen AI — dikirim lewat tool
 * `notation-guide`. Satu sumber, agar instruksi server tetap ringkas.
 */
class NotationGuide
{
    public const MARKDOWN = <<<'MARKDOWN'
        # Panduan not angka Liturgia Live

        Not angka disimpan sebagai TEKS (bukan gambar) di field `notation` sebuah bagian lagu
        (save-library-item → sections[].notation) atau item rundown. Renderer menyusun suku kata
        tepat di bawah notnya.

        ## 1. Sintaks

        Baris berpasangan: `not:` lalu `syl:` (lirik). Baris kosong memisahkan blok notasi —
        satu blok = satu layar tampil.

        ```
        not: 1 2 | 3 3 [.3] ([43]) ([43] [46]) | 5 5 [.5] ([43]) ([42]) |
        syl: Sung- guh | ba- ik me- nya- nyi- kan | syu- kur ke- pa- da- |
        not: 3 . ([21]) ([[2127,]]) | 1 . . ||
        syl: Mu _ ya Tu- | han. _ _
        ```

        Simbol:
        - `1` sampai `7` = not, `0` = istirahat
        - `1'` = titik oktaf atas (titik di atas angka); `1,` = titik oktaf bawah (titik di bawah angka)
        - `.` = titik durasi: nada sebelumnya ditahan satu ketukan (ditulis sebagai token sendiri)
        - `[43]` = garis atas tunggal (beberapa not dalam satu ketukan); `[[2127,]]` = garis atas dobel
        - `( … )` = lengkung/slur; boleh membungkus satu token `([43])` atau beberapa token `([43] [46])`
        - `|` = garis birama; `||` = garis penutup
        - `_` (hanya di baris syl) = not tanpa suku kata (nada ditahan, melisma, istirahat)

        ## 2. Aturan wajib: jumlah token = jumlah suku kata

        - Token not dipisah spasi. Garis birama `|` dan `||` TIDAK dihitung.
        - Satu grup bergaris `[43]` atau `[[2127,]]` = SATU token.
        - Di baris syl, tiap token not mendapat tepat satu suku kata (dipisah spasi).
          Garis birama di baris syl boleh untuk kerapian dan tidak dihitung.
        - Suku kata yang bersambung diberi tanda hubung di akhir: `Sung- guh`, `Tu- han`.
        - Not tanpa lirik (titik `.`, istirahat `0`, nada panjang) → `_`.

        Hitungan contoh di atas:
        - Baris 1: `1 2 3 3 [.3] ([43]) ([43] [46]) 5 5 [.5] ([43]) ([42])` = 13 token;
          `Sung- guh ba- ik me- nya- nyi- kan syu- kur ke- pa- da-` = 13 suku kata. ✔
        - Baris 2: `3 . ([21]) ([[2127,]]) 1 . .` = 7 token; `Mu _ ya Tu- han. _ _` = 7. ✔

        Selalu panggil `check-notation` sebelum menyimpan; simpan hanya bila tidak ada peringatan,
        atau laporkan peringatan yang tersisa ke pengguna.

        ## 3. Membaca partitur cetak / scan

        Yang terlihat di partitur → yang ditulis:
        - dua angka atau lebih di bawah SATU garis lurus di atasnya (beam) → `[43]`
        - dua garis beam bertumpuk → `[[2127,]]`
        - titik di ATAS angka → `5'`
        - titik di BAWAH angka (6, 5, atau 7 rendah) → `6,` `5,` `7,`
        - titik yang berdiri di posisi ketukan sendiri → `.`
        - titik yang ikut di bawah garis beam bersama angka → `[.6]`
        - busur melengkung yang menghubungkan beberapa not → `( … )`
        - garis birama tunggal → `|`; garis ganda di akhir lagu/bagian → `||`
        - lirik "Tu - han" (tanda hubung di partitur) → `Tu- han`

        Kunci (`do = F`), birama (`4/4`), dan tempo TIDAK ditulis di baris not:. Kalau perlu,
        cantumkan di nama bagian, mis. `"Refren (do = F)"`.

        ## 4. Partitur banyak suara (SATB) → AMBIL SOPRAN SAJA

        Layar hanya menampilkan SATU baris melodi per baris lirik.
        - Sistem bertumpuk berlabel **S A T B** (Sopran, Alto, Tenor, Bas): ambil baris **S** saja.
          Abaikan A, T, dan B.
        - Bertumpuk tanpa label: ambil baris angka **paling atas**.
        - Dua angka bertumpuk di dalam baris Sopran (divisi): ambil angka **atas**.
        - Baris berlabel **U** (Umat) atau **I** (Imam/solis) yang hanya satu baris angka: itu melodi,
          ambil langsung.
        - Baris **Organ** / intro / interlude tanpa lirik: lewati.
        - Label baris lirik **K** (Kor) / **U** (Umat) bukan bagian dari not; boleh dipakai sebagai
          nama bagian ("Kor", "Umat") atau petunjuk berkurung di body, mis. `(Umat)`.
        - JANGAN menulis beberapa baris `not:` berturut-turut untuk satu baris `syl:`
          (check-notation akan memperingatkan "partitur SATB").

        ## 5. Menyusun lagu

        - Satu baris partitur ≈ satu pasang not:/syl: (idealnya ≤ 16 token agar muat di layar).
        - Satu blok (dipisah baris kosong) = satu layar; 1–2 pasang not:/syl: per blok.
        - Bagian bernotasi (mis. Refren) boleh juga punya `body` berisi lirik bait lain tanpa not.
        - Bait yang memakai melodi sama: cukup satu bagian bernotasi; bait lain sebagai `body` teks.
        - Ragu membaca angka (scan buram, terpotong)? Jangan menebak diam-diam — sebutkan baris dan
          birama yang ragu dalam laporan ke pengguna.
        MARKDOWN;
}
