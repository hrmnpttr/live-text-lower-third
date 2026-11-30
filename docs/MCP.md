# MCP & Akses Jaringan Lokal

Panduan menjalankan Liturgia Live agar bisa dibuka dari perangkat lain (kontrol di HP/tablet, output di PC OBS/proyektor) dan diisi oleh agen AI (mis. Hermes) lewat **MCP**.

## 1. Jalankan untuk jaringan lokal (LAN)

Di komputer server, buka dua terminal:

```bash
PHP_CLI_SERVER_WORKERS=4 php artisan serve --host=0.0.0.0 --port=8000 --no-reload
```

```bash
php artisan reverb:start
```

| Bagian | Perlu? | Keterangan |
|---|---|---|
| `--host=0.0.0.0` | Ya | Tanpa ini server hanya bisa dibuka dari komputer itu sendiri. |
| `PHP_CLI_SERVER_WORKERS=4` + `--no-reload` | Disarankan | Server bawaan PHP default 1 worker; kontrol, output, admin, dan agen MCP akan saling antre. |
| `reverb:start` (port 8080) | Ya, untuk `/control` & `/output` | Websocket realtime: tombol next di kontrol langsung mengubah output. **Tidak** dibutuhkan oleh MCP. |

Tidak perlu mengubah `.env` untuk LAN: halaman kontrol/output menyambung websocket ke `ws://<alamat yang dibuka>:8080`, dan Reverb sudah mendengarkan di `0.0.0.0:8080` (`REVERB_SERVER_HOST`).

Cari IP server: `ipconfig getifaddr en0` (macOS Wi-Fi) atau lihat di Pengaturan Jaringan. Lalu dari perangkat lain:

| Halaman | URL |
|---|---|
| Kontrol | `http://IP-SERVER:8000/control` |
| Output lower third (OBS) | `http://IP-SERVER:8000/output/lower` |
| Output teks penuh | `http://IP-SERVER:8000/output/full` |
| Admin | `http://IP-SERVER:8000/admin` |
| MCP (agen AI) | `http://IP-SERVER:8000/mcp/liturgia` |

Pastikan firewall mengizinkan port **8000** dan **8080** (macOS akan bertanya "izinkan php menerima koneksi masuk" — pilih Izinkan).

> **Dari internet (di luar jaringan gereja)** tidak didukung langsung: output memakai `ws://` tanpa TLS dan kontrol hanya dilindungi PIN sederhana. Bila benar-benar perlu, pakai VPN (mis. Tailscale) agar perangkat jauh seolah-olah satu LAN, jangan membuka port ke publik.

## 2. Server MCP

Server: `App\Mcp\Servers\LiturgiaServer` (paket resmi `laravel/mcp`). Dua cara terhubung:

### a. HTTP — agen di komputer lain (LAN)

1. Buat token di **Admin → Token MCP** → tombol **Buat token**. Token tampil **sekali saja** — salin saat itu juga
   (yang disimpan hanya hash-nya, di `storage/app/private/liturgia-settings.json`). Hilang? Buat token baru;
   token lama otomatis tidak berlaku. Tombol **Cabut token** mematikan akses.

   Alternatif lama tetap didukung: isi `LITURGIA_MCP_TOKEN=<token>` di `.env` server
   (buat acak dengan `php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"`).
   Tanpa token sama sekali = endpoint MCP HTTP mati (respons 503).
2. Di agen, daftarkan server MCP *Streamable HTTP*:
   - URL: `http://IP-SERVER:8000/mcp/liturgia`
   - Header: `Authorization: Bearer <token-tadi>`

### b. stdio — agen di komputer yang sama

Tanpa token, tanpa perlu `php artisan serve`:

```bash
php artisan mcp:start liturgia
```

### Contoh konfigurasi Hermes

Sesuaikan dengan format konfigurasi Hermes yang Anda pakai (biasanya bagian `mcp_servers` di file config-nya):

```yaml
mcp_servers:
  liturgia:                      # agen di komputer lain (HTTP)
    url: "http://IP-SERVER:8000/mcp/liturgia"
    headers:
      Authorization: "Bearer <token>"

  # atau, bila Hermes berjalan di komputer server (stdio):
  # liturgia:
  #   command: "php"
  #   args: ["/path/ke/live text/artisan", "mcp:start", "liturgia"]
```

