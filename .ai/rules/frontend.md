---
paths:
  - 'resources/js/**/*.tsx'
  - 'resources/js/**/*.ts'
---

# Frontend

## Child component props must be semantically named
When a child component receives a list of items, the prop name must describe **what the items are**, not a generic placeholder. A child that renders device-type rows accepts `deviceTypeRows: DeviceTypeRow[]`, not a generic `rows: ...`.

This applies to any prop that carries domain meaning. Generic names (`rows`, `items`, `list`, `data`) are forbidden unless the child is truly generic (rare). Specific names (`deviceTypeRows`, `recommendations`, `activityLog`, etc.) communicate intent and make the call site self-documenting.

Rule of thumb: if you cannot tell what the prop contains from its name alone, the name is wrong.

## Explicitly type React hooks
In TypeScript, explicitly declare the state, ref, value, and callback types of React hooks whenever the API allows it. For example, use `useState<SelectedContent>(...)` and `useRef<HTMLInputElement | null>(null)`; apply the same standard to `useMemo`, `useCallback`, and other hooks that support explicit typing.

## TypeScript closures follow the no-single-letter rule
TypeScript closures (callbacks, `useState` selectors, `.map` / `.filter` / `.find` callbacks, etc.) inherit the **no single-letter variable names** rule from `.ai/rules/app.md`. Variables in closures (`value`, `index`, `candidate`, etc.) must be full descriptive words — never `v`, `i`, `e`, `x`. The numeric `for` loop counter (`for (let i = 0; ...)`) is the only exception, and `forEach`/`map` are preferred over indexed `for` whenever possible.

## Dialogs never mutate the URL for their own filter state; use committedFilters for empty-state copy
A dialog's internal filters/pagination are ephemeral UI state, not shareable page state — use `router.reload({ data, only: [...], preserveUrl: true, replace: true })`, never `router.get()`, so the browser URL stays untouched. Full-page toolbars are the opposite: their filters SHOULD live in the URL for shareability/bookmarking, so they legitimately use `router.get()` (see `useTrustedDeviceFilters.ts` vs. the dialog-scoped `useActivityFilters.ts`).

Both filter hooks also expose a `committedFilters` snapshot (updated only inside `triggerReload`, i.e. the instant a request is actually sent) separate from the live `filters` state (updated on every keystroke). Any UI that must stay in sync with the currently-rendered data — e.g. an empty-state message driven by "are filters active?" — must read `committedFilters`, not `filters`. Reading the live `filters` causes a visible bug: clearing a debounced search field flips the local state to empty immediately, but the actual (still-filtered, still-empty) dataset doesn't arrive for ~500ms+, so the UI briefly (or confusingly) shows the wrong empty-state copy.

## Order components top-down within a file, each with its own props interface
Declare the components of a file in reading order: the entry component or dispatcher first, then the main case, then variants or special cases, then small shared helpers, and `export default` last.

Each component's props interface or type goes immediately before that component, in the order: interface, function, interface of the next function, function, and so on. Never group all the interfaces at the top of the file; only a type shared by several components (and its type guard) stays where it is first needed.

Keep helpers in the same file while they are short and used only there; extract them to their own file when the file grows too large or they are reused.

## Write every visible settings text through a translation key
In the translated React settings pages (`modules/setting/shared`, `accountSettings`, `twoFactor`, `trustedDevice`) and in any module translated later, never write visible text by hand: read it with `t("<group>.<key>")` or `tChoice(...)` from `useTranslation()` (`@/shared/hooks`), and add the key to `lang/en/<group>.php` and `lang/es/<group>.php` in the same change. Name the key after its place (`setting/trusted-devices.table.open_actions`), never after the English text; put a text shared by several pages in `setting/common`. Pass values as placeholders (`t("…open_actions", { device })`), use `tChoice` for counts, and split a text with an emphasized part into `_before`/`_after` keys instead of concatenating fragments. Static `data/*.ts` arrays hold keys that the component translates; values sent in the URL or to the backend never change. Format dates with `useDateTime()`, never `dayjs(...).format(...)` or a literal format. Accessible texts count too (`aria-label`, `title`, `placeholder`, `alt`, screen-reader spans).

`FrontendTranslationKeysTest` fails when a key literal does not name a text in both languages, `SettingTranslationKeysTest` when `en` and `es` differ in keys or placeholders, and `SettingHardcodedTextTest` when a translated folder writes text by hand; a literal that must stay (a brand name, a format sample) goes in that test's allowed list with its reason.

Correct: `{t("setting/common.actions.cancel")}`, `aria-label={t("setting/trusted-devices.table.open_actions", { device: name })}`, `tChoice("setting/trusted-device-dialogs.revoke_all.devices_count", total)`.
Wrong: `Cancelar`, `` aria-label={`Abrir acciones de ${name}`} ``, `` `${count} dispositivos` ``, `dayjs(date).format("D [de] MMMM")`.

## Never leave a file that only re-exports a moved one
When a file moves, create it in its new place, update every import and delete the old file in the same change. Never keep the old path as a file that only re-exports the new one, not even for a while: it leaves two paths for the same thing, and new code can still import the old one. If a move has too many imports for one task of a plan, split the imports between tasks of the same step and delete the old file in the last one.

The exceptions are the `index.ts` files, which are the public entry of a module or a shared folder, and `shared/lib/utils.ts`, the path that shadcn/ui components import (`components.json`).

Correct: move the hook to `shared/hooks/`, import it from `@/shared/hooks` everywhere and delete `setting/shared/hooks/useDialogFocusRestoration.ts`.
Wrong: `setting/shared/hooks/useDialogFocusRestoration.ts` with only `export { useDialogFocusRestoration } from "@/shared/hooks";`.
