<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // URL file upload (preview FileUpload di admin, dll.) dibuat relatif
        // terhadap host yang sedang dibuka — tidak bergantung APP_URL. IP server
        // di LAN sering berganti (DHCP); APP_URL yang basi membuat preview
        // gambar di admin "Memuat" terus karena browser menembak IP lama.
        config(['filesystems.disks.public.url' => '/storage']);
    }
}
