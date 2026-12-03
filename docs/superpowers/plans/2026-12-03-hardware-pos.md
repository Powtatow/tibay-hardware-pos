# Tibay Hardware POS Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> **Do not start building until the user says "build".** This plan is approved planning only.
> **Execution method chosen (2026-12-03):** Native — built in one session with superpowers:executing-plans, one whole-branch review at the end.

**Goal:** A multi-branch hardware store POS web app (2 branches, 3 roles) with sales, discounts, returns with approval, stock transfers, a stock diary, reports and Excel export.

**Architecture:** One Laravel app with the official React starter kit (Inertia + React + TypeScript + Tailwind + shadcn/ui). One database; every branch-owned row has `branch_id` and the server filters by the user's branch. All stock changes go through one `StockService` inside database transactions with row locks; every change writes an immutable `stock_logs` row.

**Tech Stack:** Latest stable Laravel + React starter kit, PHP via Laravel Herd (Windows), SQLite (local), Pest, maatwebsite/excel (or CSV fallback, Task 12).

**Spec:** `docs/superpowers/specs/2026-12-03-hardware-pos-design.md` — read it alongside this plan.
**Designs:** https://claude.ai/artifact/DWj8ZUQKoX2nih77osVP6C — match these screens.

## Global Constraints

- Free tools only. No paid services. No real GCash connection (reference number only).
- Store: **Tibay Hardware**; branches **Tagum** (receipt prefix `A`) and **Panabo** (prefix `P`). Receipt numbers look like `A-000123`.
- Roles: `owner` (all branches, `branch_id` null), `manager` (one branch), `cashier` (one branch). Permission table: spec §6.2. Every rule is checked on the server (policies), never only by hiding buttons.
- Money is stored as integer **centavos**. Display as `₱3,773.30`.
- Quantities are stored as integer **thousandths of the base unit** (`2.5 m` → `2500`). *(Builder call: avoids float errors while allowing decimals, per spec §6.3.)*
- Stock can never go below zero; a change that would is refused with message `Not enough stock: {product} has {qty} {unit} left.`
- `stock_logs` rows are never updated or deleted.
- Timezone `Asia/Manila` for "same day" (void) and "7 days" (returns).
- Discount limits: cashier ≤ 5%, manager ≤ 15%, owner any. A peso discount is converted to % of subtotal for the check.
- Returns: within 7 days of `sold_at`, need manager/owner approval; Good items return to stock, Damaged items do not.
- Receipt footer text: `Returns within 7 days with this receipt.` and `THIS IS NOT AN OFFICIAL RECEIPT`.
- Light and dark mode; responsive at 375px width (owner/manager screens one column; cashier screen stacks).
- Users are deactivated (`active=false`), never deleted.
- Sale items copy the unit price at time of sale.

## Review Focus

1. **Two cashiers sell the last units at the same moment** → only one succeeds; the other gets the not-enough-stock message. (Task 3 locks the row; Task 6 test sells after stock is used up.)
2. **Unit conversion with decimals** (sell 2.5 m of wire; sell 1 box = 25 kg nails) → exact counts, no rounding drift. (Task 3 + Task 6 tests.)
3. **Odd discounts** (discount bigger than subtotal, negative, peso amount over the % limit) → refused with a clear message. (Task 6 tests.)
4. **Second return on the same sale** → can't return more than bought minus already-returned; total refunds never exceed what was paid after discount. (Task 8 tests.)
5. **Dates around midnight Manila time / backdated paper sales** → void allowed only on the Manila calendar day of the sale; paper sale date can't be in the future. (Task 7 + Task 11 tests.)

---

## File Structure

