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

    public function test_action_buttons_come_from_the_action_button_component(): void
    {
        // The sign-in pages have their own look (login-* classes); everything else uses <ActionButton>.
        $handMade = array_filter(
            $this->filesContaining('/class="btn\b/'),
            fn (string $file) => ! str_starts_with($file, 'components/auth/') && ! str_starts_with($file, 'pages/auth/')
                && $file !== 'components/ActionButton.vue' && $file !== 'components/charts/ColumnChart.vue',
        );

        $this->assertSame([], array_values($handMade), 'Use <ActionButton action="…"> so the same action has the same colour everywhere.');
    }

    public function test_card_and_modal_headers_have_no_description(): void
    {
        $this->assertSame([], $this->filesContaining('/<(Card|Modal)\b[^>]*\bsubtitle=/s'), 'Card and modal headers carry only the title (and actions).');
    }

    /** SettingsLayout is AppPage with the Settings menu around it; PortalShell is GuestShell with the client portal's bar. */
    public function test_every_page_starts_with_app_page_or_the_guest_shell(): void
    {
        $pages = (new Finder)->files()->in(dirname(__DIR__, 2).'/resources/js/pages')->name('*.vue');

        $without = collect(iterator_to_array($pages))
            ->reject(fn ($file) => preg_match('/<(AppPage|GuestShell|SettingsLayout|PortalShell)\b/', $file->getContents()))
            ->map(fn ($file) => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $without);
    }

    /** Breadcrumb, then cards: the page has no header or buttons of its own; a button sits in the header of the card it acts on. */
    public function test_a_page_is_its_breadcrumb_then_cards_with_their_buttons_in_the_card_header(): void
    {
        $appPage = file_get_contents(dirname(__DIR__, 2).'/resources/js/components/AppPage.vue');
        $this->assertDoesNotMatchRegularExpression('/<slot name="actions"|class="page-head\b/', $appPage, 'AppPage draws only the breadcrumb bar.');

        $pages = (new Finder)->files()->in(dirname(__DIR__, 2).'/resources/js/pages')->name('*.vue');

        $withoutCards = collect(iterator_to_array($pages))
            ->filter(fn ($file) => preg_match('/<AppPage\b|<SettingsLayout\b(?:[^>"]|"[^"]*")*\s(bare|home)\b/', $file->getContents()))
            ->reject(fn ($file) => preg_match('/<Card\b/', $file->getContents()))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->values()
            ->all();

        $this->assertSame([], $withoutCards, 'Put the page in <Card title> (a SettingsLayout page that is not bare gets one).');
        $this->assertSame([], $this->filesContaining('/<AppPage\b[^>]*\btrail\b/s'), 'There is one page layout: drop trail.');
        // AppPage has no #actions: a button put there never shows
        $this->assertSame([], $this->filesContaining('/<AppPage\b(?:[^>"]|"[^"]*")*>\s*<template\b[^>]*#actions/s'), 'Put the buttons in the card header: <Card title> <template #actions>.');
    }

    /**
     * A clinic's addresses for its people start with its own word (/clients or /patients, UseClinicPeopleWord):
     * made by peoplePath() in the browser and route('patients.…') on the server, never written out.
     */
    public function test_people_addresses_are_made_never_written_out(): void
    {
        $root = dirname(__DIR__, 2);
        $files = (new Finder)->files()->in(["{$root}/resources/js", "{$root}/resources/views", "{$root}/app"])->name(['*.vue', '*.js', '*.php']);

        $written = collect(iterator_to_array($files))
            ->filter(fn ($file) => preg_match('#[\'"`]/(patients|clients|client-groups)\b#', $file->getContents()))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->values()
            ->all();

        $this->assertSame([], $written, "Use peoplePath('/…') (useWords) or route('patients.…'), not a written-out /patients or /clients.");
    }

    /** @return list<string> Vue files under resources/js whose source matches the pattern, with forward slashes on every OS */
    private function filesContaining(string $pattern): array
    {
        $files = (new Finder)->files()->in(dirname(__DIR__, 2).'/resources/js')->name('*.vue');

        return collect(iterator_to_array($files))
            ->filter(fn ($file) => preg_match($pattern, $file->getContents()))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->values()
            ->all();
    }
}
