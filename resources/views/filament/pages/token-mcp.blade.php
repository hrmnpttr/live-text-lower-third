<x-filament-panels::page>
    @php
        $box = 'width:100%; box-sizing:border-box; font-family:ui-monospace,Menlo,Consolas,monospace; font-size:13px;'
            .' padding:10px 12px; border-radius:8px; border:1px solid rgba(128,128,128,.35); background:rgba(128,128,128,.08);';
    @endphp

    <div class="space-y-6 max-w-3xl">

        @if ($this->newToken)
            <x-filament::section>
                <x-slot name="heading">Token baru — salin sekarang</x-slot>

                <div class="space-y-3 text-sm leading-relaxed">
                    <p>
                        Token ini <strong>hanya ditampilkan sekali</strong>. Klik kotak di bawah untuk memilih
                        semuanya, salin, lalu tempel ke konfigurasi Hermes. Kalau hilang, buat token baru.
                    </p>
                    <input type="text" readonly value="{{ $this->newToken }}" onclick="this.select()" style="{{ $box }}">
                </div>
            </x-filament::section>
        @endif

        <x-filament::section>
            <x-slot name="heading">Status</x-slot>

            <div class="space-y-2 text-sm leading-relaxed">
                <p>
                    Endpoint MCP HTTP:
                    <strong>{{ $info['enabled'] ? 'aktif' : 'nonaktif' }}</strong>
                    @unless ($info['enabled'])
                        — klik <em>Buat token</em> di kanan atas untuk mengaktifkan.
                    @endunless
                </p>
                <p>
                    Token dari admin:
                    @if ($info['admin_active'])
                        <strong>aktif</strong> — berakhiran <code>…{{ $info['hint'] }}</code>, dibuat {{ $info['created_at'] }}.
                    @else
                        belum ada.
                    @endif
                </p>
                <p class="text-gray-500 dark:text-gray-400">
                    Token dari <code>.env</code> (<code>LITURGIA_MCP_TOKEN</code>):
                    {{ $info['env_active'] ? 'terisi, ikut berlaku' : 'kosong' }}.
                </p>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Menyambungkan Hermes</x-slot>

            <div class="space-y-3 text-sm leading-relaxed">
                <p><strong>Hermes di komputer lain (jaringan lokal)</strong> — server MCP tipe HTTP:</p>
                <pre style="{{ $box }} white-space:pre-wrap;">URL    : {{ $url }}
Header : Authorization: Bearer &lt;token&gt;</pre>
                <p>Contoh konfigurasi (sesuaikan dengan format config Hermes):</p>
                <pre style="{{ $box }} white-space:pre;">mcp_servers:
  liturgia:
    url: "{{ $url }}"
    headers:
      Authorization: "Bearer &lt;token&gt;"</pre>
                <p class="text-gray-500 dark:text-gray-400">
                    Pastikan server dijalankan dengan <code>--host=0.0.0.0</code> agar bisa diakses dari komputer lain.
                    Bila halaman ini dibuka lewat <code>localhost</code>, ganti host di URL dengan IP komputer server.
                </p>

                <p style="margin-top:14px"><strong>Hermes di komputer ini</strong> — stdio, tanpa token:</p>
                <pre style="{{ $box }} white-space:pre-wrap;">php "{{ $artisan }}" mcp:start liturgia</pre>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
