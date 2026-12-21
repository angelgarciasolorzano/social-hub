---
paths:
  - '**/*'
---

# Linear

## Linear issue titles in English, body in Spanish
**Title:** must be in English using a conventional commit prefix (`Feature:`, `Bug:`, `Chore:`, `Refactor:`, `Documentation:`). The title is the universal summary shown in lists, search results, and PR links — keeping it in English makes the backlog scannable for everyone.

**Body / description:** in Spanish (matches the project's working language and how the user thinks through specs).

The `gitBranchName` field follows the same convention: English kebab-case derived from the title.

Examples (from the project backlog):

- ✅ `Feature: Implement soft delete, re-trust flow, and automated purge for TrustedDevice` (SOC-21)
- ✅ `Chore: Improve social-hub-conventions skill (commands, conventional commits, mirror)` (SOC-19)
- ❌ `Feature: 3 dialogs de detalle para /setting/trusted-devices` — Spanish title (the bug SOC-22 had before being fixed)

## Plan every new implementation task
Before starting implementation work in this project, use `.agents/skills/plan-to-task-list-with-dag/SKILL.md`, even for small tasks (a single-task DAG is fine). Continue an existing approved plan instead of duplicating it. Store each Markdown/JSON pair in `.ulpi/plans/<plan-slug>/<plan-slug>.md` and `.json`; start the shared slug with the task key (lowercase, e.g. `soc-30`) plus a clear description. When expanding an existing plan and creating a separate plan pair, save it in the original plan's folder instead of creating a new folder under `.ulpi/plans`. This project rule applies even when the skill's general guidance excludes trivial direct work.

## Limits and checks of a plan's tasks
These rules take precedence over the planning skill.

- **Files per task:** at most 3. Only a task that is too large to split safely, such as refactoring a whole module, may raise its limit to between 20 and 30 files (never more than 30), and its description must say why. Any other task that needs more than 3 files is split.
- **Tests per task:** a task runs only the tests that cover its change, by path or with `--filter` (`php artisan test --compact <path>`), and its `validateCommand` does the same. It never runs the full suite (`composer test`, or `php artisan test --compact` without a path).
- **Last task of the plan:** only the last task runs the full suite (`composer test`) and, after every other gate, `composer doctor`, which is the last check of the plan; nothing runs after it. No earlier task runs either of them. The only task of a single-task plan is also its last one. When follow-up tasks are added to a finished plan, the new last task runs both again.

## Pause after each implementation step for review
For an approved multi-step plan, implement only the next atomic step. After it is complete, give the user a brief summary of changes and checks, then stop for review; continue only after the user explicitly asks to proceed. Finish any files needed to keep that step coherent before pausing.

## Write GitHub pull request titles and descriptions in English
Write GitHub pull request titles and descriptions in English, including summaries and reviewer-facing notes. This rule applies to PR metadata; Linear issue bodies remain Spanish under their separate rule.
