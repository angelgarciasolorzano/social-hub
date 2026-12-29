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
 * The browser test folders that `composer test` would read, or that no suite runs. Reading one is enough to need
 * Node: the browser plugin of Pest starts Playwright even when the tests are filtered out later.
 *
 * @return list<string>
 */
function browserSuiteProblems(string $root): array
{
    $configuration = new SimpleXMLElement(File::get($root.'/phpunit.xml'));
    $browserSuiteFolders = array_merge(...array_map(
        static fn (SimpleXMLElement $directory): array => File::glob($root.'/'.mb_trim((string) $directory), GLOB_ONLYDIR),
        array_values($configuration->xpath('testsuites/testsuite[@name="Browser"]/directory') ?: []),
    ));
    $problems = [];

    foreach (moduleTestFolders($root) as $testFolder) {
        $browserFolder = $testFolder.'/Browser';

        if (! File::isDirectory($root.'/'.$browserFolder)) {
            continue;
        }

        $moduleSuites = $configuration->xpath('testsuites/testsuite[directory[normalize-space()="'.$testFolder.'"]]') ?: [];
        $suitesWithoutBrowser = $configuration->xpath('testsuites/testsuite[directory[normalize-space()="'.$testFolder.'"]][exclude[normalize-space()="'.$browserFolder.'"]]') ?: [];

        if ($moduleSuites === [] || count($suitesWithoutBrowser) < count($moduleSuites)) {
            $problems[] = $browserFolder.' needs <exclude>'.$browserFolder.'</exclude> in the suite of its module in phpunit.xml';
        }

        if (! in_array($root.'/'.$browserFolder, $browserSuiteFolders, true)) {
            $problems[] = $browserFolder.' is not in the Browser suite of phpunit.xml';
        }
    }

    return $problems;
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
        if (File::glob($root.'/'.$registeredFolder, GLOB_ONLYDIR) === []) {
            $problems[] = $registeredFolder.' is in phpunit.xml but does not exist';
        }
    }

    return [...$problems, ...browserSuiteProblems($root)];
}

/**
 * Run the callback with a temporary project that has the given test files and suite folders. A suite excludes its
 * browser tests when its folder is also in `$foldersWithoutBrowser`.
 *
 * @param  list<string>  $testFiles
 * @param  list<string>  $suiteFolders
 * @param  Closure(string): void  $callback
 * @param  list<string>  $browserSuiteFolders
 * @param  list<string>  $foldersWithoutBrowser
 */
function withTemporaryTestSuites(
    array $testFiles,
    array $suiteFolders,
    Closure $callback,
    array $browserSuiteFolders = [],
    array $foldersWithoutBrowser = [],
): void {
    $root = storage_path('framework/testing/test-suites-'.Str::random(12));
    $suites = array_map(
        static fn (string $folder): string => '<testsuite name="'.$folder.'"><directory>'.$folder.'</directory>'
            .(in_array($folder, $foldersWithoutBrowser, true) ? '<exclude>'.$folder.'/Browser</exclude>' : '')
            .'</testsuite>',
        $suiteFolders,
    );

    foreach ($browserSuiteFolders as $browserSuiteFolder) {
        $suites[] = '<testsuite name="Browser"><directory>'.$browserSuiteFolder.'</directory></testsuite>';
    }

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
    $problems = testSuiteRegistrationProblems(base_path());

    expect($problems)
        ->toBeEmpty(implode(PHP_EOL, $problems));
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

it('accepts browser tests that are only in the Browser suite', function (string $folder, string $pattern): void {
    withTemporaryTestSuites(
        [$folder.'/Browser/ExampleBrowserTest.php'],
        [$folder],
        function (string $root): void {
            expect(testSuiteRegistrationProblems($root))
                ->toBeEmpty();
        },
        browserSuiteFolders: [$pattern],
        foldersWithoutBrowser: [$folder],
    );
})->with([
    'module' => ['app/Modules/Example/Tests', 'app/Modules/*/Tests/Browser'],
    'feature submodule' => ['app/Modules/Example/Modules/Feature/Tests', 'app/Modules/*/Modules/*/Tests/Browser'],
]);

it('reports browser tests that the suite of their module does not exclude', function (string $folder, string $pattern): void {
    withTemporaryTestSuites(
        [$folder.'/Browser/ExampleBrowserTest.php'],
        [$folder],
        function (string $root) use ($folder): void {
            expect(testSuiteRegistrationProblems($root))
                ->toBe([$folder.'/Browser needs <exclude>'.$folder.'/Browser</exclude> in the suite of its module in phpunit.xml']);
        },
        browserSuiteFolders: [$pattern],
    );
})->with([
    'module' => ['app/Modules/Example/Tests', 'app/Modules/*/Tests/Browser'],
    'feature submodule' => ['app/Modules/Example/Modules/Feature/Tests', 'app/Modules/*/Modules/*/Tests/Browser'],
]);

it('reports browser tests that only the suite of another module excludes', function (): void {
    withTemporaryTestSuites(
        ['app/Modules/Example/Tests/Browser/ExampleBrowserTest.php', 'app/Modules/Other/Tests/OtherTest.php'],
        ['app/Modules/Example/Tests', 'app/Modules/Other/Tests'],
        function (string $root): void {
            $otherSuite = '<directory>app/Modules/Other/Tests</directory>';
            File::replaceInFile($otherSuite, $otherSuite.'<exclude>app/Modules/Example/Tests/Browser</exclude>', $root.'/phpunit.xml');

            expect(testSuiteRegistrationProblems($root))
                ->toBe(['app/Modules/Example/Tests/Browser needs <exclude>app/Modules/Example/Tests/Browser</exclude> in the suite of its module in phpunit.xml']);
        },
        browserSuiteFolders: ['app/Modules/*/Tests/Browser'],
    );
});

it('reports browser tests that no suite runs', function (): void {
    withTemporaryTestSuites(
        ['app/Modules/Example/Tests/Browser/ExampleBrowserTest.php'],
        ['app/Modules/Example/Tests'],
        function (string $root): void {
            expect(testSuiteRegistrationProblems($root))
                ->toBe(['app/Modules/Example/Tests/Browser is not in the Browser suite of phpunit.xml']);
        },
        foldersWithoutBrowser: ['app/Modules/Example/Tests'],
    );
});

it('reports a suite whose wildcard matches no folder', function (): void {
    withTemporaryTestSuites(
        [],
        [],
        function (string $root): void {
            expect(testSuiteRegistrationProblems($root))
                ->toBe(['app/Modules/*/Tests/Browser is in phpunit.xml but does not exist']);
        },
        browserSuiteFolders: ['app/Modules/*/Tests/Browser'],
    );
});
