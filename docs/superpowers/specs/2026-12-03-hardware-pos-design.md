# Hardware Store POS — Design (Plan)

Status: PLAN APPROVED, DESIGNS APPROVED (2026-12-03). Designs: https://claude.ai/artifact/DWj8ZUQKoX2nih77osVP6C (8 screens + dark mode). Next: build plan. Nothing is built yet; build starts only when the user says so.
Date: 2026-12-03

---

## 1. The whole thing in one minute

We are making a **web app** for a made-up hardware store that has **2 shops (branches)**.

- **Laravel** is the back room: it keeps the notebook (database) and checks who is allowed to do what.
- **React** is the front counter: the screens people click.
- People log in. The **owner** sees both shops. A **manager** runs one shop. A **cashier** only sells.
- The cashier scans or searches items, takes cash or GCash, and prints a receipt. Stock goes down by itself.
- A manager can **send stock to the other shop**. The app takes it out of one shop and puts it into the other safely, so nothing ever "disappears".
- Every change to stock is written in a **diary** (who, when, why).
- The owner sees **reports** and can download them as Excel.

## 2. Why we are building it

A **portfolio showpiece**. The user already has a car rental app (React + Supabase) and a meat shop counter app. This project must show things those don't:

1. Their own backend written in Laravel (API, validation, login, permissions), not Supabase.
2. Many branches with separate stock and separate permissions.
3. Safe multi-step data changes (database transactions) — the stock transfer.
4. Roles and permissions (owner / manager / cashier).
5. An audit trail (stock diary).
6. Reports with Excel export.

Success = a reviewer opens it, logs in as each role, makes a sale, sends stock between shops, and sees the reports — and it all just works and looks modern.

## 3. Goals, non-goals, anti-goals

**Goals (version 1)**
- 2 branches, 3 roles, login.
- Products with units (piece, box, meter, kilo, bag) and unit conversion (1 box = 100 pcs).
- Stock per branch, low-stock warning.
- Cashier screen (POS): barcode/search, cart, cash or GCash, change, browser-printed receipt.
- Stock transfer between branches (send, then receive).
- Stock adjustments (damaged, lost, recount) with a reason.
- Stock diary for every change.
- Paper-backup entry: a manager can type in sales written on paper during an internet outage.
- Reports + Excel export.
- Realistic fake data (about 300 products, past sales).
- Tests for the important rules.

**Non-goals (not in version 1)**
- Offline mode (planned for version 2).
- Selling on credit (utang) and price quotations (version 2).
- Thermal printer drivers, cash drawer control.
- Supplier purchase orders, accounting, payroll.
- Real GCash payment connection (cashier only types the GCash reference number).
- Official BIR/VAT receipts.
- Mobile app.

**Anti-goals (would count as failure even if it "works")**
- Looks like "the meat shop again but bigger" — the branches, transfers and roles must be front and centre.
- Stock numbers that can go wrong (negative stock, items lost in a transfer, changes with no diary entry).
- Too big to finish. Version 1 must be finishable; everything extra waits for version 2.

## 4. Constraints

- **Free tools only**: Laravel, React, PHP (via Laravel Herd, free), Node, Git, SQLite. Hosting online is optional and may have limits; screenshots + demo video on GitHub is the free fallback.
- Built and run on Windows.
- For the 2 shops and the owner (anywhere) to use it, the app must be **hosted online**. While building, it runs only on this PC (others on the same WiFi can reach it at most).
- It's a web app, so it needs internet. Outage plan for version 1: backup pocket WiFi/hotspot, and paper sales typed in later (see feature 6.9).
- Look: modern, clean app style (same direction the user liked for the rentals app).
- **Light and dark mode** (user request, 2026-12-03): a switch in the page header; the choice is saved per user. The first visit follows the device setting. Printed receipts stay white.
- **Responsive**: works on PC, tablet and phone. Owner/manager screens (dashboard, returns approval, reports) must be comfortable on a phone; the cashier screen is made for PC or tablet and still works on a phone, stacked.

