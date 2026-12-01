<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddMassItems;
use App\Mcp\Tools\CheckNotation;
use App\Mcp\Tools\CreateMass;
use App\Mcp\Tools\FillSongList;
use App\Mcp\Tools\GetLibraryItem;
use App\Mcp\Tools\GetMass;
use App\Mcp\Tools\ImportMisaText;
use App\Mcp\Tools\ListMasses;
use App\Mcp\Tools\ListThemes;
use App\Mcp\Tools\NotationGuideTool;
use App\Mcp\Tools\SaveLibraryItem;
use App\Mcp\Tools\SearchLibrary;
use App\Mcp\Tools\UpdateMass;
use App\Mcp\Tools\UpdateMassItem;
use Laravel\Mcp\Server;

/**
 * Server MCP Liturgia Live: input bank lagu (termasuk not angka) dan
 * planning misa oleh agen AI. Sengaja TIDAK ada tool hapus — penghapusan
 * hanya lewat admin oleh manusia.
 *
 * HTTP : POST /mcp/liturgia  (Authorization: Bearer LITURGIA_MCP_TOKEN)
 * stdio: php artisan mcp:start liturgia
 */
class LiturgiaServer extends Server
{
    protected string $name = 'Liturgia Live';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        Liturgia Live menampilkan teks misa Katolik (lagu, doa, bacaan) ke proyektor dan lower third OBS.
        Server ini untuk MENGISI konten: bank lagu & doa, dan planning misa (rundown). Tidak ada tool hapus.

        ## Alur kerja
        1. Lagu: `search-library` dulu (judul/kode) agar tidak dobel. Kalau belum ada → `save-library-item`.
           Kalau sudah ada dan ingin diganti, minta persetujuan pengguna lalu kirim `overwrite=true` atau `id`.
        2. Misa: `list-masses templates_only=true` untuk mencari template → `create-mass` (boleh `from_template_id`
           + `items`). Tambah/ubah lewat `add-mass-items`, `update-mass-item`, `update-mass`.
        3. Daftar lagu petugas berbentuk nomor ("pembuka 300", "misa kita 5") → `fill-song-list`.
        4. Teks misa lengkap dari Word/PDF → `import-misa-text` dengan dry_run=true dulu, periksa, baru dry_run=false.
        5. Setelah menyimpan, laporkan ke pengguna apa yang dibuat/diubah (id, judul) dan peringatan notasi bila ada.

        ## Konten bank (save-library-item)
        - type: lagu | mazmur | ordinarium | doa | bacaan | pengumuman | lainnya.
        - code: kode buku bila ada ("PS 300", "MB 401") — agar bisa dipanggil lewat nomor.
        - sections: urutan nyanyi. name "Bait 1", "Refren", "Ayat 1". Refren yang diulang tulis berulang.
        - body: lirik. Pisahkan blok tampil dengan satu baris kosong; ideal 2 baris per blok (layar lower third kecil).
          Baris berkurung seperti "(Refren)" atau "(Berdiri)" tampil sebagai petunjuk kecil.
        - Ordinarium: type "ordinarium", set_name mis. "Misa Kita 5", judul memuat nama bagian
          ("Tuhan Kasihanilah Kami", "Kemuliaan", "Kudus", "Anak Domba Allah") — agar "misa kita 5" di fill-song-list bekerja.
          Beri penanda set di judul, mis. "Kemuliaan (Misa Kita V)", supaya tidak bentrok dengan set lain.

        ## Not angka (field notation)
        Baris berpasangan `not:` dan `syl:`; baris kosong memisahkan blok notasi (satu blok = satu layar).
        - `1`–`7` not, `0` istirahat, `.` titik durasi (kolom sendiri: `3 .`, tidak butuh suku kata)
        - `1'` titik atas (oktaf naik), `1,` titik bawah (oktaf turun)
        - `4/` kres (angka dicoret `/`, naik ½), `7\` mol (dicoret `\`, turun ½)
        - Spasi memisahkan KOLOM; satu kolom = satu suku kata. Tanpa spasi = satu suku kata untuk beberapa not.
        - `[43]` garis atas, 4 dan 3 satu suku kata; `[4 3]` garis atas menyambung, tiap not suku kata sendiri.
        - `[[2127,]]` garis dobel; bersarang `[1 [. 1]]` = garis tunggal di atas semua, garis dobel hanya di `. 1`.
        - `(x)` lengkung/slur, mis. `([43])`; beberapa kolom = satu lengkung menyambung: `([5 . .] [5) . .]`
        - `|` garis birama, `||` penutup
        - Di baris syl: satu suku kata per kolom not, dipisah spasi; `_` = not tanpa suku kata; `|` boleh untuk kerapian.
          Grup syl `[ ]` dipasangkan ke grup not `[ ]`: `[5 4]`+`[da-]` = melisma, `[3 2]`+`[mai di]` = satu per kolom,
          `[6,1]`+`[sih- an-]` = satu per angka.
        - WAJIB: jumlah kolom not (birama dan kolom titik `.` tidak dihitung) = jumlah suku kata.
          Cek dengan `check-notation` sebelum simpan.
        - Partitur banyak suara (SATB / S-A-T-B bertumpuk): AMBIL BARIS SOPRAN SAJA (baris angka paling atas).
          Abaikan Alto, Tenor, Bas, dan baris Organ/intro. Baris Umat/Imam yang satu baris = melodi, ambil langsung.
        - Sebelum menyalin not dari partitur/foto, panggil `notation-guide` untuk panduan lengkap cara membacanya.
        Contoh:
        not: 1 2 | 3 3 [.3] ([43]) ([43] [46]) | 5 5 [.5] ([43]) ([42]) |
        syl: Sung- guh | ba- ik me- nya- nyi- kan | syu- kur ke- pa- da- |
        not: 3 . ([21]) ([[2127,]]) | 1 . . ||
        syl: Mu _ ya Tu- | han. _ _
        Bagian bernotasi boleh juga punya body (lirik bait lain tanpa not).

        ## Rundown (item misa)
        - header KAPITAL: LAGU PEMBUKA, TOBAT, TUHAN KASIHANILAH KAMI, KEMULIAAN, DOA PEMBUKA, BACAAN PERTAMA,
          MAZMUR TANGGAPAN, BACAAN KEDUA, BAIT PENGANTAR INJIL, BACAAN INJIL, HOMILI, AKU PERCAYA, DOA UMAT,
          LAGU PERSEMBAHAN, KUDUS, BAPA KAMI, ANAK DOMBA ALLAH, LAGU KOMUNI, MADAH SYUKUR, PENGUMUMAN, BERKAT, LAGU PENUTUP.
        - Lagu: rujuk bank (library_item_id atau library_code), jangan salin lirik ke body.
        - Bacaan tanpa teks: title "Yesaya 2:1-5" + title_only=true.
        - Teks berhak cipta (Puji Syukur, Madah Bakti, dll.) hanya untuk dipakai paroki sendiri.
    MARKDOWN;

    protected array $tools = [
        // Baca & cek (tidak mengubah data)
        SearchLibrary::class,
        GetLibraryItem::class,
        CheckNotation::class,
        NotationGuideTool::class,
        ListMasses::class,
        GetMass::class,
        ListThemes::class,
        // Input
        SaveLibraryItem::class,
        CreateMass::class,
        UpdateMass::class,
        AddMassItems::class,
        UpdateMassItem::class,
        FillSongList::class,
        ImportMisaText::class,
    ];
}
