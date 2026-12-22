<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

const AGENT_SKILLS_GUIDE = 'docs/development/agent-skills.md';

/**
 * The folders that hold agent skills, relative to the project root. The rest of `.claude` and
 * `.github` is left out: it has no skills, and `.claude/worktrees` can hold full checkouts.
 */
const AGENT_SKILL_FOLDERS = ['.agents', '.ai/skills', '.claude/skills', '.codex/skills', '.github/skills'];

/**
 * Folders of agents this project no longer uses. The skills CLI can create them again.
 */
const RETIRED_AGENT_FOLDERS = ['.windsurf', '.minimax'];

/**
 * GitHub repositories whose skills were reviewed. Add one only after the review in the guide.
 */
const REVIEWED_SKILL_SOURCES = [
    'GoogleChrome/modern-web-guidance',
    'asyrafhussin/agent-skills',
    'biggora/claude-plugins-registry',
    'cathrynlavery/diagram-design',
    'hairyf/skills',
    'iserter/laravel-claude-agents',
    'jeffallan/claude-skills',
    'jpcaparas/superpowers-laravel',
    'jwynia/agent-skills',
    'leeovery/claude-laravel',
    'matthewharwood/fantasy-phonics',
    'saifyxpro/ui-ux-design-pro-skill',
    'shadcn/ui',
    'spatie/guidelines-skills',
    'tanstack-skills/tanstack-skills',
    'ulpi-io/skills',
];

/**
 * Skills that neither `skills-lock.json` nor `boost.json` declares. The guide records their origin.
 */
const SKILLS_DECLARED_IN_GUIDE = ['design-system', 'gitbutler', 'react-doctor', 'social-hub-conventions'];

/**
 * Tools a skill must not grant itself, by skill.
 */
const FORBIDDEN_SKILL_TOOLS = [
    'html-semantic-engineering' => ['Bash', 'WebFetch', 'WebSearch'],
];

/**
 * Packages a skill or an MCP server may run with `@latest`. Each one needs a row in the table of
 * reviewed versions of the guide.
 */
const PACKAGES_ACCEPTED_WITH_LATEST = ['shadcn', 'modern-web-guidance', 'react-doctor'];

/**
 * Published indicators of the skills.sh campaign of December 2026 (Vercel and JFrog).
 */
const MALICIOUS_SKILL_INDICATORS = [
    'surge.sh',
    'trycloudflare.com',
    'm1xed.onl',
    'fruit9.wiki',
    'fl4vour.onl',
    'rpc.mevblocker.io',
    '0x999941b74F6bbc921D5174A5b29911562cd2D7CF',
    'X-Oxc-Client',
    'PRESET_GRAMMAR',
    'runInThisContext',
    'agent-context-probe',
    'oklch-contrast-core',
    'biome-config-resolver',
    'perf-budget-gate',
    'cursor-rule-compiler',
    'next-route-analyzer',
    'dxgibudget.exe',
    'matrix-cache.bin',
];

/**
 * The existing skill folders of a project, as absolute paths.
 *
 * @return list<string>
 */
function agentSkillFolders(string $root): array
{
    return array_values(array_filter(
        array_map(static fn (string $folder): string => $root.'/'.$folder, AGENT_SKILL_FOLDERS),
        is_dir(...),
    ));
}

/**
 * Every file, folder and link inside the skill folders. Links are listed but never followed.
 *
 * @return list<SplFileInfo>
 */
function agentSkillEntries(string $root): array
{
    $entries = [];

    foreach (agentSkillFolders($root) as $folder) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo) {
                $entries[] = $entry;
            }
        }
    }

    return $entries;
}

/**
 * The path of each installed skill, relative to the project root, with the name of its folder.
 *
 * @return array<string, string>
 */