Format JSON yang umum dipakai klien MCP lain:

```json
{
  "mcpServers": {
    "liturgia": {
      "type": "http",
      "url": "http://IP-SERVER:8000/mcp/liturgia",
      "headers": { "Authorization": "Bearer <token>" }
    }
  }
}
```

Uji koneksi dengan inspector bawaan: `php artisan mcp:inspector liturgia`.

## 3. Daftar tool

**Baca & cek** (tidak mengubah data)

| Tool | Fungsi |
|---|---|
| `search-library` | Cari lagu/doa/ordinarium di bank berdasarkan judul atau kode (PS 300). |
| `get-library-item` | Isi lengkap satu konten: bagian, lirik, not angka, peringatan notasi. |
| `check-notation` | Periksa markup not angka: jumlah token not = jumlah suku kata. |
| `notation-guide` | Panduan lengkap not angka untuk agen: sintaks, cara membaca partitur cetak/scan, dan aturan partitur SATB (ambil Sopran saja). |
| `list-masses` | Daftar misa & template. |
| `get-mass` | Detail misa + rundown. |
| `list-themes` | Tema warna liturgi. |

**Input**

| Tool | Fungsi |
|---|---|
| `save-library-item` | Buat konten bank (lagu, mazmur, ordinarium, doa) dengan bagian berlirik dan/atau bernotasi. Menolak duplikat kode/judul kecuali `overwrite=true` atau `id`. |
| `create-mass` | Buat misa baru (opsional salin template) + item rundown. Tidak pernah menimpa misa lain. |
| `update-mass` | Ubah nama/jadwal/romo/tema/catatan misa. |
| `add-mass-items` | Tambah item rundown di akhir atau setelah item tertentu. |
| `update-mass-item` | Ubah satu item rundown. |
| `fill-song-list` | Daftar lagu petugas: `pembuka 300`, `misa kita 5`, `komuni 425 428`. |
| `import-misa-text` | Potong teks misa lengkap per header; default `dry_run=true` (pratinjau). |

**Sengaja tidak ada tool hapus.** Menghapus misa/lagu/item hanya lewat admin oleh manusia.

## 4. Contoh: lagu dengan not angka

```json
{
  "type": "mazmur",
  "code": "Mzm 92",
  "title": "Sungguh baik menyanyikan syukur kepada-Mu ya Tuhan",
  "sections": [
    {
      "name": "Refren",
      "notation": "not: 1 2 | 3 3 [.3] ([43]) ([43] [46]) | 5 5 [.5] ([43]) ([42]) |\nsyl: Sung- guh | ba- ik me- nya- nyi- kan | syu- kur ke- pa- da- |\nnot: 3 . ([21]) ([[2127,]]) | 1 . . ||\nsyl: Mu _ ya Tu- | han. _ _"
    },
    {
      "name": "Ayat 1",
      "body": "Sungguh baik menyanyikan syukur kepada Tuhan,\ndan menyanyikan mazmur bagi nama-Mu, ya Yang Mahatinggi,\n\nmemberitakan kasih setia-Mu di waktu pagi\ndan kesetiaan-Mu di waktu malam."
    }
  ]
}
```

Sintaks lengkap not angka ada di README (bagian *Sintaks not angka*), di instruksi server MCP, dan di tool `notation-guide`.

**Partitur banyak suara (SATB):** layar hanya menampilkan satu baris melodi, jadi agen diminta mengambil **baris Sopran saja** (baris angka paling atas; baris Umat/Imam yang satu baris diambil langsung) dan melewati Alto, Tenor, Bas, serta intro organ. `check-notation` memperingatkan bila ada beberapa baris `not:` untuk satu baris `syl:`.

## 5. Keamanan data

- Setiap tool input menulis ke database aplikasi. Lakukan **Admin → Planning Misa → Export semua** sebelum sesi input besar.
- Endpoint HTTP hanya aktif bila ada token (Admin → Token MCP atau `LITURGIA_MCP_TOKEN`); jangan bagikan token — bila bocor, buat token baru atau cabut di admin.
- Perubahan rundown oleh agen tampil di `/control` setelah misa dipilih ulang (refresh halaman kontrol).