## 5. Approaches (how React and Laravel connect)

| Way | What it is | Good | Bad |
|---|---|---|---|
| **A. Laravel + React starter kit (Inertia)** — PICKED | One project, one folder. Laravel sends the data straight to React pages. | Login already built. Simplest. Learn Laravel without fighting two apps. | Harder to add a phone app later. |
| B. Separate React app + Laravel API (Sanctum) | Two projects that talk over an API. | Teaches REST APIs. Ready for a phone app later. | About double the setup work; login is harder. |
| C. Installed desktop app (Electron) | Program installed on each PC. | Can work offline. | Shops can't share one stock notebook easily; not what React/Laravel are for. |

Picked **A** because it's the fastest path to a finished, working showpiece, and a phone app is not a goal.

## 6. Features in detail

### 6.1 Branches
- Made-up store: **Tibay Hardware** (placeholder name, can change later).
- Two branches: **Tibay Hardware – Tagum** (main) and **Tibay Hardware – Panabo**.
- Each branch has: name, address, phone, its own receipt number counter.

### 6.2 People and roles

| Can do | Owner | Manager | Cashier |
|---|---|---|---|
| See both branches | Yes | No (own only) | No (own only) |
| Sell (POS) | Yes | Yes | Yes |
| Void a sale (same day) | Yes | Yes (own branch) | No |
| Give a discount | Any amount | Up to 15% | Up to 5% |
| Ask for a return | Yes | Yes | Yes |
| Approve / reject a return | Yes | Yes (own branch) | No |
| Add/edit products and prices | Yes | No | No |
| See stock | Yes | Own branch | Own branch (read only) |
| Adjust stock (damaged/lost/recount) | Yes | Own branch | No |
| Send / receive transfers | Yes | Own branch | No |
| Enter paper-backup sales | Yes | Own branch | No |
| Reports + Excel | All | Own branch | No |
| Manage users | Yes | No | No |

The server checks every one of these rules (Laravel policies). Hiding a button on screen is not enough.