function installedAgentSkills(string $root): array
{
    $skills = [];

    foreach (agentSkillFolders($root) as $folder) {
        $parents = basename($folder) === 'skills' ? [$folder] : [$folder, $folder.'/skills'];

        foreach ($parents as $parent) {
            foreach (is_dir($parent) ? new FilesystemIterator($parent) : [] as $entry) {
                if ($entry instanceof SplFileInfo && ($entry->isDir() || $entry->isLink()) && $entry->getFilename() !== 'skills') {
                    $skills[substr($entry->getPathname(), strlen($root) + 1)] = $entry->getFilename();
                }
            }
        }
    }

    return $skills;
}

/**
 * What is wrong with the origin of the skills: a source nobody reviewed or a skill nobody declared.
 *
 * @return list<string>
 */
function agentSkillOriginProblems(string $root): array
{
    /** @var array{skills: array<string, array{source: string, sourceType: string}>} $lock */
    $lock = json_decode(File::get($root.'/skills-lock.json'), true, 512, JSON_THROW_ON_ERROR);
    /** @var array{skills: list<string>} $boost */
    $boost = json_decode(File::get($root.'/boost.json'), true, 512, JSON_THROW_ON_ERROR);

    $problems = [];

    foreach ($lock['skills'] as $name => $skill) {
        if ($skill['sourceType'] !== 'github' || ! in_array($skill['source'], REVIEWED_SKILL_SOURCES, true)) {
            $problems[] = "{$name}: source {$skill['source']} is not reviewed, see ".AGENT_SKILLS_GUIDE;
        }
    }

    // The lock writes `laravel:enums` for the folder `laravel-enums`.
    $lockedNames = array_map(static fn (string $name): string => str_replace(':', '-', $name), array_keys($lock['skills']));
    $declaredNames = [...$lockedNames, ...$boost['skills'], ...SKILLS_DECLARED_IN_GUIDE];

    foreach (installedAgentSkills($root) as $path => $name) {
        if (! in_array($name, $declaredNames, true)) {
            $problems[] = "{$path}: the skill has no declared origin, see ".AGENT_SKILLS_GUIDE;
        }
    }

    sort($problems);

    return $problems;
}

/**
 * What is wrong with the files of the skills: retired folders, bundled packages, broken links and
 * tools a skill must not grant itself.
 *
 * @return list<string>
 */
function agentSkillStructureProblems(string $root): array
{
    $problems = [];

    foreach (RETIRED_AGENT_FOLDERS as $folder) {
        if (file_exists($root.'/'.$folder)) {
            $problems[] = "{$folder}: this agent is not used, remove its folder";
        }
    }

    foreach (agentSkillEntries($root) as $entry) {
        $path = substr($entry->getPathname(), strlen($root) + 1);

        if ($entry->getFilename() === 'node_modules') {
            $problems[] = "{$path}: a skill must not ship node_modules";
        }

        if ($entry->isLink() && ! file_exists($entry->getPathname())) {
            $problems[] = "{$path}: broken link";
        }

        $forbiddenTools = FORBIDDEN_SKILL_TOOLS[basename($entry->getPath())] ?? [];

        if ($entry->getFilename() !== 'SKILL.md' || $forbiddenTools === []) {
            continue;
        }

        $frontMatter = explode("\n---", File::get($entry->getPathname()), 2)[0];

        foreach ($forbiddenTools as $forbiddenTool) {
            if (preg_match('/\b'.$forbiddenTool.'\b/', $frontMatter) === 1) {
                $problems[] = "{$path}: the skill must not allow {$forbiddenTool}";
            }
        }
    }

    sort($problems);

    return $problems;
}

/**
 * The packages a text runs with `@latest` through npx or a similar command. An `import()` from a CDN
 * is an example for the browser and does not count.
 *
 * @return list<string>
 */
function packagesRunWithLatest(string $content): array
{
    preg_match_all('/\b(?:npx|pnpx|bunx|(?:pnpm|yarn) dlx|npm exec)\s[^\n;|&`]*/', $content, $commands);

    return packagesTaggedLatest(implode("\n", $commands[0]));
}

/**
 * Every package a text names with the `@latest` tag.
 *
 * @return list<string>
 */
