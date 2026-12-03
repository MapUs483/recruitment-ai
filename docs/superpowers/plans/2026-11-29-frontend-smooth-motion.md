# Frontend Smooth Motion Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add cohesive, responsive, accessible UI/UX animations across the Vue 3 Recruitment AI frontend matching its "Warm Paper & Ink / Graphite Dark" editorial design system.

**Architecture:** Pair `@formkit/auto-animate` (zero-overlap FLIP layout transitions for dynamic filters, screening funnels, repeaters, and tables) with centralized CSS motion tokens/transitions in `style.css` (`--ease-out`, `page-fade`, `panel-reveal`, shimmer skeletons) and a tested pure-JS `requestAnimationFrame` count-up composable for AI Matching scores and dashboard KPIs. All motion degrades gracefully under `prefers-reduced-motion: reduce`.

**Tech Stack:** Vue 3.4, Vite 5, `@formkit/auto-animate`, CSS Custom Properties + Keyframes, Node built-in `node:test`.

## Global Constraints

- Preserve existing Light ("Warm Paper & Ink", `#f7f5f0`) and Dark ("Graphite Ramp", `#141415`) themes and `--accent` (`#0f5e7a` / `#5bb8d9`) color tokens untouched.
- Reuse existing motion tokens in `style.css`: `--ease-out: cubic-bezier(0.22, 1, 0.36, 1)`, `--duration-fast: 150ms`, `--duration-menu: 180ms`, `--duration-enter: 320ms`.
- Respect `@media (prefers-reduced-motion: reduce)` in CSS and `window.matchMedia('(prefers-reduced-motion: reduce)')` in JS animations.
- Do not break layout bounds or scrollbars (`overflow-x: clip`), keep `<router-view>` `:key="routeKey"` behavior unchanged for query-only filter updates.
- Verify unit tests (`node --test`), `npm run build`, and live UI visual inspection after completion.

## Review Focus

- `prefers-reduced-motion: reduce` enabled on OS/browser -> JS counter immediately snaps to target value without animation loop and CSS animations disable cleanly.
- Rapid successive API/filter changes while a counter animation (`requestAnimationFrame`) is mid-flight -> cancels previous `rafId` cleanly and avoids stale values or uncanceled frame leaks on unmount.
- Table `<tbody>` or flex containers with conditional `v-if` banners (`AlertMessage`, bulk action bar) -> `v-auto-animate` / `<Transition>` never leaves stale height or broken `table-row` alignment.
- Non-numeric / `null` / `undefined` initial KPI/score values (`cvCount === null` before API load) -> safely handles `null` without rendering `NaN`.
- `router.push` query-only updates (pagination/filters on `JobSearchPage`) -> only list items animate via `v-auto-animate`, full page does NOT re-trigger `page-fade`.

---

### Task 1: Pure Motion Helpers & TDD Verification

**Files:**
- Create: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\src\utils\motion.js`
- Create: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\tests\motion.test.mjs`

**Interfaces:**
- Produces:
  - `easeOutCubic(t: number): number`
  - `interpolateNumber(from: number, to: number, progress: number, decimals?: number): number`
  - `clampStaggerDelay(index: number, stepMs?: number, maxSteps?: number): number`
  - `countDecimals(value: number | string): number`

- [ ] **Step 1: Write failing unit tests in `frontend/tests/motion.test.mjs`**
  Cover: boundary clamping `easeOutCubic(0) === 0`, `easeOutCubic(1) === 1`, monotonic deceleration; `interpolateNumber(0, 96.5, 0.5, 1)` decimal precision; `interpolateNumber(10, NaN, 0.5)` safety fallback; `clampStaggerDelay(50, 45, 8) === 360`; `countDecimals(96.5) === 1` and `countDecimals(49) === 0`.
- [ ] **Step 2: Run `node --test tests/motion.test.mjs` to verify failure**
  Expected: FAIL (`Cannot find module '../src/utils/motion.js'`).
- [ ] **Step 3: Implement `frontend/src/utils/motion.js`**
- [ ] **Step 4: Run `node --test tests/motion.test.mjs` to confirm PASS**

---

### Task 2: Install `@formkit/auto-animate` & Create `useAnimatedNumber` Composable

**Files:**
- Modify: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\package.json`
- Modify: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\src\main.js`
- Create: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\src\composables\useAnimatedNumber.js`
- Modify: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\tests\motion.test.mjs`

**Interfaces:**
- Consumes: `easeOutCubic`, `interpolateNumber`, `countDecimals` from `src/utils/motion.js`.
- Produces:
  - Global Vue directive `v-auto-animate` registered via `autoAnimatePlugin` in `src/main.js`.
  - `useAnimatedNumber(sourceGetter, options?: { duration?: number, decimals?: number }): Ref<number | null>` + pure testable driver `createNumberAnimator(opts)`.