```
app/Enums/Role.php, StockReason.php, PaymentMethod.php, SaleStatus.php, ReturnStatus.php, TransferStatus.php, ItemCondition.php
app/Support/Money.php, Qty.php
app/Exceptions/InsufficientStock.php, SaleRuleViolation.php
app/Models/Branch, Category, Product, ProductUnit, Stock, Sale, SaleItem, SaleReturn, ReturnItem, Transfer, TransferItem, StockAdjustment, StockLog, User (modify)
app/Models/Concerns/BelongsToBranch.php          (global scope + helpers)
app/Services/StockService.php, SaleService.php, ReturnService.php, TransferService.php
app/Policies/*Policy.php                          (one per model with rules)
app/Http/Middleware/RequireRole.php
app/Http/Controllers/{Dashboard,Pos,Sale,Receipt,PaperSale,Return,Product,Stock,Adjustment,Transfer,Diary,Report,User}Controller.php
app/Exports/SalesReportExport.php
database/migrations/*                              (one per table)
database/seeders/DemoSeeder.php
resources/js/pages/{dashboard, pos/index, sales/index, sales/show, sales/receipt, sales/paper, returns/index, returns/create, returns/show, products/index, products/form, stock/adjust, transfers/index, transfers/create, transfers/show, diary/index, reports/index, users/index}.tsx
resources/js/components/{line-chart, status-chip, money, qty-input, branch-switch}.tsx
resources/css/app.css                              (design tokens, light + dark)
tests/Feature/... and tests/Unit/...               (named per task)
```

---

### Task 0: Tools and empty project

**Files:**
- Create: Laravel project in `hardware-pos/` (keep `docs/`)

- [ ] **Step 1: Check tools.** Run `php -v`, `composer -V`, `node -v`, `npm -v`, `git --version`, `laravel --version`. Expected: each prints a version. Missing → install Laravel Herd (gives PHP + Composer + `laravel`), Node LTS, Git. Ask the user before installing anything.
- [ ] **Step 2: Create project.** Move `hardware-pos/docs` to a temp folder, run `laravel new hardware-pos` choosing the **React** starter kit, **Pest**, **SQLite**; move `docs/` back. Expected: `hardware-pos/artisan` exists.
- [ ] **Step 3: Set `APP_TIMEZONE=Asia/Manila`, `APP_NAME="Tibay Hardware POS"`** in `.env` and `.env.example`; `config/app.php` reads them.
- [ ] **Step 4: Verify.** Run `php artisan test` → PASS (starter tests). Run `composer run dev`, open `http://localhost:8000`, see the starter welcome page.
- [ ] **Step 5: Record versions** of Laravel, PHP, Node, React in `README.md` (one line each).
- [ ] **Step 6: Commit** `chore: create Laravel React starter project`.

### Task 1: Database tables, enums, models

**Files:**
- Create: migrations for `branches, categories, products, product_units, stocks, sales, sale_items, returns, return_items, transfers, transfer_items, stock_adjustments, stock_logs`; modify `users` (add `role`, `branch_id`, `active`)
- Create: `app/Enums/*`, `app/Models/*`, `app/Support/Money.php`, `app/Support/Qty.php`
- Test: `tests/Unit/MoneyTest.php`, `tests/Unit/QtyTest.php`, `tests/Feature/SchemaTest.php`

**Interfaces:**
- Produces:
  - `enum Role: string { Owner='owner'; Manager='manager'; Cashier='cashier' }`
  - `enum StockReason: string { Sale='sale'; Void='void'; TransferOut='transfer_out'; TransferIn='transfer_in'; TransferCancel='transfer_cancel'; Adjustment='adjustment'; PaperSale='paper_sale'; ReturnGood='return_good'; ReturnDamaged='return_damaged' }`
  - `enum PaymentMethod: string { Cash='cash'; Gcash='gcash' }`, `SaleStatus { Completed, Voided }`, `ReturnStatus { Waiting, Approved, Rejected }`, `TransferStatus { InTransit, Received, Cancelled }`, `ItemCondition { Good, Damaged }` (string-backed, snake_case values)
  - `Money::format(int $centavos): string`, `Money::fromInput(string $pesos): int`
  - `Qty::fromInput(string $decimal): int` (thousandths, max 3 decimals), `Qty::format(int $milli): string` (trims trailing zeros, thousands separator)
  - Columns exactly as spec §8, with these changes: money columns are `unsignedBigInteger` centavos; quantity columns are `bigInteger` thousandths; `product_units.factor` is `unsignedBigInteger` thousandths of base unit (`box = 25 kg` → `25000`); `stocks` unique on `(product_id, branch_id)`; `stock_logs` has no `updated_at`.
  - Model `SaleReturn` uses table `returns`.

