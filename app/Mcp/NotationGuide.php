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
        - `4/` = kres, naik ½ nada (angka dicoret garis miring `/`, mis. 4 → fi);
          `7\` = mol, turun ½ nada (angka dicoret `\`, mis. 7 → sa). Boleh digabung: `4/'`, `7\,`
        - `.` = titik durasi: nada sebelumnya ditahan (kolom sendiri, mis. `3 .`)
        - `[ … ]` = garis atas (beam); `[[ … ]]` = garis atas dobel
        - `( … )` = lengkung/slur; satu kolom `([43])` = busur kecil; beberapa kolom `([43] [46])` = SATU
          lengkung menyambung, boleh melewati birama `(5 | 5)`. Contoh nada diikat: `([5 . .] [5) . .]`
          = garis atas di tiap `5 . .`, lengkung dari 5 pertama ke 5 kedua; 5 kedua (nada diikat)
          diberi `_` di syl, mis. `syl: ya- _`.
        - `|` = garis birama; `||` = garis penutup
        - `_` (hanya di baris syl) = not tanpa suku kata (nada ditahan, melisma, istirahat)

        Spasi = pemisah KOLOM, juga di dalam kurung:
        - `[43]` (tanpa spasi) = satu kolom: 4 dan 3 di bawah satu garis, SATU suku kata (melisma).
        - `[4 3]` (pakai spasi) = dua kolom di bawah satu garis yang menyambung, masing-masing suku kata sendiri.
        - `[[2127,]]` = satu kolom bergaris dobel (satu suku kata).
        - Bersarang: `[1 [. 1]]` = garis tunggal di atas `1 . 1`, garis dobel HANYA di atas `. 1`.
          `[3 [4 3]]` = garis tunggal di atas `3 4 3`, garis dobel di atas `4 3`.

        Kurung `[ ]` juga boleh di baris syl: satu grup syl dipasangkan ke satu grup `[ ]` di baris not
        (grup yang dimulai di kolom itu). Kurung syl tidak ditampilkan.
        - Suku kata lebih sedikit dari kolom → sisanya menyambung (melisma):
          `[5 4]` + `[da-]` → "da-" di bawah 5, angka 4 tanpa suku kata.
        - Suku kata = jumlah kolom → satu per kolom: `[3 2]` + `[mai di]`.
        - Suku kata = jumlah angka → kolom dipecah per angka: `[6,1]` + `[sih- an-]` → 6 "sih-", 1 "an-".
        - Suku kata lebih banyak dari kolom/angka → check-notation memperingatkan.
        Contoh (melisma "da" di 54, "yang ber-" di 12):
        ```
        not: [3] | [5 4] [3 2] 1 [6, 6,] | [1 [. 1]] [1 1] [12] [3 [4 3]] | 2 1. ||
        syl: Dan | [da-] [mai di] bu- [mi ke-] | pa- da [o- rang] [yang ber-] [ke- nan pa-] | da- Nya.
        ```

        ## 2. Aturan wajib: jumlah kolom not = jumlah suku kata

        - Kolom not dipisah spasi (juga di dalam `[ ]`). Garis birama `|` dan `||` TIDAK dihitung.
        - Kolom yang isinya hanya titik `.` TIDAK butuh suku kata. (Menulis `_` untuknya tetap boleh.)
        - Di baris syl, tiap kolom not mendapat tepat satu suku kata (dipisah spasi),
          kecuali grup syl `[ ]` yang dipasangkan ke grup not (lihat di atas).
          Garis birama di baris syl boleh untuk kerapian dan tidak dihitung.
        - Suku kata yang bersambung diberi tanda hubung di akhir: `Sung- guh`, `Tu- han`.
        - Not tanpa lirik (istirahat `0`, nada panjang, sambungan melisma) → `_`.

        Hitungan contoh di atas:
        - Baris 1: `1 2 3 3 [.3] ([43]) ([43] [46]) 5 5 [.5] ([43]) ([42])` = 13 kolom;
          `Sung- guh ba- ik me- nya- nyi- kan syu- kur ke- pa- da-` = 13 suku kata. ✔
        - Baris 2: `3 . ([21]) ([[2127,]]) 1 . .` = 4 kolom not + 3 kolom titik;
          `Mu _ ya Tu- han. _ _` (titik memakai `_`) atau `Mu ya Tu- han.` — keduanya benar. ✔

        Contoh beam menyambung dan dobel di tengah:
        ```
        not: [3] | [5 4] [3 2] 1 [6, 6,] | [1 [. 1]] [1 1] [1 2] [3 [43]] | 2 1 . ||
        syl: Dan | da- mai di bu- mi ke- pa- | da o- rang yang ber- ke- nan pa- | da- Nya.
        ```

        Selalu panggil `check-notation` sebelum menyimpan; simpan hanya bila tidak ada peringatan,
        atau laporkan peringatan yang tersisa ke pengguna.

        ## 3. Membaca partitur cetak / scan

        Yang terlihat di partitur → yang ditulis:
        - dua angka atau lebih di bawah SATU garis lurus di atasnya (beam):
          satu suku kata untuk semuanya → `[43]`; tiap angka punya suku kata sendiri → `[4 3]`
        - dua garis beam bertumpuk → `[[2127,]]`
        - garis dobel hanya di sebagian grup (mis. `1 . 1` bergaris, `. 1` bergaris dobel) → `[1 [. 1]]`
        - titik di ATAS angka → `5'`
        - titik di BAWAH angka (6, 5, atau 7 rendah) → `6,` `5,` `7,`
        - angka dicoret garis miring naik `/` (kres) → `4/`; dicoret miring turun `\` (mol) → `7\`
        - titik yang berdiri di posisi ketukan sendiri → `.`
        - titik yang ikut di bawah garis beam bersama angka → `[.6]` (atau `[. 6]` bila 6 punya suku kata sendiri)
        - busur melengkung yang menghubungkan beberapa not → `( … )` mulai di not pertama, tutup tepat
          setelah not terakhir yang dicakup, mis. `([5 . .] [5) . .]`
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