- [ ] **Step 1: Add unit test in `frontend/tests/motion.test.mjs` for `createNumberAnimator` (reduced-motion snap, `null` handling, cancellation before finish)**
- [ ] **Step 2: Run `node --test tests/motion.test.mjs` -> verify new test fails**
- [ ] **Step 3: Run `npm install @formkit/auto-animate` inside `frontend/` and register `autoAnimatePlugin` in `src/main.js`**
- [ ] **Step 4: Implement `src/composables/useAnimatedNumber.js` with `createNumberAnimator` (pure RAF cancellation + cleanup on unmount) and re-run `node --test tests/motion.test.mjs` -> PASS**

---

### Task 3: Central Motion Tokens, Keyframes, Card Lift & Reduced-Motion Guard in `style.css`

**Files:**
- Modify: `d:\Công Nghệ phần mềm\recruitment-ai\recruitment-ai\frontend\src\style.css`

**Interfaces:**
- Produces CSS classes consumed across `App.vue` and pages:
  - `.page-fade-enter-active`, `.page-fade-leave-active`, `.page-fade-enter-from`, `.page-fade-leave-to`
  - `.panel-reveal-enter-active`, `.panel-reveal-leave-active`, `.panel-reveal-enter-from`, `.panel-reveal-leave-to`
  - `.stagger-item` (using `--stagger-delay` CSS variable)
  - Enhanced `.skeleton` shimmer animation (`@keyframes skeletonShimmer`)
  - Subtle hover lift on `.card-interactive`, `.job-card-modern`, `.dashboard-tool-card`, `.dashboard-primary-card`, `.cv-card`, `.screening-candidate`, `.stat-card`
  - `@media (prefers-reduced-motion: reduce)` override block disabling transforms/animations.

- [ ] **Step 1: Edit `src/style.css` to add central motion animations, `.skeleton` shimmer, card elevation transitions, route/panel Vue Transition classes, and `prefers-reduced-motion` block**
- [ ] **Step 2: Run `npm run build` in `frontend/` to verify valid CSS bundling**

---

### Task 4: Core Shared Components Upgrade (`App.vue`, `AppNavbar.vue`, `AlertMessage.vue`, `ConfirmModal.vue`, `AiMatchSummary.vue`, `BarChart.vue`, `LoadingState.vue`)

**Files:**
- Modify: `App.vue`, `AppNavbar.vue`, `AlertMessage.vue`, `ConfirmModal.vue`, `AiMatchSummary.vue`, `BarChart.vue`, `LoadingState.vue`

- [ ] **Step 1: Wrap `<router-view>` in `App.vue` with `<Transition name="page-fade" mode="out-in">`**
- [ ] **Step 2: Upgrade `AlertMessage.vue` with `<Transition name="panel-reveal">`, `ConfirmModal.vue` with nested dialog scale+translate motion, and `AppNavbar.vue` with smooth theme-icon transition & active nav underline motion**
- [ ] **Step 3: Upgrade `AiMatchSummary.vue` with `useAnimatedNumber` on total score + animated progress bars per criterion (`Kỹ năng`, `Kinh nghiệm`, `Học vấn`) + `v-auto-animate` on matched/missing skills & evidence lists**
- [ ] **Step 4: Upgrade `BarChart.vue` so SVG bars animate smoothly from bottom (`scaleY(0) -> scaleY(1)` with `--ease-out` and slight day stagger)**
- [ ] **Step 5: Run `npm run build` to verify zero compile/template errors**

---

### Task 5: High-Impact Pages Motion Polish (Candidate, Public, Recruiter, Admin)

**Files:**
- Modify: `JobSearchPage.vue`, `JobDetailPage.vue`, `RecommendedJobsPage.vue`, `MyApplicationsPage.vue`, `DashboardPage.vue`, `CvListPage.vue`, `CvCreatePage.vue`, `RecruiterJobsPage.vue`, `JobApplicationsPage.vue`, `MatchingPage.vue`, `ApplicationCvPage.vue`, `AdminStatsPage.vue`, `AdminUsersPage.vue`, `AdminJobsPage.vue`, `AdminRecruitersPage.vue`

- [ ] **Step 1: Add `v-auto-animate` + `<Transition name="panel-reveal">` to Public & Candidate pages (`JobSearchPage.vue`, `JobDetailPage.vue`, `RecommendedJobsPage.vue`, `MyApplicationsPage.vue`, `CvListPage.vue`, `CvCreatePage.vue`, `DashboardPage.vue` + count-up `cvCount`)**
- [ ] **Step 2: Add `v-auto-animate`, `<Transition name="panel-reveal">` (bulk bars), and `useAnimatedNumber` / progress transitions to Recruiter & Admin pages (`RecruiterJobsPage.vue`, `JobApplicationsPage.vue`, `MatchingPage.vue`, `ApplicationCvPage.vue`, `AdminStatsPage.vue` KPI numbers, `AdminUsersPage.vue`, `AdminJobsPage.vue`, `AdminRecruitersPage.vue`)**
- [ ] **Step 3: Run `node --test tests/motion.test.mjs` and `npm run build` in `frontend/`**
- [ ] **Step 4: Run live Vite/Laravel/AI visual verification in browser across Light & Dark themes and key views (`JobSearchPage`, `MatchingPage` or `DashboardPage`, `AdminStatsPage`)**
