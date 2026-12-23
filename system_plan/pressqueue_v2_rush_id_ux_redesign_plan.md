# PressQueue v2 — Rush ID & Photo Printing UX Redesign Plan (`UX-1`–`UX-4`)

> **Branch:** `feat/rush-id-photo-printing` (merged into `main` at `ce734d9`)
> **Date:** 2026-12-23
> **Status:** Completed & Verified (`UX-1`–`UX-4` implemented in `9b3bd51`, merged to `main` at `ce734d9`; see `system_plan/recap/2026-12-23_session_10_rush_id_ux_redesign_and_merge_recap.md`)
> **Design Authority:** `DESIGN.md` (**Pressroom Slate & Cobalt**, `Operate` mode) + `.agent/skills/impeccable/reference/operate.md` + `.agent/skills/impeccable/reference/craft-floor.md` (read `craft-floor.md` immediately before editing any UI file!)
> **New Third-Party Dependencies Required:** **None.** Zero changes to `composer.json` or `package.json`, and zero breaking database migrations.

---

## 1. Why This Redesign Exists (Real UX Audit Findings)

After shipping the functional Tier 1 Rush ID & Photo Printing module (`RID-1`–`RID-5`, commit `408f0b9`), visual QA and UX review revealed that while the backend and 300 DPI canvas engine are strong, the **UX is cluttered and suffers from permanently-open form fatigue**:

1. **Wall of 40+ identical inputs on `/owner/rush-id-photo`:** Rendering all 6 packages in permanent edit mode buries pricing, cut mix, and margin decisions in visual noise. Every field (`0` in `1.5x1.5 pcs` vs. `Retail Price ₱50`) has identical visual weight.
2. **Zero visual proof of gang-sheet fit:** The page promises 300 DPI automatic sheet packing, yet offers no visual diagram showing whether a mix actually fits on `4R` vs. `A4`, how full the sheet is, or if it overflows onto 2 sheets.
3. **Redundant & error-prone fields:**
   - `Summary / Subtitle` manually duplicates cut counts (`4 pcs 2x2 + 4 pcs 1x1`), going silently stale whenever numeric counts change.
   - `Est. Cost (₱)` is a plain manual box completely disconnected from Tab 3 (`Photo Paper & BOQ`) even though `InventoryItem::unit_cost` already exists in PressQueue v2!
   - Rows of `0` inputs add clutter instead of dimming zero-states via compact steppers.
   - Margin badges only show peso profit (`+₱42.00 margin`) without margin percentage (`84%`) or low-margin warning colors.
4. **Navigation, safety & styling friction:**
   - Global `Accept Online & POS Orders` toggle sits inline inside the tab bar, making it look tab-scoped.
   - Step numbers (`1.`–`4.`) imply a one-time wizard instead of a daily settings workspace.
   - Bright red trash icon sits centimeters away from the `Active` checkbox.
   - Top-right `Save Configuration` forces scrolling back up instead of a floating dirty-state save bar.
   - Pill-like input corners and card-inside-card nesting weaken scannability; financial inputs lack `₱` prefixes and right alignment; `"Tier 1 Flagship"` badge pill violates `DESIGN.md` anti-slop rule #3.
5. **Counter Studio (`/owner/rush-id/studio` & `/staff/rush-id-studio`) counter-speed gaps:**
   - Package A–F buttons sit below the fold on `1440×900` because the cropper sits above them.
   - Real Philippine print shop staff copy portraits from Messenger / Viber / Facebook — supporting **`Ctrl+V` clipboard image paste** and drag-and-drop directly onto the studio saves huge counter time.

---

## 2. Target Screen Blueprint (Owner Configurator — Master-Detail)