- [ ] **Step 1: Write failing tests**
  - `it('formats centavos as pesos')`: `Money::format(377330)` → `'₱3,773.30'`; `Money::format(0)` → `'₱0.00'`.
  - `it('parses peso input')`: `Money::fromInput('3,773.30')` → `377330`; `'abc'` throws `InvalidArgumentException`.
  - `it('stores decimals as thousandths')`: `Qty::fromInput('2.5')` → `2500`; `Qty::fromInput('0.001')` → `1`; `Qty::fromInput('1.0005')` throws; `Qty::fromInput('-1')` throws.
  - `it('formats thousandths')`: `Qty::format(1240000)` → `'1,240'`; `Qty::format(2500)` → `'2.5'`.
  - `it('refuses a second stock row for the same product and branch')`: inserting duplicate `(product_id, branch_id)` throws `QueryException`.
- [ ] **Step 2: Run** `php artisan test --filter="Money|Qty|Schema"` → FAIL.
- [ ] **Step 3: Implement** enums, `Money`, `Qty`, migrations, models with `casts()` for enums and relations (`Product hasMany ProductUnit`, `Sale hasMany SaleItem`, etc.).
- [ ] **Step 4: Run** same filter → PASS.
- [ ] **Step 5: Commit** `feat: schema, enums, money and quantity helpers`.

### Task 2: Roles, branch filter, permissions

**Files:**
- Create: `app/Models/Concerns/BelongsToBranch.php`, `app/Http/Middleware/RequireRole.php`, `app/Policies/{Sale,SaleReturn,Product,Stock,Transfer,User}Policy.php`
- Modify: `app/Models/User.php`, `routes/web.php`, `bootstrap/app.php`
- Test: `tests/Feature/AccessTest.php`

**Interfaces:**
- Produces:
  - `User::isOwner(): bool`, `User::canSeeBranch(Branch|int $branch): bool`, `User::discountLimitBasisPoints(): ?int` (cashier 500, manager 1500, owner null)
  - Trait `BelongsToBranch`: global scope that filters by `auth()->user()->branch_id` unless owner; `scopeForBranch(Builder, ?int)` for owner filters.
  - Middleware alias `role` used as `->middleware('role:owner,manager')`.
  - Inactive users can't log in (login fails with `This account is turned off. Ask the owner.`).

- [ ] **Step 1: Write failing tests**
  - `it('stops a cashier from opening owner and manager pages')`: cashier GET `/reports`, `/users`, `/transfers`, `/stock/adjust` → 403.
  - `it('hides the other branch from a manager')`: Panabo manager GET `/sales/{tagumSaleId}` → 404; product stock list only contains Panabo stock rows.
  - `it('lets the owner see both branches')`: owner GET `/sales?branch=all` includes Tagum and Panabo sales.
  - `it('blocks inactive users from logging in')`.
- [ ] **Step 2: Run** `php artisan test --filter=AccessTest` → FAIL.
- [ ] **Step 3: Implement** trait, middleware, policies (rules from spec §6.2), register routes with placeholder controllers returning Inertia pages.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat: roles, branch filter and permissions`.

### Task 3: StockService (the only way stock changes)

**Files:**
- Create: `app/Services/StockService.php`, `app/Exceptions/InsufficientStock.php`
- Test: `tests/Feature/StockServiceTest.php`

**Interfaces:**
- Produces:
  - `StockService::change(Product $product, Branch $branch, int $deltaMilli, StockReason $reason, User $by, ?Model $ref = null, ?string $note = null): StockLog` — must be called inside `DB::transaction`; locks the `stocks` row with `lockForUpdate()` (creates it at 0 if missing); throws `InsufficientStock` if the result < 0; writes `stock_logs` with `change`, `balance_after`, `ref_type`, `ref_id`.
  - `StockService::logOnly(Product, Branch, StockReason, User, ?Model $ref, int $qtyMilli): StockLog` — change 0, used for damaged returns.

- [ ] **Step 1: Write failing tests**
  - `it('adds and removes stock and writes a diary row')`: start 0, `+142000` then `-10000` → stock `132000`; 2 logs, last `balance_after = 132000`.
  - `it('refuses to go below zero and changes nothing')`: stock `5000`, change `-6000` throws `InsufficientStock`; stock still `5000`; no new log.
  - `it('handles decimal quantities exactly')`: stock `1240000`, change `-2500` → `1237500`.
  - `it('never lets diary rows be edited')`: updating or deleting a `StockLog` throws `LogicException` (model `updating`/`deleting` events).
- [ ] **Step 2: Run** `--filter=StockServiceTest` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat: stock service with locking and diary`.

