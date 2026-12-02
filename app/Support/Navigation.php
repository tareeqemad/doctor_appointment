<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The sidebar menu (config/navigation.php) as the current user may see it:
 * only built modules (the route exists), only what their roles allow ('can'),
 * groups that still have a child, and section headings that still have something under them.
 * Labels are in the clinic's words (':People' → 'Clients').
 */
class Navigation
{
    /**
     * @param  'clinic'|'platform'  $area
     * @return list<array<string, mixed>>
     */
    public static function visible(string $area): array
    {
        $items = collect(config("navigation.{$area}"))
            ->filter(fn (array $item) => self::isVisible($item))
            ->map(function (array $item) {
                if (isset($item['children'])) {
                    $item['children'] = array_map(
                        fn (array $child) => ['label' => clinic_words($child['label']), ...array_diff_key($child, ['label' => 0])],
                        array_values(array_filter($item['children'], fn (array $child) => Route::has($child['route']))),
                    );
                }
                foreach (['label', 'category'] as $text) {
                    if (isset($item[$text])) {
                        $item[$text] = clinic_words($item[$text]);
                    }
                }

                return $item;
            })
            ->values();

        return $items
            ->reject(fn (array $item, int $index) => isset($item['category']) && (! isset($items[$index + 1]) || isset($items[$index + 1]['category'])))
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>  $item */
    private static function isVisible(array $item): bool
    {
        if (isset($item['can']) && Gate::denies($item['can'])) {
            return false;
        }

        if (isset($item['children'])) {
            return collect($item['children'])->contains(fn (array $child) => Route::has($child['route']));
        }

        return isset($item['category']) || Route::has($item['route']);
    }
}