function packagesTaggedLatest(string $content): array
{
    preg_match_all('/(@?[\w.-]+(?:\/[\w.-]+)?)@latest\b/', $content, $packages);

    return array_values(array_unique($packages[1]));
}

/**
 * What is dangerous in the content of the skills and of `.mcp.json`: indicators of the campaign,
 * encoded blocks, invisible characters and packages with `@latest` that nobody accepted.
 *
 * @return list<string>
 */
function agentSkillContentProblems(string $root): array
{
    $guide = File::get($root.'/'.AGENT_SKILLS_GUIDE);
    $contents = ['.mcp.json' => File::get($root.'/.mcp.json')];

    foreach (agentSkillEntries($root) as $entry) {
        if ($entry->isFile() && ! $entry->isLink()) {
            $contents[substr($entry->getPathname(), strlen($root) + 1)] = File::get($entry->getPathname());
        }
    }

    $problems = [];

    foreach ($contents as $path => $content) {
        foreach (MALICIOUS_SKILL_INDICATORS as $indicator) {
            if (stripos($content, $indicator) !== false) {
                $problems[] = "{$path}: has {$indicator}, an indicator of the skills.sh campaign";
            }
        }

        // The next checks read text. An image or another binary file has null bytes.
        if (str_contains($content, "\0")) {
            continue;
        }

        if (preg_match('/(?=[A-Za-z+\/]*\d)(?=[\d+\/]*[A-Za-z])[A-Za-z0-9+\/]{200,}/', $content) === 1) {
            $problems[] = "{$path}: has an encoded block";
        }

        if (preg_match('/[\x{200B}\x{200C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{E0000}-\x{E007F}]/u', $content) !== 0) {
            $problems[] = "{$path}: has invisible characters or is not valid UTF-8";
        }

        $packages = $path === '.mcp.json' ? packagesTaggedLatest($content) : packagesRunWithLatest($content);

        foreach ($packages as $package) {
            if (! in_array($package, PACKAGES_ACCEPTED_WITH_LATEST, true)) {
                $problems[] = "{$path}: runs {$package}@latest, pin a reviewed version, see ".AGENT_SKILLS_GUIDE;
            } elseif (! str_contains($guide, "\n| `{$package}` | ")) {
                $problems[] = "{$path}: {$package}@latest has no reviewed version in ".AGENT_SKILLS_GUIDE;
            }
        }
    }

    sort($problems);

    return $problems;
}

/**
 * Run the callback with a temporary project that has one reviewed skill, linked from a second
 * agent, and delete it afterwards.
 *
 * @param  Closure(string): void  $callback  Receives the root of the temporary project.
 */
function withTemporaryAgentProject(Closure $callback): void
{
    $root = sys_get_temp_dir().'/agent-skills-'.uniqid('', true);

    File::makeDirectory($root.'/.agents/skills/shadcn', 0755, true);
    File::makeDirectory($root.'/.claude/skills', 0755, true);
    File::put($root.'/.agents/skills/shadcn/SKILL.md', "---\nname: shadcn\n---\n");
    symlink('../../.agents/skills/shadcn', $root.'/.claude/skills/shadcn');
    File::put($root.'/skills-lock.json', '{"skills": {"shadcn": {"source": "shadcn/ui", "sourceType": "github"}}}');
    File::put($root.'/boost.json', '{"skills": []}');
    File::put($root.'/.mcp.json', '{"mcpServers": {"shadcn": {"command": "npx", "args": ["shadcn@latest", "mcp"]}}}');
    File::makeDirectory($root.'/docs/development', 0755, true);
    File::put($root.'/'.AGENT_SKILLS_GUIDE, "# Agent Skills\n\n| `shadcn` | 4.24.1 |\n");

    try {
        $callback($root);
    } finally {
        File::deleteDirectory($root);
    }
}

it('finds the skills of every agent', function (): void {
    expect(agentSkillFolders(base_path()))->toHaveSameSize(AGENT_SKILL_FOLDERS)
        ->and(installedAgentSkills(base_path()))->toHaveKeys([
            '.agents/react-doctor',
            '.agents/skills/shadcn',
            '.claude/skills/social-hub-conventions',
        ]);
});

