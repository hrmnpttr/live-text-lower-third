<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mass_items', function (Blueprint $table) {
            // Banyak gambar/slide full layar per item (mis. ekspor PPT); tiap gambar = satu langkah next/prev.
            // image_path lama tetap dipakai sebagai slide pertama.
            $table->json('images')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('mass_items', function (Blueprint $table) {
            $table->dropColumn('images');
        });
    }
};
