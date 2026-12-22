# Agent Skills

How to review an agent skill before you install it, update it or use one that runs `@latest`. These rules apply to people and to AI agents.

> ⚠️ **Keeping this document current**: when you add, update or remove a skill, or review a new version of a package that runs with `@latest`, update this document in the same PR/commit.

## Why this matters

A skill is a set of instructions that an agent follows with your permissions, and it can ship scripts. In December 2026 about 10,000 malicious skills were listed on skills.sh. They copied the names of popular skills, inflated their install counts, and told the agent to run a script that stole passwords, cookies and wallets.

- [Vercel security bulletin](https://vercel.com/kb/bulletin/security-bulletin-malicious-agent-skills-listed-on-skills-sh)
- [JFrog research](https://research.jfrog.com/post/leaderboardcoup-skills-sh-campaign-windows-infostealer/)

## 1. Before you install or update a skill

1. **Check the exact `owner/repo`.** Open the repository and confirm that it belongs to the author you expect. The skill name, its ranking and its install count prove nothing.
2. **Do not install from loose websites**, such as `*.surge.sh`. Use a GitHub repository that you can read.
3. **Read `SKILL.md` and every script before you install.** For an update, read the diff.
4. **Reject the skill** if it has any of these:
   - a `node_modules` folder
   - encoded or minified code, or hidden characters
   - an instruction to run a script on install or before anything else
   - more permissions in `allowed-tools` than its purpose needs
5. **Install without `-y`**, and select only the agents this project uses. The skills CLI remembers earlier selections and can create `.windsurf/` and `.minimax/` again; both were removed on purpose.
6. **Review the skill files and `skills-lock.json` in the PR**, like any other code.

An agent must not install or update a skill unless the user asked for it.

## 2. Before you use a skill that runs `@latest`

`@latest` downloads and runs whatever version is published at that moment. Before **each use** of a skill or command that runs a package with `@latest`, check that the package is not compromised:

1. Query the published version without running it:

   ```bash
   npm view <package>@latest version repository.url maintainers scripts dist.integrity
   ```

2. Compare the result with the [reviewed versions](#reviewed-versions).
3. **Same version, repository, maintainers and integrity:** use it.
4. **New version:** do not run it yet. Then:
   - check its publication date with `npm view <package> time`; be careful with a version that is only hours old
   - search for security advisories about the package
   - confirm that it has no `preinstall`, `install` or `postinstall` script
   - read what changed in its repository
   - if everything is correct, update the table and use it
5. **Something does not match, or you cannot check it** (for example, there is no network): do not run `@latest`. Tell the user, and use the last reviewed version instead, for example `npx shadcn@4.24.1`.

Two cases need special care:

- **The `shadcn` skill** runs `npx shadcn@latest info` as soon as it loads. Check the package **before** you load the skill.
- **The `shadcn` MCP server** in `.mcp.json` starts with the session, before anyone can check it. Review it when you update the table.

### Reviewed versions

| Package | Version | Published | Reviewed | Repository | Maintainers on npm |
| --- | --- | --- | --- | --- | --- |
| `shadcn` | 4.24.1 | 2026-12-04 | 2026-12-22 | `shadcn-ui/ui` | `shadcn`, `npm_bot_shadcn` |
| `modern-web-guidance` | 1.0.5 | 2026-12-14 | 2026-12-22 | `GoogleChrome/modern-web-guidance-src` | `paulirish`, `rviscomi`, `hoten` |
| `react-doctor` | 0.9.23 | 2026-11-13 | 2026-12-22 | `millionco/react-doctor` | `abai` |
| `@tanstack/intent` | 0.5.7 | 2026-12-04 | 2026-12-22 | `TanStack/intent` | `tannerlinsley`, `alemtuzlak`, `kevinvandy` |

Integrity of each reviewed version:

```text
shadcn@4.24.1 sha512-5IRU24q2tnvgbdSq8ETiubSkOUci+HmcnRSWrOa1e1pXeiFdSbYbHNMF6/6/lgJeX6EK5matRuWUSv2LwqIFcA==
modern-web-guidance@1.0.5 sha512-/v3qjzCq5qJJT2WfILhMpBGwmkcYTYPW7RiXvdasHzjaAOZyhzdy7aVUb3/PxL43AcT8VJEIDnG1WE6YSyxqfQ==
react-doctor@0.9.23 sha512-mKFbd0fYaiR8CS5PHyydJ//Bcs+TmdYhLVoiArdIvGNsUsG576GstUP69c7KFNMJheheZz7z2ww0byrmkizQLA==
@tanstack/intent@0.5.7 sha512-d20Ra+ejIe7VH4hYmxtPKpsODHVi96102spYwf87zVA5VxfVj9tFMik4EN6e5IJQNaQyLHRo+LBNxQa4BYt2Mw==
```

The review covered the npm metadata, the install scripts (none), the build provenance (present in all four), the OSV advisories (none) and the published indicators of the skills.sh campaign (none). It was not a line-by-line audit of the code, and it does not cover the packages' own dependencies.

`react-doctor` and `modern-web-guidance` include telemetry. To run `react-doctor` without it, add `--no-telemetry`.

At the end of an interactive scan, `react-doctor` offers to hand the problems to a coding agent. **Do not accept:** it starts Claude Code with `--dangerously-skip-permissions`, Codex with `--yolo` or Cursor with `--force`, so the agent works without asking for permission. Read the report and fix the problems in your normal session.

### Why these skills keep `@latest`

`shadcn`, `modern-web-guidance` and `react-doctor` are the skills used most in the frontend, so they are kept unmodified. **Accepted risk:** a version compromised minutes ago may have no advisory yet, and this check may miss it. `@tanstack/intent` is not a skill: `AGENTS.md` runs it, in a generated block.

Do not add another package with `@latest`. Pin a reviewed version.

## 3. Where each skill comes from

| Origin | Where it is declared |
| --- | --- |
| Third-party skills installed with the skills CLI | `skills-lock.json` |
| Skills from Laravel Boost and the Composer packages | `boost.json` |
| The skills below | This table |

| Skill | Origin |
| --- | --- |
| `social-hub-conventions` | Written for this project. The original is in `.claude/skills/`; the other folders link to it. |
| `gitbutler` | GitButler CLI (`but skill install`). |
| `design-system` | Generated by typeui.sh, according to its own metadata. The exact source is not recorded. |
| `react-doctor` (`.agents/react-doctor/`) | Added by hand in March 2026. It describes the `react-doctor` package; the source of the file is not recorded. |

`html-semantic-engineering` was changed here: its `allowed-tools` no longer includes `Bash`, `WebFetch` or `WebSearch`. An update can restore them, so check it.

### The automatic check

[`AgentSkillsTest`](../../tests/Feature/Agents/AgentSkillsTest.php) runs with `composer test`, locally and in CI. It fails when a skill comes from a source that is not reviewed or has no declared origin, ships `node_modules`, or is a broken link, and when `.windsurf/` or `.minimax/` come back.

It also reads the content of every skill and of `.mcp.json`, and fails when it finds:

- a published indicator of the skills.sh campaign, such as a `surge.sh` address
- a block of 200 or more encoded characters, invisible characters or text that is not valid UTF-8
- a package that runs with `@latest` and is not accepted, or is accepted but has no row in the [reviewed versions](#reviewed-versions)

After you review a skill (section 1), declare it:

- **From a new repository:** add its `owner/repo` to `REVIEWED_SKILL_SOURCES`.
- **Outside `skills-lock.json` and `boost.json`:** add its name to `SKILLS_DECLARED_IN_GUIDE` and its origin to the table above.
- **A new indicator from a security bulletin:** add it to `MALICIOUS_SKILL_INDICATORS`.
- **A package with `@latest`:** pin a reviewed version instead. `PACKAGES_ACCEPTED_WITH_LATEST` is only for the three packages that the user accepted.

The test does not use the network, so it cannot tell whether the version published today is safe. The check in section 2 is still needed before each use.

Never add an entry only to make the test pass. The test lowers the risk, but it does not prove that a skill is safe.

## 4. If you suspect a skill

1. **Stop using it** and do not run its scripts.
2. **Tell the user or the team** which skill it is, where it came from and what it ran.
3. **Remove it from every agent folder** (`.agents`, `.ai`, `.claude`, `.codex`, `.github`), from `skills-lock.json`, and from the global folders `~/.agents` and `~/.claude`.
4. **If a script ran, treat the machine as compromised:** disconnect it from the network and, from a clean device, change passwords, close active sessions and rotate every key and token the machine could read, including those in `.env`.
