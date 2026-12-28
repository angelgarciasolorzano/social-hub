<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Where a module or a feature submodule keeps its tests. `tests/Pest.php` uses the same wildcards.
 */
const MODULE_TEST_FOLDER_PATTERNS = ['app/Modules/*/Tests', 'app/Modules/*/Modules/*/Tests'];

/**
 * The module folders with at least one test, relative to the project root.
 *
 * @return list<string>
 */
function moduleTestFolders(string $root): array
{
    $testFolders = [];

    foreach (MODULE_TEST_FOLDER_PATTERNS as $pattern) {
        foreach (File::glob($root.'/'.$pattern, GLOB_ONLYDIR) as $folder) {
            foreach (File::allFiles($folder) as $file) {
                if (str_ends_with($file->getFilename(), 'Test.php')) {
                    $testFolders[] = Str::after($folder, $root.'/');

                    break;
                }
            }
        }
    }

    return $testFolders;
}

/**
 * The folders that the suites of `phpunit.xml` declare.
 *
 * @return list<string>
 */
function registeredTestFolders(string $root): array
{
    $configuration = new SimpleXMLElement(File::get($root.'/phpunit.xml'));

    return array_map(
        static fn (SimpleXMLElement $directory): string => mb_trim((string) $directory),
        array_values($configuration->xpath('testsuites/testsuite/directory') ?: []),
    );
}

/**
 * The differences between the test folders of the modules and the suites of `phpunit.xml`.
 *
 * @return list<string>
 */
function testSuiteRegistrationProblems(string $root): array
{
    $registeredFolders = registeredTestFolders($root);
    $problems = [];

    foreach (array_diff(moduleTestFolders($root), $registeredFolders) as $folder) {
        $problems[] = $folder.' has tests but no suite in phpunit.xml';
    }

    foreach ($registeredFolders as $registeredFolder) {
        if (! File::isDirectory($root.'/'.$registeredFolder)) {
            $problems[] = $registeredFolder.' is in phpunit.xml but does not exist';
        }
    }

    return $problems;
}

/**
 * Run the callback with a temporary project that has the given test files and suite folders.
 *
 * @param  list<string>  $testFiles
 * @param  list<string>  $suiteFolders
 * @param  Closure(string): void  $callback
 */
function withTemporaryTestSuites(array $testFiles, array $suiteFolders, Closure $callback): void
{
    $root = storage_path('framework/testing/test-suites-'.Str::random(12));
    $suites = array_map(
        static fn (string $folder): string => '<testsuite name="'.$folder.'"><directory>'.$folder.'</directory></testsuite>',
        $suiteFolders,
    );

    try {
        File::ensureDirectoryExists($root);
        File::put($root.'/phpunit.xml', '<phpunit><testsuites>'.implode('', $suites).'</testsuites></phpunit>');

        foreach ($testFiles as $testFile) {
            File::ensureDirectoryExists(dirname($root.'/'.$testFile));
            File::put($root.'/'.$testFile, '<?php');
        }

        $callback($root);
    } finally {
        File::deleteDirectory($root);
    }
}

it('finds the tests of modules and feature submodules', function (): void {
    expect(moduleTestFolders(base_path()))
        ->toContain('app/Modules/Post/Tests', 'app/Modules/Auth/Modules/Login/Tests');
});

it('has a suite in phpunit.xml for every module with tests', function (): void {
    expect(testSuiteRegistrationProblems(base_path()))
        ->toBeEmpty();
});

it('reports a module with tests that has no suite', function (string $folder): void {
    withTemporaryTestSuites(
        [$folder.'/Crud/ExampleTest.php', 'app/Modules/Registered/Tests/ExampleTest.php'],
        ['app/Modules/Registered/Tests'],
        function (string $root) use ($folder): void {
            expect(testSuiteRegistrationProblems($root))
                ->toBe([$folder.' has tests but no suite in phpunit.xml']);
        },
    );
})->with([
    'module' => 'app/Modules/Example/Tests',
    'feature submodule' => 'app/Modules/Example/Modules/Feature/Tests',
]);

it('reports a suite whose folder does not exist', function (): void {
    withTemporaryTestSuites([], ['app/Modules/Removed/Tests'], function (string $root): void {
        expect(testSuiteRegistrationProblems($root))
            ->toBe(['app/Modules/Removed/Tests is in phpunit.xml but does not exist']);
    });
});

it('ignores a test folder that only has support files', function (): void {
    withTemporaryTestSuites(['app/Modules/Example/Tests/Support/ExampleHelper.php'], [], function (string $root): void {
        expect(testSuiteRegistrationProblems($root))
            ->toBeEmpty();
    });
});
