<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Front-end rules from docs/CONVENTIONS.md that can be checked mechanically,
 * so a page that breaks one fails here instead of in review.
 */
class FrontendConventionsTest extends TestCase
{
    public function test_dates_use_the_date_input_component_not_the_browser_date_field(): void
    {
        $this->assertSame([], $this->filesContaining('/type="(date|datetime-local)"/'), 'Use <DateInput> (flatpickr) for dates.');
    }

    public function test_every_page_starts_with_app_page_or_the_guest_shell(): void
    {
        $pages = (new Finder)->files()->in(dirname(__DIR__, 2).'/resources/js/pages')->name('*.vue');

        $without = collect(iterator_to_array($pages))
            ->reject(fn ($file) => preg_match('/<(AppPage|GuestShell)\b/', $file->getContents()))
            ->map(fn ($file) => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $without);
    }

    /** @return list<string> Vue files under resources/js whose source matches the pattern */
    private function filesContaining(string $pattern): array
    {
        $files = (new Finder)->files()->in(dirname(__DIR__, 2).'/resources/js')->name('*.vue');

        return collect(iterator_to_array($files))
            ->filter(fn ($file) => preg_match($pattern, $file->getContents()))
            ->map(fn ($file) => $file->getRelativePathname())
            ->values()
            ->all();
    }
}
