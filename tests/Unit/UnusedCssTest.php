<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every class the stylesheets style is still used somewhere: in a Vue page or component, a Blade
 * view, an SVG, or PHP that sends it (badge tones). A class left behind after a screen changed
 * fails here, so dead CSS doesn't pile up. Counted as used:
 *  - the class name appears in the source as a word;
 *  - it is built from a prefix the source builds dynamically (`is-${state}`, `app-modal-${size}`,
 *    "app-avatar-{$size}"), or it is a <Transition name="…"> class;
 *  - it belongs to a library whose markup we style (THIRD_PARTY).
 */
class UnusedCssTest extends TestCase
{
    /** Markup made by libraries, not by us: Choices.js (<SearchSelect>) and flatpickr (<DateInput>). */
    private const THIRD_PARTY = ['/^choices__/', '/^flatpickr/', '/^(dayContainer|numInputWrapper|prevMonthDay|nextMonthDay|cur-year|arrowUp|arrowDown)$/'];

    private const SOURCES = ['resources/js', 'resources/views', 'resources/images', 'app', 'config'];

    public function test_every_styled_class_is_used_somewhere(): void
    {
        $root = dirname(__DIR__, 2);
        $source = collect(iterator_to_array((new Finder)->files()->in(array_map(fn ($dir) => "{$root}/{$dir}", self::SOURCES))->name(['*.vue', '*.js', '*.php', '*.svg'])))
            ->map(fn ($file) => $file->getContents())
            ->implode("\n");
        $words = array_flip(preg_match_all('/[A-Za-z_][\w-]*/', $source, $found) ? $found[0] : []);
        preg_match_all('/([a-z][\w-]*-)(?:\$\{|\{\$|\'\s*\.|"\s*\.)/', $source, $prefixes);   // `x-${…}`, "x-{$…}", 'x-' . …
        preg_match_all('/<Transition[^>]*\bname="([\w-]+)"/', $source, $transitions);

        $unused = collect($this->styledClasses("{$root}/resources/css"))
            ->reject(fn (string $class) => isset($words[$class]))
            ->reject(fn (string $class) => collect($prefixes[1])->contains(fn (string $prefix) => str_starts_with($class, $prefix)))
            ->reject(fn (string $class) => collect($transitions[1])->contains(fn (string $name) => preg_match("/^{$name}-(enter|leave)-(from|to|active)$/", $class)))
            ->reject(fn (string $class) => collect(self::THIRD_PARTY)->contains(fn (string $pattern) => preg_match($pattern, $class)))
            ->values()
            ->all();

        $this->assertSame([], $unused, 'These classes are styled but used nowhere: remove their rules (or the leftover that still needs them).');
    }

    /** @return list<string> class names in the selectors of every stylesheet */
    private function styledClasses(string $dir): array
    {
        $classes = [];
        foreach ((new Finder)->files()->in($dir)->name('*.css') as $file) {
            $css = preg_replace('#/\*.*?\*/#s', '', $file->getContents());
            preg_match_all('/([^{}]+)\{/', $css, $selectors);
            foreach ($selectors[1] as $selector) {
                if (str_starts_with(trim($selector), '@')) {
                    continue;
                }
                preg_match_all('/\.(-?[A-Za-z_][\w-]*)/', $selector, $names);
                array_push($classes, ...$names[1]);
            }
        }

        return array_values(array_unique($classes));
    }
}
