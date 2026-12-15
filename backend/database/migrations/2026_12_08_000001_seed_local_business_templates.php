<?php

use App\Models\Template;
use Database\Seeders\LocalBusinessTemplatesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new LocalBusinessTemplatesSeeder)->run();
    }

    public function down(): void
    {
        Template::whereIn('slug', LocalBusinessTemplatesSeeder::slugs())->each(function (Template $t) {
            $t->versions()->delete();
            $t->delete();
        });
    }
};