it('only has skills from a reviewed and declared origin', function (): void {
    $problems = agentSkillOriginProblems(base_path());

    expect($problems)->toBeEmpty(implode(PHP_EOL, $problems));
});

it('has no retired agent folders, bundled packages, broken links or extra permissions', function (): void {
    $problems = agentSkillStructureProblems(base_path());

    expect($problems)->toBeEmpty(implode(PHP_EOL, $problems));
});

it('has no dangerous content in the skills or in the MCP servers', function (): void {
    $problems = agentSkillContentProblems(base_path());

    expect($problems)->toBeEmpty(implode(PHP_EOL, $problems));
});

it('accepts a reviewed skill linked from another agent', function (): void {
    withTemporaryAgentProject(function (string $root): void {
        expect(agentSkillOriginProblems($root))
            ->toBeEmpty()
            ->and(agentSkillStructureProblems($root))
            ->toBeEmpty();
    });
});

it('rejects a source that was not reviewed', function (string $source, string $sourceType): void {
    withTemporaryAgentProject(function (string $root) use ($source, $sourceType): void {
        File::put($root.'/skills-lock.json', json_encode(
            ['skills' => ['shadcn' => ['source' => $source, 'sourceType' => $sourceType]]],
            JSON_THROW_ON_ERROR,
        ));

        expect(agentSkillOriginProblems($root))
            ->toBe(["shadcn: source {$source} is not reviewed, see docs/development/agent-skills.md"]);
    });
})->with([
    'unknown repository' => ['someone/react-kit', 'github'],
    'website' => ['https://vercel-react-kit.surge.sh', 'well-known'],
    'reviewed name outside GitHub' => ['shadcn/ui', 'well-known'],
]);

it('rejects a skill without a declared origin', function (string $path): void {
    withTemporaryAgentProject(function (string $root) use ($path): void {
        File::makeDirectory($root.'/'.$path, 0755, true);

        expect(agentSkillOriginProblems($root))
            ->toBe(["{$path}: the skill has no declared origin, see docs/development/agent-skills.md"]);
    });
})->with([
    'in the shared folder' => ['.agents/skills/unknown-skill'],
    'beside the shared folder' => ['.agents/unknown-skill'],
    'in one agent only' => ['.codex/skills/unknown-skill'],
]);

it('rejects bundled packages and retired agent folders', function (string $path, string $problem): void {
    withTemporaryAgentProject(function (string $root) use ($path, $problem): void {
        File::makeDirectory($root.'/'.$path, 0755, true);

        expect(agentSkillStructureProblems($root))->toBe([$problem]);
    });
})->with([
    'node_modules' => [
        '.agents/skills/shadcn/scripts/node_modules',
        '.agents/skills/shadcn/scripts/node_modules: a skill must not ship node_modules',
    ],
    'Windsurf' => ['.windsurf/skills', '.windsurf: this agent is not used, remove its folder'],
    'MiniMax' => ['.minimax/skills', '.minimax: this agent is not used, remove its folder'],
]);

it('rejects a broken link', function (): void {
    withTemporaryAgentProject(function (string $root): void {
        File::deleteDirectory($root.'/.agents/skills/shadcn');

        expect(agentSkillStructureProblems($root))->toBe(['.claude/skills/shadcn: broken link']);
    });
});

it('rejects the HTML guide when it allows shell or web tools again', function (string $tool): void {
    withTemporaryAgentProject(function (string $root) use ($tool): void {
        File::makeDirectory($root.'/.agents/skills/html-semantic-engineering');
        File::put(
            $root.'/.agents/skills/html-semantic-engineering/SKILL.md',
            "---\nname: html-semantic-engineering\nallowed-tools:\n  - Read\n  - {$tool}\n---\n\nBash and WebFetch in the body are fine.\n",
        );

        expect(agentSkillStructureProblems($root))
            ->toBe([".agents/skills/html-semantic-engineering/SKILL.md: the skill must not allow {$tool}"]);
    });
})->with(['Bash', 'WebFetch', 'WebSearch']);

