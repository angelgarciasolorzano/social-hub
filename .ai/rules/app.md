---
paths:
  - 'app/**/*.php'
  - 'resources/js/**/*.tsx'
  - 'resources/js/**/*.ts'
  - 'app/**/*.blade.php'
---

# App

## No single-letter variable names in PHP or TypeScript closures
Variables, parameters, and closure-captured values must be full descriptive words (e.g. $candidate, $deviceFilter). Single-letter names like $v, $i, $e are forbidden. Only acceptable exception: numeric for-loop counter (for ($i = 0; ...)).

## Reuse utility functions instead of repeating code
Whenever possible, reuse existing utility functions, helpers and shared components instead of repeating code. Extract a shared helper when the same logic appears in more than one place, for example test helpers in tests/Pest.php or shared React components.

## Pint also formats Blade views
CI runs `composer pint-ci` (Pint `--test` over the whole repo), and the `Pint/laravel_blade` fixer checks the `.blade.php` views too, **except mail views**: reformatting their markup breaks how mail clients show them, so `notPath` in `pint.json` excludes the `UI/Views/email/` folder of every module and submodule with one regular expression (`notPath` does not accept `*` wildcards). Always put a new mail view in its module's `UI/Views/email/` folder: it needs no change in `pint.json`. Never format a mail view. After touching any other view, format it like PHP: run `composer pint-dirty` (or `vendor/bin/pint --format agent` with no paths), never a hand-picked list of only the `.php` classes, or CI fails on the view. Pint may split inline markup across lines: when the exact text matters (a name inside a sentence), build that piece in `@php` and print it in one line, escaped with `e()`.
