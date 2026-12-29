# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

### Pest Browser

- Module-owned browser tests live in `Tests/Browser/` and use the shared `browser` Pest group and Vite setup from `tests/Pest.php`. The `Browser` suite of `phpunit.xml` finds them with wildcards. After installing project dependencies, provision only Chromium with `npx playwright install chromium`, then run `composer test:browser`; it builds Vite assets once and runs the whole suite. With the assets already built, `composer test:browser-run -- <path>` runs only some of them. The tests use `.env.testing` with the existing `social-hub-testing` database. `composer test` does not read them, so it needs no Node; no alternate database or other browsers are configured. In CI, `backend-code-quality-browser.yml` runs them in three parallel parts.
