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