### 6.3 Products and units
- A product has: name, SKU, barcode (optional), category, **base unit**, selling price, cost price, low-stock level, active/inactive.
- **Base unit** = the smallest unit we count in (piece, meter, kilo, bag).
- **Extra selling units** with conversion: e.g. nails base unit = piece, also sold as "box = 100 pcs". Each extra unit can have its own price (a box is usually cheaper per piece).
- Stock is always stored in the base unit. Selling 1 box of nails takes away 100 pieces.
- Quantities allow decimals (e.g. 2.5 meters of wire).
- Sizes (pipe 1/2", 3/4", 1") are **separate products** that share a category. *(My call: simpler than a variants system, still looks fine.)*

### 6.4 Stock
- One stock count per product per branch.
- **Stock can never go below zero.** A sale or transfer that would make it negative is blocked with a clear message. *(My call.)*
- Low-stock items show in red and appear on the dashboard.

### 6.5 Cashier screen (POS)
- Search by name/SKU, or scan a barcode (a USB scanner acts like a keyboard — no special code).
- Pick the unit (piece/box) when a product has more than one.
- Cart: change quantity, remove item.
- Payment: **Cash** (type amount given → app shows change) or **GCash** (type the reference number).
- On "Complete sale": in one safe step, save the sale, take the stock out, write diary entries. If anything fails, nothing is saved.
- Receipt opens in a print-friendly page → browser print (or save as PDF). Not an official BIR receipt.
- Receipt number per branch, e.g. `A-000123`.

### 6.5a Discounts
- Common in PH hardware shops (suki/contractor discounts), so it's in version 1.
- Discount on the whole sale, as % or peso amount, with a short reason (e.g. "suki").
- Limits by role: cashier up to 5%, manager up to 15%, owner any amount. *(My call on the numbers.)* A bigger discount than the cashier's limit is done by a manager logging in at the counter.
- Receipt shows the discount line. Reports show total discounts given, per cashier.

### 6.5b Returns (need manager or owner approval)
1. Customer brings an item back with the receipt. The cashier finds the sale, picks the items and quantity, and types the customer's **reason**. Also picks the condition: **Good** (can be sold again) or **Damaged**.
2. The return becomes **Waiting for approval**. It shows on the manager's and owner's screens (and a badge on the dashboard). They can approve from any device, even the owner's phone from home.
3. Manager/owner reads the reason → **Approve** or **Reject** (reject needs a note).
4. On approve, in one safe step: refund is recorded (cash or GCash ref), Good items go back into stock, Damaged items are logged as damaged and don't go back into stock. Diary entries are written.
- Returns allowed within **7 days** of the sale. *(My call.)*
- Can't return more than was bought (counting earlier returns).
- Refund amount follows the price actually paid (after discount).

### 6.6 Void a sale
- Manager/owner only, same day only, must type a reason.
- Puts the stock back and writes diary entries. The sale stays in records marked "VOIDED".

### 6.7 Stock transfer between branches (the showpiece)
1. Manager of Shop A creates a transfer: items + quantities → **Send**. Stock leaves Shop A right away. Status: **In transit**.
2. Manager of Shop B sees it → **Receive**. Stock enters Shop B. Status: **Received**.
3. Shop A can **Cancel** while it's still in transit → stock returns to Shop A.
- Each step is one safe database step (all or nothing), with diary entries.
- Version 1: receive the full amount only. *(Partial/damaged receive = version 2.)*

### 6.8 Stock adjustments
- Manager/owner fixes a count with a reason: Damaged, Lost, Recount, Other (+ note).
- Written in the diary.

### 6.9 Paper-backup sales (internet outage plan)
- After an outage, a manager types in sales that were written on paper.
- Same as a normal sale, but they pick the real date/time and it's marked **"From paper"**.
- The no-negative-stock rule still applies. If the system count is too low (because the items really left the shop), the manager does a Recount adjustment first. *(My call.)*

### 6.10 Stock diary (audit trail)
- Every stock change saves: product, branch, change (+/−), new total, reason (sale, void, transfer out, transfer in, adjustment, paper sale), who, when, link to the sale/transfer.
- Nobody can edit or delete diary entries.

### 6.11 Reports
- Sales per day per branch (with a chart).
- Best-selling products.
- Low-stock list.
- Stock value per branch (cost × quantity).
- Transfers list.
- Filter by date range and branch; **Download Excel** button.

### 6.12 Dashboard (first page after login)
- Today's sales, number of sales, low-stock count, transfers waiting to be received.
- Owner sees both branches side by side.

## 7. Screens (what we will design next in artifacts)

1. Login
2. Dashboard (owner view + manager view)
3. Cashier screen (POS)
4. Receipt (print page)
5. Sales list + sale details (with Void)
6. Products list + Add/Edit product (with units)
7. Stock page (per branch, low-stock red)
8. Stock adjustment form
9. Transfers list + New transfer + Receive transfer
10. Stock diary
11. Reports
12. Users (owner only)
13. Paper-backup sale entry
14. Returns: request form (cashier) + waiting-approval list and approve/reject (manager/owner, phone-friendly)

Cashier screen must work well on a tablet as well as a PC.

## 8. Data tables (the notebooks)

- `branches` — id, name, address, phone, receipt_prefix, next_receipt_no
- `users` — id, name, email, password, role (owner/manager/cashier), branch_id (empty for owner), active
- `categories` — id, name
- `products` — id, category_id, sku, barcode, name, base_unit, price, cost, low_stock_level, active
- `product_units` — id, product_id, name (e.g. "box"), factor (e.g. 100), price
- `stocks` — id, product_id, branch_id, quantity *(unique per product+branch)*
- `sales` — id, branch_id, user_id, receipt_no, subtotal, discount_amount, discount_reason, total, payment_method, cash_given, change, gcash_ref, status (completed/voided), void_reason, voided_by, is_paper, sold_at
- `sale_items` — id, sale_id, product_id, unit_name, factor, quantity, unit_price, line_total
- `transfers` — id, from_branch_id, to_branch_id, status (in_transit/received/cancelled), created_by, received_by, sent_at, received_at
- `transfer_items` — id, transfer_id, product_id, quantity (base unit)
- `returns` — id, sale_id, branch_id, requested_by, reason, status (waiting/approved/rejected), decided_by, decision_note, refund_amount, refund_method, gcash_ref, requested_at, decided_at
- `return_items` — id, return_id, sale_item_id, quantity, condition (good/damaged), refund_line
- `stock_adjustments` — id, branch_id, product_id, change, reason, note, user_id
- `stock_logs` — id, product_id, branch_id, change, balance_after, reason, ref_type, ref_id, user_id, created_at

Money is stored as whole centavos (integers) so totals never get rounding errors. *(My call.)*

Two cashiers selling the last item at the same moment: the stock row is locked during the sale (`lockForUpdate`), so only one wins and the other gets "not enough stock". Same lock for the receipt number counter. Sale items keep the price at the time of sale, so changing a product price later never changes old receipts. Users are deactivated, never deleted, so old records keep their names.

## 9. Tools

- Laravel (current version) with the official **React starter kit** (Inertia, TypeScript, Tailwind, shadcn/ui components — all included).
- SQLite database for local work.
- **Pest** for tests.
- **maatwebsite/excel** for Excel export.
- A chart library for the reports (picked during design).
- Laravel Herd on Windows to run PHP.

## 10. Fake demo data

A script (seeder) creates: 2 branches, 1 owner + 1 manager + 1–2 cashiers per branch, ~300 products across categories (cement, nails, pipes, wires, paint, tools, plumbing, electrical), units and prices, starting stock, ~60 days of past sales, a few transfers and adjustments. Demo logins are listed in the README.

## 11. Tests that must exist

- Selling takes the right amount of stock out (including box → pieces).
- A sale that would make stock negative is blocked.
- Voiding puts stock back; can't void another day's sale.
- Transfer: send takes stock out of A, receive adds to B, cancel returns to A; a failure halfway changes nothing.
- A cashier can't open owner/manager pages; a manager can't see the other branch.
- Every stock change creates a diary entry.
- A cashier can't give more than 5% discount; a manager can't give more than 15%.
- A return changes nothing until approved; approve puts Good items back, not Damaged; can't return more than bought or after 7 days; a cashier can't approve.

## 12. Build order (only after the user says "build")

0. Install tools (Herd, Node, Git) and check they work.
1. Create the project with the React starter kit.
2. Database tables + demo data.
3. Roles and permissions.
4. Products + units + stock pages.
5. Cashier screen + discounts + receipt + void + returns with approval.
6. Transfers + adjustments + stock diary.
7. Paper-backup sales.
8. Dashboard + reports + Excel.
9. Tests pass, review, fix.
10. README, screenshots, demo video, add to portfolio.

## 13. Version 2 ideas (later)

Offline mode, credit (utang) accounts, price quotations, partial/damaged transfer receive, per-item discounts, thermal printer, PWA install icon, online hosting.

## 14. The order we work in

1. **This plan** → user approves.
2. **Design** the screens as artifacts → user reviews, asks for changes, approves.
3. **Step-by-step build list** written from the approved plan + design.
4. **Build** — only when the user says so.

## 14a. Answers from the user (2026-12-03)

1. Names: made up for now → Tibay Hardware, Tagum + Panabo branches.
2. Discounts: yes, in version 1 (common in hardware shops).
3. Returns: yes, in version 1, but a manager or owner must hear the reason and approve first.
4. Receipt: simple for now.

## 15. Calls I made (please check)

- Each pipe size is its own product (no variants system).
- Stock can't go negative.
- Money stored in centavos.
- GCash = reference number only, no real payment connection.
- Receipt is a simple printed page, not an official BIR receipt.
- Transfers: full receive only in v1.
- Void allowed only on the same day.
- Discount limits: cashier 5%, manager 15%, owner any.
- Returns within 7 days, Good items back to stock, Damaged items not.

## 16. Open questions for the user

None right now. Waiting for plan approval.