### Task 4: Look and layout (design tokens, menu, dark mode)

**Files:**
- Modify: `resources/css/app.css`, starter `app-sidebar.tsx`, `app-layout.tsx`, `resources/views/app.blade.php` (fonts)
- Create: `resources/js/components/{status-chip, money, branch-switch}.tsx`
- Test: `tests/Feature/LayoutTest.php`

**Interfaces:**
- Produces: CSS variables matching the design (`--bg, --surface, --surface-2, --line, --line-strong, --grid, --ink, --ink-2, --muted, --accent #F2B807, --on-accent, --ok-bg/fg, --warn-bg/fg, --bad-bg/fg, --info-bg/fg, --line-tagum, --line-panabo`) with light and `.dark` values copied from the design artboards; mapped into the shadcn theme variables. Fonts: Archivo (headings, big numbers), Inter (text), JetBrains Mono (codes, receipt).
- `<StatusChip tone="ok|warn|bad|info|off">`, `<Money centavos={n} />`.
- Sidebar items per role exactly as the design's menu component (Dashboard, Sell, Sales, Returns, Products, Transfers, Stock diary, Reports, Users); badge counts for waiting returns and incoming transfers come from a shared Inertia prop `alerts: { returnsWaiting: number, transfersIncoming: number }`.
- Dark mode: reuse the starter kit's appearance setting (light/dark/system); add the moon toggle button to the page header.

- [ ] **Step 1: Write failing test** `it('shares alert counts with every page')`: manager with 1 waiting return → Inertia prop `alerts.returnsWaiting === 1`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** tokens, fonts, sidebar, header toggle, shared prop in `HandleInertiaRequests`.
- [ ] **Step 4: Run** → PASS. Open the app at 375px and 1280px width in light and dark; menu stacks on phone, no sideways page scroll.
- [ ] **Step 5: Commit** `feat: Tibay look, menu and dark mode`.

### Task 5: Products, units, stock page, demo data

**Files:**
- Create: `ProductController`, `StockController`, pages `products/index.tsx`, `products/form.tsx`, `database/seeders/DemoSeeder.php`
- Test: `tests/Feature/ProductTest.php`, `tests/Feature/DemoSeederTest.php`

**Interfaces:**
- Consumes: `StockService::change` (seeder starting stock uses `StockReason::Adjustment`, note `Opening stock`).
- Produces: routes `products.index|create|store|edit|update`; product form saves base unit + extra units (`name`, `factor`, `price`); list shows both branches' stock for owner, own branch for others; low stock = `quantity <= low_stock_level`, shown red.
- Demo data (spec §10): 2 branches, owner `ramon@tibay.test`, managers `ana@tibay.test` (Tagum) and `carlo@tibay.test` (Panabo), cashiers `liza@tibay.test`, `mark@tibay.test` (Tagum), `jun@tibay.test` (Panabo), all password `password`; ~300 products across 8 categories; 60 days of sales (created through `SaleService` once Task 6 exists — until then seeder only does products and stock), a few transfers and adjustments. Demo logins listed in README.

