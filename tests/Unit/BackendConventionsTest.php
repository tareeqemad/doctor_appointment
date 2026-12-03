<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * How PHP talks to the database (docs/DATABASE.md §3, Packages), checked in the source so new code
 * can't quietly go around the packages. DatabaseDesignRulesTest checks the schema side.
 */
class BackendConventionsTest extends TestCase
{
    /** The PHP side of the packages: wrapper classes (*Pkg) and the migration helpers that attach them. */
    private const PACKAGE_FOLDER = 'Support/Database/';

    public function test_only_core_pkg_tells_the_database_who_is_acting_and_for_which_clinic(): void
    {
        $this->assertSame(
            [],
            $this->appFilesMatching('/\b(set_config|current_setting)\s*\(/', except: ['Support/Database/CorePkg.php']),
            'Use CorePkg::enterOrganization() and CorePkg::actAs(); the database reads them with core_pkg.current_organization_id() and current_user_id().',
        );
    }

    public function test_package_functions_are_called_through_their_wrapper_class(): void
    {
        $this->assertSame(
            [],
            $this->appFilesMatching('/\b[a-z]+_pkg\.[a-z_]+\s*\(/', exceptFolder: self::PACKAGE_FOLDER),
            'Call a package function through its wrapper (CorePkg::lookupName(), …); add a method there for a new one.',
        );
    }

    public function test_the_database_stamps_who_created_and_changed_a_row(): void
    {
        $this->assertSame(
            [],
            $this->appFilesMatching("/'(created|updated)_by_user_id'\s*=>/"),
            'core_pkg.set_authors fills created_by_user_id / updated_by_user_id (Stamps::on); don\'t pass them.',
        );
    }

    public function test_the_code_never_decides_by_which_clinic_or_specialty_it_is(): void
    {
        $this->assertSame(
            [],
            $this->appFilesMatching("/(organization_id|tenant_id\(\))\s*[!=]==?\s*\d|'(behavioral_health|primary_care|pediatrics|ophthalmology|cardiology|dermatology)'/", except: ['Actions/Settings/InstallDefaultConstants.php']),
            // InstallDefaultConstants: the disciplines lookup list shares some words, not a decision
            'Ask clinic_has(Feature::…): what a clinic gets is data (its plan, specialties and exceptions), never an id or a specialty in the code.',
        );
    }

    public function test_a_migration_describes_a_column_in_the_database_not_in_a_php_comment(): void
    {
        $files = (new Finder)->files()->in(dirname(__DIR__, 2).'/database/migrations')->name('*.php');

        $withTrailingComments = collect(iterator_to_array($files))
            ->filter(fn ($file) => preg_match('~^[ \t]*\$table->.*;[ \t]*//~m', $file->getContents()))
            ->map(fn ($file) => $file->getFilename())->sort()->values()->all();

        $this->assertSame([], $withTrailingComments, 'Say what a column holds with ->comment(\'...\') (before ->constrained()), so the database explains itself.');
    }

    /**
     * Source is UTF-8 without a byte-order mark: a file written through a Windows code page turns "·" into "Â·"
     * and "→" into "â†’" on every screen, and a BOM before <?php breaks PHP.
     */
    public function test_source_files_are_clean_utf8(): void
    {
        $root = dirname(__DIR__, 2);
        $files = (new Finder)->files()->in(["{$root}/app", "{$root}/resources/js", "{$root}/resources/views", "{$root}/resources/css", "{$root}/routes", "{$root}/database", "{$root}/config"])->name(['*.php', '*.vue', '*.js', '*.css']);

        // UTF-8 read as Windows-1252: Â before a Latin-1 sign, â€ / â† / â‚ before punctuation and arrows
        $garbled = collect(iterator_to_array($files))
            ->filter(fn ($file) => str_starts_with($file->getContents(), "\u{FEFF}") || ! mb_check_encoding($file->getContents(), 'UTF-8')
                || preg_match('/\x{00C2}[\x{00A0}-\x{00BF}]|\x{00E2}[\x{20AC}\x{2020}\x{201A}]/u', $file->getContents()))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->sort()->values()->all();

        $this->assertSame([], $garbled, 'Write source files as UTF-8 without a BOM (PowerShell: not Set-Content; use the editor, sed or python).');
    }

    /**
     * App files (relative to app/, forward slashes) with a code line matching the pattern; comment lines are skipped.
     *
     * @param  list<string>  $except
     * @return list<string>
     */
    private function appFilesMatching(string $pattern, array $except = [], ?string $exceptFolder = null): array
    {
        $files = (new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php');

        return collect(iterator_to_array($files))
            ->map(fn ($file) => ['path' => str_replace('\\', '/', $file->getRelativePathname()), 'source' => $file->getContents()])
            ->reject(fn (array $file) => in_array($file['path'], $except, true) || ($exceptFolder !== null && str_starts_with($file['path'], $exceptFolder)))
            ->filter(fn (array $file) => collect(explode("\n", $file['source']))
                ->reject(fn (string $line) => preg_match('~^\s*(\*|/\*|//)~', $line))
                ->contains(fn (string $line) => preg_match($pattern, $line)))
            ->pluck('path')->sort()->values()->all();
    }
}
