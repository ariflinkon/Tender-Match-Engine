<?php

namespace Database\Seeders;

use App\Modules\Admin\Models\ContentPage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** First drafts of the public pages, from database/content. A page someone has edited is never overwritten. */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (glob(database_path('content/*.md')) as $file) {
            [$title, $body] = explode("\n", file_get_contents($file), 2);
            ContentPage::query()->firstOrCreate(['slug' => basename($file, '.md')], ['title' => Str::after($title, '# '), 'body' => trim($body)]);
        }
    }
}