- [ ] **Step 1: Write failing tests**
  - `it('lets the owner add a product with a box unit')`: POST product `Common Nails 2"`, base `kilo`, price `9500`, unit `box` factor `25000` price `225000` → 1 product, 1 unit.
  - `it('stops a manager from editing prices')` → 403.
  - `it('refuses a unit factor of zero or less')` → validation error on `units.0.factor`.
  - `it('seeds a working demo store')`: `DemoSeeder` → 2 branches, 6 users, ≥ 300 products, every product has a stock row in both branches.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement** to match design screen 6. **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat: products, units, stock list, demo data`.

### Task 6: Selling (cashier screen, discounts, receipt)

**Files:**
- Create: `app/Services/SaleService.php`, `app/Exceptions/SaleRuleViolation.php`, `PosController`, `ReceiptController`, pages `pos/index.tsx`, `sales/receipt.tsx`, components `qty-input.tsx`
- Test: `tests/Feature/Sales/CompleteSaleTest.php`

**Interfaces:**
- Consumes: `StockService::change`, `User::discountLimitBasisPoints()`.
- Produces:
  - `SaleService::complete(User $cashier, Branch $branch, array $lines, PaymentMethod $method, ?int $cashGivenCentavos, ?string $gcashRef, ?array $discount, ?CarbonImmutable $soldAt = null, bool $isPaper = false): Sale`
    - `$lines`: `[['product_id' => int, 'product_unit_id' => ?int, 'qty' => string]]` (`null` unit = base unit)
    - `$discount`: `['type' => 'percent'|'amount', 'value' => string, 'reason' => string]`
    - One transaction: compute line totals (`price × qty`, rounded half-up to centavos), subtotal, discount, total; check discount limit; lock branch row and take next receipt number (`A-000124`); create sale + items (copy `unit_name`, `factor`, `unit_price`); `StockService::change(-qty×factor)` per line with `StockReason::Sale` (or `PaperSale`).
    - Cash: `cash_given >= total` else `SaleRuleViolation('Cash given is less than the total.')`; change stored. GCash: `gcash_ref` required.
  - Routes: `pos.index` (GET), `sales.store` (POST → redirect to `sales.receipt`), `sales.receipt` (print-friendly page; browser print).

- [ ] **Step 1: Write failing tests** (values from the design's sample cart)
  - `it('completes the sample sale')`: 10 bag cement @26500, 2 kg nails @9500, 4 pc PVC @12000, 15 m wire @3800, discount 3% `suki`, cash 400000 → subtotal `389000`, discount `11670`, total `377330`, change `22670`; receipt `A-000001`; cement stock down `10000`.
  - `it('takes 25 kg off when a box of nails is sold')`: 1 box → nails stock down `25000`.
  - `it('sells 2.5 m of wire')`: qty `'2.5'` @3800 → line `9500`, stock down `2500`.
  - `it('refuses a sale that would go below zero')`: stock 9 sheets, sell 10 → `InsufficientStock`; no sale row; receipt counter unchanged.
  - `it('lets the second sale fail when the first used up the stock')`: stock 5, sale A qty 5 ok, sale B qty 1 → `InsufficientStock`.
  - `it('enforces discount limits')`: cashier 6% → `SaleRuleViolation('Discount is over your limit of 5%.')`; manager 15% ok; manager 16% refused; owner 40% ok.
  - `it('checks a peso discount against the percent limit')`: cashier, subtotal `100000`, amount `₱60` (6%) → refused.
  - `it('refuses odd discounts')`: negative → refused; amount > subtotal → refused; percent > 100 → refused.
  - `it('refuses cash less than total')` and `it('needs a GCash reference')`.
  - `it('numbers receipts per branch')`: one Tagum + one Panabo sale → `A-000001`, `P-000001`.
  - `it('keeps old receipts unchanged after a price change')`: sell cement @26500, change price to 27000 → old sale item `unit_price` still `26500`.
- [ ] **Step 2: Run** `--filter=CompleteSaleTest` → FAIL. **Step 3: Implement** service, then the screen to match design screen 3 and receipt to match screen 4 (footer text from Global Constraints). Barcode scanner = keyboard input into the search box; Enter adds the exact barcode match. **Step 4: Run** → PASS.
- [ ] **Step 5:** Update `DemoSeeder` to create 60 days of sales through `SaleService`. Run `php artisan migrate:fresh --seed` → no errors.
- [ ] **Step 6: Commit** `feat: cashier screen, discounts and receipt`.

### Task 7: Sales list and void

**Files:**
- Create: `SaleController` (index, show, void), pages `sales/index.tsx`, `sales/show.tsx`
- Test: `tests/Feature/Sales/VoidSaleTest.php`

**Interfaces:**
- Produces: `SaleService::void(Sale $sale, User $by, string $reason): Sale` — manager/owner only; same Manila calendar day as `sold_at`; status `voided`, `void_reason`, `voided_by`; stock back per item with `StockReason::Void`. Voided sales stay listed, marked `VOIDED`.

- [ ] **Step 1: Write failing tests**
  - `it('puts stock back when a sale is voided')`.
  - `it('refuses to void a sale from yesterday')`: sale at `2026-12-02 23:59 Asia/Manila`, void at `2026-12-03 00:01` → refused `A sale can only be voided on the day it was made.`
  - `it('stops a cashier from voiding')` → 403. `it('needs a reason')` → validation error. `it('refuses to void twice')`.
- [ ] **Step 2–4:** Run → FAIL, implement, run → PASS.
- [ ] **Step 5: Commit** `feat: sales list and same-day void`.

### Task 8: Returns with manager/owner approval

**Files:**
- Create: `app/Services/ReturnService.php`, `ReturnController`, pages `returns/index.tsx`, `returns/create.tsx`, `returns/show.tsx`
- Test: `tests/Feature/Returns/ReturnFlowTest.php`

**Interfaces:**
- Consumes: `StockService::change`, `StockService::logOnly`.
- Produces:
  - `ReturnService::request(Sale $sale, User $by, array $items, string $reason): SaleReturn` — `$items`: `[['sale_item_id' => int, 'qty' => string, 'condition' => 'good'|'damaged']]`. Checks: sale completed (not voided), within 7 days, qty ≤ sold − already returned (approved + waiting). Computes `refund_line = round_half_up(line_total × returned_qty / sold_qty × total / subtotal)`; caps the return's refund so all returns on the sale never exceed `sale.total`. No stock change.
  - `ReturnService::approve(SaleReturn $r, User $by, PaymentMethod $refundMethod, ?string $gcashRef): SaleReturn` — manager (own branch) or owner; status `approved`; Good items `StockService::change(+qty×factor, ReturnGood)`; Damaged items `logOnly(ReturnDamaged)`.
  - `ReturnService::reject(SaleReturn $r, User $by, string $note): SaleReturn` — note required.
  - Approval screen must match design screen 5 and work at 390px width.

- [ ] **Step 1: Write failing tests**
  - `it('changes nothing until approved')`: request → stock unchanged, status `waiting`.
  - `it('returns good items to stock and logs damaged ones')`: design example (6 elbows good @1500, 1 paint can damaged @68000) → refund `77000`; elbows stock +6000; paint stock unchanged; one `return_damaged` log.
  - `it('refunds the discounted price')`: sale subtotal `100000`, 10% discount, return the whole single line → refund `90000`.
  - `it('blocks returning more than was bought, counting earlier returns')`: bought 6, approved return 4, new request 3 → refused `Only 2 left to return for PVC Elbow 1/2".`
  - `it('blocks returns after 7 days')`: sold `2026-11-25 10:00`, request `2026-12-03 10:01` → refused.
  - `it('stops a cashier from approving')` → 403; `it('stops the other branch manager from approving')` → 404.
  - `it('needs a note to reject')`.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: returns with approval`.

### Task 9: Stock transfers

**Files:**
- Create: `app/Services/TransferService.php`, `TransferController`, pages `transfers/index.tsx`, `transfers/create.tsx`, `transfers/show.tsx`
- Test: `tests/Feature/Transfers/TransferFlowTest.php`

**Interfaces:**
- Produces:
  - `TransferService::send(Branch $from, Branch $to, array $items, User $by): Transfer` — `$items`: `[['product_id' => int, 'product_unit_id' => ?int, 'qty' => string]]`; stores base-unit qty; `TransferOut` per item; status `in_transit`; `$from !== $to`.
  - `TransferService::receive(Transfer $t, User $by): Transfer` — only the receiving branch's manager or owner; `TransferIn` per item; status `received`.
  - `TransferService::cancel(Transfer $t, User $by): Transfer` — only sending branch manager or owner, only while `in_transit`; `TransferCancel` puts stock back.
  - Each method is one transaction; screen matches design screen 7 (steps Sent → On the way → Received, "Panabo now / After receive" columns).

- [ ] **Step 1: Write failing tests**
  - `it('moves stock from Tagum to Panabo in two steps')`: send 30 bags → Tagum −30000, Panabo unchanged; receive → Panabo +30000.
  - `it('returns stock when cancelled')`.
  - `it('changes nothing if one item is short')`: send cement 30 (ok) + plywood 50 (only 9) → `InsufficientStock`; cement stock unchanged; no transfer row.
  - `it('refuses receive twice, cancel after receive, and sending to the same branch')`.
  - `it('lets only the receiving side receive')`: Tagum manager receive → 403.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: stock transfers`.

