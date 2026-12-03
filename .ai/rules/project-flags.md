---
paths:
  - 'app/Models/Project.php'
  - 'app/Http/Requests/ProjectRequest.php'
  - 'resources/js/Components/Project/**'
  - 'resources/js/Composables/useUsage*'
  - 'resources/js/Composables/useFlags*'
  - 'resources/js/Composables/useProjectFlags*'
---

# Project Usage Bits and Flags

## Project Flags (business-model properties, separate from `usage`)

`projects` carries a **second** `smallInteger` bitmask, `flags` (default `0`), kept deliberately separate from `usage`. The distinction is semantic: `usage` answers *what is tracked* (Visitors/Registrations/Payments/Subscriptions, nouns for data kinds), while `flags` answers *what the project's business model is like* (properties). Keeping them apart means a property never collides with a tracking bit and the form UI can present them as distinct sections.

Both bitmasks live on the **`Project` model** (not in `StatsService`) and follow one consistent naming convention keyed off the column name (`usage` / `flags`, no "tracking" prefix): the usage bits as `Project::USAGE_*` + `Project::getUsages()` + `Project::getUsageBitsCount()` + `Project::hasUsages()`, and the flags as `Project::FLAG_*` + `Project::getFlags()` + `Project::getFlagBitsCount()` + `Project::hasFlags()`. Each `get*()` returns UI metadata (shape `['key' => ['bit', 'name', 'descr']]`). They are project configuration (columns on `projects`), not stats-aggregation logic, so the model is their home; `StatsService` keeps only stats/aggregation helpers.

The first flag is **`FLAG_PAID_ONLY`** (key `paid_only`, label "Paid users only"). It is an explicit per-project intent (never inferred from data) declaring that every registered user is a paying customer (subscription-only SaaS or a paid paywall, no free plan / no unpaid trial). Note the positive framing: the toggle the user enables states what *is* true, rather than a "no free tier" negation. When set, the "X" vs "paying X" KPI pairs collapse to identical values, so the redundant paying-variants are hidden from the dashboard and the metric detail menu: ARPPU (`lt_arppu`), Paying Users (`lt_pu`), DAPU (`pd_dapu`), NAPU (`pd_napu`), Reg-to-Pay (`lt_reg2pu`). ARPU↔ARPS and Subscribers↔Paying-Users are intentionally **kept** (their gap is meaningful: average lifetime, and the churned-customer segment). Hiding works via `hideWhenPaidOnly: true` on the KPI defs plus a `kpiVisible` clause in `useChartDefinitions.js`, driven by the `useProjectFlags` composable. The flag implies Registrations + Payments (enforced in `ProjectRequest`, same pattern as the Subscription bit), and the project-properties form section ("How does your project work?") is only shown when both are tracked.

The prop names mirror this too: `commonProps()` shares the `usageBits` / `flagBits` maps (`{key => bit}`) for the dashboard, and the project/setup controllers pass the full metadata as `usages` / `flags`. One difference: the **"All Projects"** pseudo-filter merges `flags` with bitwise **AND** (not OR like `usage`), so a property applies to the aggregate view only when *every* project has it.

The form UI lives under `resources/js/Components/Project/` and is layered: `FlagsSelector.vue` (the card/radio picker over the metadata) and `UsageSelector.vue` are the low-level pickers, each wrapped by a field component — `FlagsField.vue` / `UsageField.vue` — that bundles the label, the shared sub-text, the picker, and `InputError`. The field components centralize those texts in one place and carry a `stacked` prop for the Setup (`FullscreenCard`) layout vs. the `FormSection` grid, so Create/Edit/Setup all reuse the same wrapper. `FlagsField` also owns its own visibility rule (only shown when Registrations + Payments are tracked). The matching composables are `useUsage` / `useFlags`.
