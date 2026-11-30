<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Textarea;
use Illuminate\Support\HtmlString;

/**
 * Tautan "Pratinjau ↗" di kolom not angka: membuka public/liturgia/preview-notasi.html di tab baru
 * yang ikut ter-render setiap kali teks diketik (lihat filament/notation-preview-script).
 */
class NotationPreview
{
    public const HELP = "Baris berpasangan not:/syl:. [43]=garis atas satu suku kata, [4 3]=tiap not bersuku kata, "
        ."[1 [. 1]]=dobel sebagian, 4/=kres, 7\\=mol, 1'/1,=titik oktaf, (x)=lengkung, _=tanpa suku kata.";

    public static function apply(Textarea $field): Textarea
    {
        return $field
            ->extraInputAttributes(['data-nk-source' => '1'])
            ->hint(new HtmlString(
                '<a href="/liturgia/preview-notasi.html" target="lg-nk-preview" data-nk-open'
                .' style="color: var(--primary-600); font-weight: 600; text-decoration: none;">Pratinjau ↗</a>'
            ));
    }
}
