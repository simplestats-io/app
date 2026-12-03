---
paths:
  - 'resources/js/**'
  - 'lang/**'
---

# Frontend UI Conventions

## UI Copy: Link the Docs Instead of Explaining Setup

- Empty states and hints in the app stay short and generic (e.g. "No page views received yet."). Do not spell out technical requirements in the UI (package versions, queue drivers, config keys); link the matching docs page instead (e.g. `/docs/how-to-track-page-views.html`). The UI is also read by team members who cannot act on setup details, and docs stay correct when requirements change.

## Confirmation Dialogs

- Never use the browser's native `confirm()` dialog. Always use the `ConfirmationModal` component (`@/Components/ConfirmationModal.vue`) for delete or destructive action confirmations.

## Tooltips

- For hover tooltips always use the `v-tooltip` directive (floating-vue, registered globally in `resources/js/app.js`). Never use the native HTML `title` attribute for tooltips.
- Static text: `v-tooltip="'Label'"` (note the inner quotes, the directive takes a JS expression). Dynamic value: `v-tooltip="expr"`. With HTML/placement: `v-tooltip.left="{ content, html: true }"` (see `StatsFilter.vue` / `Components/InfoTooltip.vue`).
- The directive works on plain elements and on components (it attaches to the component's root element, e.g. `SecondaryButton`).
- **`v-tooltip` is not a full replacement for `title`'s accessibility role.** A tooltip is a *visual* hint only: floating-vue does not give the element an accessible name (it only adds a transient `aria-describedby` while open). The native `title` weakly did, so blindly swapping `title` → `v-tooltip` on an icon-only control silently removes its name for screen readers.
  - Element already has a **visible text** label (accessible name present) → `v-tooltip` alone is fine. No `aria-label`, no `title`.
  - **Icon-only** control (button/link whose content is only an SVG icon) → add `aria-label="…"` for accessibility, plus `v-tooltip` for the visual hint when a hover hint is wanted. Think of `aria-label` as the real replacement for `title`'s name role, and `v-tooltip` as the separate visual layer.
- **Never set `title` and `v-tooltip` on the same element** — the browser shows the native tooltip on top of the floating one (double tooltip).
- **Explanatory tooltips (full sentences) always use the shared InfoTooltip look:** a width-capped body (`max-w-64`) with an optional green title line. Never bind a long plain string directly to `v-tooltip`; without the width cap a multi-sentence tooltip spans the whole screen. Plain short labels (a few words, e.g. `v-tooltip="'Manage ad spend'"`) stay as plain strings. Two ways to get the look:
  - Standalone info icon next to a label: use `Components/InfoTooltip.vue` (`:title` green heading, `:text` body, optional `:html`), see the table headers in `Pages/Campaigns/Index.vue`.
  - Tooltip attached to an existing element (e.g. a sortable column header): build the content with `infoTooltipContent({title, text})` from `resources/js/Helpers/TooltipHelpers.js` and bind `v-tooltip="{content, html: true}"`, see the retention column headers in `StatsGroupTable.vue`. `InfoTooltip.vue` uses the same helper, so both anchors render identically.
- Before adding a tooltip at all, ask whether it earns its place: skip it when the icon is a universal convention (trash = delete, refresh = reload) or the meaning is otherwise obvious. Prefer a visible label or a dropdown header over a permanent hover-only hint where it fits.
- `title` may still be used where it is not a tooltip: genuine accessibility/semantic attributes (e.g. an `<iframe title>`), `title` props of custom components, and the `<Head :title>` page title.

## Icons

- Always use **Bootstrap Icons** (the `bootstrap-icons` package), imported as SVG components via `vite-svg-loader`. Import the icon SVG with the `?component` query and render it like any Vue component: `import ChartPieIcon from 'bootstrap-icons/icons/pie-chart.svg?component';` then `<ChartPieIcon class="size-6" />`. Never hand-write an inline `<svg>` path for a UI icon, and do not build custom/own icon SVGs when a Bootstrap Icon fits.
- Browse available icons at https://icons.getbootstrap.com or under `node_modules/bootstrap-icons/icons/*.svg`; the file name (kebab-case, e.g. `pie-chart`, `check-circle-fill`) is the import path. Many icons ship both an outline and a `-fill` variant: use the plain name for outline/standard UI and the `-fill` variant for filled/solid accents. Match whatever sibling components already use.
- Sizing and color work via Tailwind utilities exactly as before (`size-6`, `h-5 w-5`, `text-indigo-500`), because the SVGs carry `fill="currentColor"` and a `viewBox`. No `font-size` workaround is needed.
- For dynamic icons, store the imported component references in a map/array and render with `<component :is="...">` (e.g. `const roleIcons = { admin: KeyIcon, editor: PencilIcon };`), the same pattern as before.
- Exceptions that stay as custom SVG: the brand/app mark (`ApplicationIcon` / `ApplicationMark`), the Laravel logo (`CustomIcons/LaravelIcon`), the social-provider logos (`SocialstreamIcons/*`), loading spinners, and genuinely bespoke illustrations (e.g. decorative gradients) that have no Bootstrap Icon equivalent.

## Translations (i18n)

- Only public (non-authenticated) pages are translated: Landing Page, Imprint, Auth pages. These use `$t()` in Vue templates and keys in `lang/{locale}.json`.
- In-app pages (behind auth) are English-only. Do not wrap in-app strings with `$t()` or add them to language files.
- Translations are managed via `php artisan app:translate` which uses DeepL. See `app/Console/Commands/TranslateLanguageFiles.php`.