### Task 10: Stock adjustments and stock diary

**Files:**
- Create: `AdjustmentController`, `DiaryController`, pages `stock/adjust.tsx`, `diary/index.tsx`
- Test: `tests/Feature/AdjustmentTest.php`

**Interfaces:**
- Produces: adjustment form (`product_id`, `qty` signed decimal, `reason` damaged|lost|recount|other, `note` required when other) → `StockAdjustment` row + `StockService::change(Adjustment)`. Diary page: filters product, branch (owner), reason, date range; read-only; paginated 50.

- [ ] **Step 1: Write failing tests** `it('adjusts stock with a reason')`, `it('needs a note for other')`, `it('stops a cashier')`, `it('shows only own branch diary to a manager')`.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: stock adjustments and diary`.

### Task 11: Paper-backup sales

**Files:**
- Create: `PaperSaleController`, page `sales/paper.tsx`
- Test: `tests/Feature/Sales/PaperSaleTest.php`

**Interfaces:**
- Consumes: `SaleService::complete(..., soldAt: $time, isPaper: true)`.
- Produces: manager/owner form like the cashier screen plus a date/time field; sale marked `From paper` in lists and receipt.

- [ ] **Step 1: Write failing tests** `it('records a paper sale with its real time')` (`is_paper` true, `sold_at` as entered, log reason `paper_sale`), `it('refuses a future time')`, `it('refuses a time older than 30 days')` *(builder call)*, `it('still refuses going below zero')`, `it('stops a cashier')`.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: paper-backup sales`.

