<?php

namespace Database\Seeders;

use App\Enums\TemplateStatus;
use App\Models\Template;
use App\Models\TemplateCategory;
use App\Models\TemplateVersion;
use Illuminate\Database\Seeder;

/**
 * Templates for everyday local businesses (barber, cleaner, gym, dentist,
 * realtor, restaurant, photographer, bakery). Most app users run businesses
 * like these, and the AI generator picks its starting point from this
 * catalog, so these also give it a closer match than the startup and luxury
 * templates.
 *
 * Each template lives in database/seeders/templates/local-business/*.json as
 * {"template": {...}, "document": {...}}. They are free (not premium) so free
 * users get them too.
 */
class LocalBusinessTemplatesSeeder extends Seeder
{
    public const DIRECTORY = __DIR__ . '/templates/local-business';

    private const CATEGORIES = [
        'business' => ['name' => 'Business', 'icon' => 'briefcase', 'sort_order' => 17],
        'personal' => ['name' => 'Personal', 'icon' => 'user', 'sort_order' => 16],
        'creative' => ['name' => 'Creative', 'icon' => 'palette', 'sort_order' => 18],
    ];

    public function run(): void
    {
        foreach (self::files() as $file) {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $meta = $data['template'];
            $document = $data['document'];

            $categorySlug = $meta['category'];
            $category = TemplateCategory::firstOrCreate(
                ['slug' => $categorySlug],
                self::CATEGORIES[$categorySlug] ?? ['name' => ucfirst($categorySlug), 'icon' => 'layout', 'sort_order' => 20]
            );

            $template = Template::updateOrCreate(
                ['slug' => $meta['slug']],
                [
                    'name' => $meta['name'],
                    'description' => $meta['description'],
                    'industry' => $meta['industry'],
                    'badge' => $meta['badge'],
                    'category_id' => $category->id,
                    'is_featured' => true,
                    'is_public' => true,
                    'is_premium' => false,
                    'status' => TemplateStatus::Published,
                    'preview_images' => [$meta['preview_image']],
                ]
            );

            $typography = $document['site']['theme']['typography'] ?? [];

            TemplateVersion::updateOrCreate(
                ['template_id' => $template->id, 'version' => 1],
                [
                    'document' => $document,
                    'design_tokens' => $document['site']['theme'],
                    'fonts' => array_values(array_unique(array_filter([
                        $typography['headingFamily'] ?? null,
                        $typography['bodyFamily'] ?? null,
                    ]))),
                    'is_active' => true,
                ]
            );
        }
    }

    /**
     * @return array<int, string> slugs of the templates this seeder manages
     */
    public static function slugs(): array
    {
        return array_map(fn (string $f) => basename($f, '.json'), self::files());
    }

    /**
     * @return array<int, string>
     */
    private static function files(): array
    {
        $files = glob(self::DIRECTORY . '/*.json') ?: [];
        sort($files);

        return $files;
    }
}