```text
[ ← App Launcher ]  Rush ID & Photo Printing   [ ● Online & POS: Live ]         [ Open Counter Studio ↗ ]
──────────────────────────────────────────────────────────────────────────────────────────────────────────
  ID Packages      Print Sizes & Bulk      Photo Paper & BOQ      Studio Edits & DPI
──────────────────────────────────────────────────────────────────────────────────────────────────────────
PACKAGES (6)                           Reset Defaults    [ + New Package ]
┌─────────────────────────────────────────────┐  ┌──────────────────────────────────────────────────────┐
│ ↕  Package A — Starter Mix        ₱50  [●] │  │ EDIT: Package A — Starter Mix                    ⋮   │
│    [4× 2x2] [4× 1x1]  4R   +₱42 · 84%      │  │                                                      │
├─────────────────────────────────────────────┤  │ ┌────────────────┐  Sheet:  [ 4R (4×6") ] [ A4 ]   │
│ ↕  Package B — Job Seeker         ₱70  [●] │  │ │ [2x2][2x2]     │  Fill: 83% ████████░░              │
│    [4× 2x2][6× 1x1][2× Pass] A4 +₱58 · 83% │  │ │ [2x2][2x2]     │  Room for 4 more 1×1s on 1× 4R     │
├─────────────────────────────────────────────┤  │ │ [1][1][1][1]   │  (Or red overflow banner + 1-click │
│ ↕  Package C — All 2x2 Set        ₱55  [●] │  │ └────────────────┘   "Switch to A4" if > 1 sheet)     │
│    US Visa / PRC · [6× 2x2] 4R +₱47 · 85%  │  │                                                      │
├─────────────────────────────────────────────┤  │ CUT MIX                                              │
│ ↕  Package D — Passport & Visa    ₱65  [●] │  │  2×2 in (US Visa / PRC)         [ − ]  4  [ + ]  +2  │
│    [4× Pass][4× 1x1]  4R   +₱57 · 88%      │  │  1×1 in (School / Local)        [ − ]  4  [ + ]  +4  │
└─────────────────────────────────────────────┘  │  Passport (35×45mm)             [ − ]  0  [ + ]  +2  │
                                                 │  1.5×1.5 in                     [ − ]  0  [ + ]  +2  │
┌─────────────────────────────────────────────┐  │                                                      │
│ Custom Mix Gang Sheets                [●]   │  │ IDENTITY & PRICING                                   │
│ 4R Sheet Base: [₱ 55.00]  A4: [₱ 95.00]     │  │  Package Name: [ Package A — Starter Mix           ] │
└─────────────────────────────────────────────┘  │  Use-Case Tag: [ Best Seller / Resume   (optional) ] │
                                                 │                                                      │
                                                 │  Retail Price: [₱   50.00]  BOQ Cost: ₱8.00 auto [✎] │
                                                 │  Margin: +₱42.00 profit (84%)  [ Healthy Margin ]    │
                                                 └──────────────────────────────────────────────────────┘

              ┌──────────────────────────────────────────────────────────────────┐
              │  ● Unsaved changes to Rush ID & Photo settings  [Discard] [Save] │  ← Floats only when dirty
              └──────────────────────────────────────────────────────────────────┘
```

---

## 3. Sequential Work Packages (`UX-1` through `UX-4`)

### `UX-1` — BOQ Auto-Costing & Auto-Generated Cut Summary Helpers (`app/Models/RushIdPhotoConfig.php`)
- Add `formatSlotsSummary(array $slots): string` and `slotChips(array $slots): array` so cut mixes (`4× 2x2`, `4× 1x1`) are always computed directly from numeric `slots` (never stale).
- Add `estimateSheetBoqCost(string $sheetSize, string $finishKey = 'glossy'): array{cost: float, breakdown: string, is_from_inventory: bool}` pulling real `InventoryItem::unit_cost` for the mapped `4R`/`5R`/`A4` photo paper SKU + `(bom_ink_ml_per_{4r|a4}_sheet * inkItem.unit_cost)` + `pouchItem.unit_cost`, falling back gracefully to PH defaults (`₱8.00` 4R / `₱10.00` 5R / `₱14.00` A4) when unlinked or `unit_cost = 0`.
- Update `defaultIdPackages()` so `subtitle` holds clean **Use-Case Tags** (`Starter Mix`, `Job Seeker / Student`, `US Visa / PRC / Resume`, `DFA / Visa / Local`, `Bulk Value Pack`, `PRC / Board Exam`).
- Support optional `cost_override: bool` per package inside `id_packages` JSON (100% backward-compatible, zero migration needed).

### `UX-2` — Complete Owner Configurator Redesign (`resources/views/pages/owner/rush-id-photo.blade.php`)
1. **Header, Tabs & Dirty Bar:**
   - Remove `"Tier 1 Flagship"` badge pill.
   - Move global **`Live on Online & POS` Toggle Switch** to the top header beside **`Open Counter Studio ↗`**.
   - Clean icon + label tabs without step numbers: `ID Packages`, `Print Sizes & Bulk`, `Photo Paper & BOQ`, `Studio Edits & DPI`.
   - Track `is_dirty` state + `discardChanges()` powering a **Floating Bottom Unsaved-Changes Bar** (`Discard` / `Save Changes`) only visible when dirty.