### Task 12: Dashboard, reports, Excel export

**Files:**
- Create: `DashboardController`, `ReportController`, `app/Exports/SalesReportExport.php`, pages `dashboard.tsx`, `reports/index.tsx`, component `line-chart.tsx`
- Test: `tests/Feature/ReportTest.php`

**Interfaces:**
- Produces:
  - Dashboard props: per branch `{ salesToday, salesCount, lowStock, returnsWaiting }`, `attention[]` (waiting returns, incoming transfers, low-stock count), `last14[] = { date, tagum, panabo }` in centavos. Owner sees both, manager own branch. Chart: hand-made SVG line chart (no chart library) like design screen 2, with hover readout.
  - Reports (filters date range + branch): totals (sales, count, discounts, refunds), sales by branch, best sellers by amount (top 10), by cashier (count, amount, discounts), low-stock list, stock value (`cost × qty`), transfers list. Voided sales excluded; refunds subtracted only in the refunds total.
  - `GET /reports/export?from=&to=&branch=` downloads `.xlsx` (one sheet per section). If `maatwebsite/excel` doesn't install on this Laravel version, download `.csv` per section instead and note it in README.

- [ ] **Step 1: Write failing tests**
  - `it('totals sales and leaves out voided ones')`.
  - `it('ranks best sellers by amount')`.
  - `it('limits a manager to own branch numbers')`.
  - `it('downloads the report file')`: response 200, `Content-Disposition` contains `tibay-report`.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: dashboard, reports and export`.

### Task 13: Users (owner only)

**Files:**
- Create: `UserController`, page `users/index.tsx`
- Test: `tests/Feature/UserAdminTest.php`

**Interfaces:**
- Produces: owner can add user (name, email, role, branch required unless owner, temporary password), change role/branch, turn off/on. Can't turn off themself.

- [ ] **Step 1: Write failing tests** `it('adds a cashier to Panabo')`, `it('needs a branch for manager and cashier')`, `it('turns a user off instead of deleting')`, `it('stops the owner turning off their own account')`, `it('stops a manager')`.
- [ ] **Step 2–4:** FAIL → implement → PASS.
- [ ] **Step 5: Commit** `feat: user management`.

### Task 14: Finish — phone check, README, demo

**Files:**
- Modify: `README.md`

- [ ] **Step 1:** Run `php artisan test` → all PASS. Run `npm run build` → no errors. Run `php artisan migrate:fresh --seed` → no errors.
- [ ] **Step 2:** In the browser at 375px, 768px, 1280px, light and dark: every page readable, no sideways page scroll, wide tables scroll inside their box, cashier screen stacks.
- [ ] **Step 3:** README: what it is, screenshots, demo logins, how to run (`composer run dev`), versions, the outage plan, "not an official receipt" note, known limits (no offline mode, full-receive transfers only).
- [ ] **Step 4: Commit** `docs: README and demo`.
- [ ] **Step 5:** Ask the user before any hosting or tunnel. If a tunnel is used for a demo: `APP_DEBUG=false`, demo data only.