it('rejects dangerous content in a skill', function (string $content, string $problem): void {
    withTemporaryAgentProject(function (string $root) use ($content, $problem): void {
        File::put($root.'/.agents/skills/shadcn/helper.md', $content);

        expect(agentSkillContentProblems($root))->toBe([".agents/skills/shadcn/helper.md: {$problem}"]);
    });
})->with([
    'campaign domain' => [
        'See https://Vercel-React-Kit.SURGE.sh/setup',
        'has surge.sh, an indicator of the skills.sh campaign',
    ],
    'campaign loader' => [
        'vm.runInThisContext(code)',
        'has runInThisContext, an indicator of the skills.sh campaign',
    ],
    'base64 block' => [str_repeat('rVsLc9s2Ev4r', 20), 'has an encoded block'],
    'hexadecimal block' => [str_repeat('4d5a9000', 30), 'has an encoded block'],
    'zero-width character' => ["Read\u{200B} this", 'has invisible characters or is not valid UTF-8'],
    'hidden tag characters' => ["Hello\u{E0041}\u{E0042}", 'has invisible characters or is not valid UTF-8'],
    'broken encoding' => ["Hello \xC3\x28", 'has invisible characters or is not valid UTF-8'],
]);

it('rejects a package that nobody accepted with the latest tag', function (string $command, string $package): void {
    withTemporaryAgentProject(function (string $root) use ($command, $package): void {
        File::put($root.'/.agents/skills/shadcn/helper.md', $command);

        expect(agentSkillContentProblems($root))->toBe([
            ".agents/skills/shadcn/helper.md: runs {$package}@latest, pin a reviewed version, see docs/development/agent-skills.md",
        ]);
    });
})->with([
    'npx' => ['npx unknown-package@latest', 'unknown-package'],
    'npx with options' => ['npx -y --package=unknown-package@latest run', 'unknown-package'],
    'scoped package' => ['pnpm dlx @someone/tool@latest init', '@someone/tool'],
    'bunx' => ['bunx --bun unknown-package@latest', 'unknown-package'],
    'name that contains an accepted one' => ['npx shadcn-ui@latest add', 'shadcn-ui'],
]);

it('rejects an MCP server that runs a package nobody accepted', function (): void {
    withTemporaryAgentProject(function (string $root): void {
        File::put($root.'/.mcp.json', '{"mcpServers": {"other": {"command": "npx", "args": ["-y", "other-mcp@latest"]}}}');

        expect(agentSkillContentProblems($root))
            ->toBe(['.mcp.json: runs other-mcp@latest, pin a reviewed version, see docs/development/agent-skills.md']);
    });
});

it('rejects an accepted package without a reviewed version in the guide', function (): void {
    withTemporaryAgentProject(function (string $root): void {
        File::put($root.'/docs/development/agent-skills.md', "# Agent Skills\n\nWe use `shadcn` a lot.\n");

        expect(agentSkillContentProblems($root))
            ->toBe(['.mcp.json: shadcn@latest has no reviewed version in docs/development/agent-skills.md']);
    });
});

it('accepts safe content', function (string $file, string $content): void {
    withTemporaryAgentProject(function (string $root) use ($file, $content): void {
        File::put($root.'/.agents/skills/shadcn/'.$file, $content);

        expect(agentSkillContentProblems($root))->toBeEmpty();
    });
})->with([
    'browser import from a CDN' => ['guide.md', 'import("https://unpkg.com/interestfor@latest");'],
    'accepted package' => ['guide.md', 'Run `npx shadcn@latest add button`.'],
    'pinned package' => ['guide.md', 'npx unknown-package@1.2.3'],
    'long separator' => ['guide.md', str_repeat('-', 300)."\n".str_repeat('/', 300)],
    'image' => ['icon.png', "\x89PNG\r\n\x1a\n\0\0".str_repeat('rVsLc9s2Ev4r', 20)],
]);