2. **Tab: `ID Packages` (Master-Detail Split View):**
   - **Left Pane:** Flat border-divided list (`Packages (N)`), ghost `Reset PH Defaults`, tinted primary `+ New Package`, per-row Move Up / Down (`↑`/`↓`) reorder controls (plus optional drag handle), package name + use-case tag, auto-generated color-coded cut mix chips, `4R`/`A4` badge, right-aligned `tabular-nums` price, Peso + `%` margin pill (**Green ≥ 40%**, **Amber 15–39%**, **Red < 15%**), and accessible **Active Toggle Switch**.
   - **Right Pane (Sticky Editor):**
     - Package title + `⋮` overflow menu (`Duplicate Package`, `Delete Package` with safe confirmation / undo).
     - **Live Proportional SVG Gang-Sheet Visualizer (Alpine + exact shelf packer matching `RushIdPhotoPricingService`):**
       - Color-coded packed cut blocks (`2x2` blue, `1x1` emerald, `Passport` violet, `1.5x1.5` sky) on `4R` (`4×6"`) or `A4` (`8.27×11.69"`).
       - **Sheet Utilization Progress Bar** (`83% full — room for 4 more 1×1s`).
       - **Hard Red Overflow Warning Banner** if `sheetsNeeded > 1` with 1-click **`Switch to A4`** button.
     - **Compact Steppers (`−` `N` `+`) + Quick Increment Chips (`+2`, `+4`)** with `0`-state rows dimmed to 50% opacity.
     - `rounded-lg` inputs, `₱`-prefixed right-aligned `Retail Price`, **Auto BOQ Cost readout** (`Auto from BOQ: ₱8.00` with `✎ Override` toggle & `Use BOQ` reset), and live Profit & Margin health strip.
   - **Compact Custom Mix Strip** beneath the package list.
3. **Tab: `Print Sizes & Bulk`:**
   - Flat, scannable `rounded-lg` pricing ledger with `₱` prefixes, right-aligned `tabular-nums`, proper Toggle Switches, live per-piece **BOQ Cost & % Margin** badge (accounting for `units_per_sheet`), and a live **Bulk Discount Example Preview**.
4. **Tab: `Photo Paper & BOQ`:**
   - Border-divided finish rows with live available stock counts and a **Live Sheet Material Cost Readout (`4R: ₱X.XX · A4: ₱Y.YY`)** showing how BOQ feeds Tab 1 & Tab 2 margins.
5. **Tab: `Studio Edits & DPI`:**
   - Grouped `₱`-prefixed right-aligned `tabular-nums` inputs (`rounded-lg`) + PH/International ID standards reference table.

### `UX-3` — Counter Rush ID Studio Above-the-Fold & Clipboard Paste (`resources/views/pages/owner/rush-id-studio.blade.php`)
- Add **Top Quick-Preset Bar** (`Pkg A`–`Pkg F`, `Custom Mix`, `Photo Prints`) above the split workspace so operators switch packages in 1 click without scrolling.
- Add **Drag-and-Drop** onto the crop canvas AND global **`Ctrl+V` / `Cmd+V` Clipboard Image Paste** (pasting portraits directly from Messenger / Viber / Facebook at the shop counter).
- Add **Live Sheet Utilization %** badge next to the 300 DPI preview + 1-click **Rotate 90°** & **Auto-Brighten (+10%)** controls.
- Keep both the Cropper and Live 300 DPI Gang-Sheet Preview cleanly above the fold on `1440×900`.

### `UX-4` — Customer Order Wizard Alignment & Full Verification (`resources/views/pages/customer/rush-id-order-wizard.blade.php`)
- Remove redundant `"Configure Order"` pill in the header.
- Render auto-generated **Cut Mix chips** + optional **Use-Case Tag** on package cards.
- Upgrade **Custom ID Mix** to tactile `−` / `+` steppers with dimmed zero-states and live **Sheet Fit / Utilization Indicator**.
- Enforce `rounded-lg` inputs and `tabular-nums` consistently.
- Extend `tests/Feature/RushIdPhotoServiceModuleTest.php` for BOQ auto-costing, package reorder/duplicate/delete, and override persistence.
- Run full verification (`./vendor/bin/sail bin pint --dirty`, `./vendor/bin/sail composer test`, `./vendor/bin/sail npm run build`, and Playwright Chromium live QA at `1440×900` + `390×844` with visual screenshot inspection).

---

## 4. Two Quick Decisions to Confirm Before Executing `UX-1`

1. **Package Reordering:** Native accessible **Move Up / Move Down (`↑`/`↓`)** controls + subtle drag handle (recommended, works on both desktop and counter touchscreens with zero extra dependencies).
2. **Scope & Margin Thresholds:** Execute all 4 packages (`UX-1`–`UX-4`) together on `feat/rush-id-photo-printing`, using **Green ≥ 40%**, **Amber 15%–39%**, **Red < 15%** margin health thresholds.
