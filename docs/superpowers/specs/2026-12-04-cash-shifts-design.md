# Cash Shifts (drawer count) — Design

Status: APPROVED and BUILT (2026-12-04).
Date: 2026-12-04. Adds to `2026-12-03-hardware-pos-design.md`.

## 1. Why

The app records every sale, but nobody checks that the cash in the drawer matches. A cashier could be short and no one would know. This adds a daily drawer count so every peso over or short is caught and shown to the manager and the owner.

## 2. How it works (simple)

1. **Start of shift:** the cashier opens a shift and counts the pondo (change fund) in the drawer. The owner sets the expected pondo per branch (e.g. Tagum ₱3,000, Panabo ₱2,000). If the count differs from the set amount, it is recorded as a difference right away.
2. **During the shift:** cash sales go into the drawer. If cash leaves the drawer (pay delivery, move to safe), the cashier asks for a **cash out** (see section 4a: photo + manager approval before the money leaves). Cash put in (e.g. extra change) is a **cash in** with a reason.
3. **End of shift:** the cashier counts the drawer and types the amount. The app works out:
   `expected = starting count + cash sales − cash refunds − cash out + cash in`
   `difference = counted − expected` → **Exact**, **Short ₱X**, or **Over ₱X**.
4. **Any difference, even ₱1,** is saved and shown to the **manager and the owner**. **Nobody can sign it off, clear it or edit it.** (User decision 2026-12-04.)

## 3. Rules

- One drawer per cashier shift. A cashier can have only one open shift at a time.
- **No cash sale without an open shift.** GCash sales are allowed without a shift (they don't touch the drawer) but are still listed in the shift if one is open.
- Voided sales are not counted in expected cash (the money goes back to the customer).
- Paper sales (entered after an outage) are not counted in any drawer.
- Cash in: amount + reason required. Cash out: see 4a. Both written to the shift; cannot be edited or deleted.
- Closing: cashier types the counted amount once. After closing, the shift is locked. The count cannot be changed by anyone.
- The count at close is "blind": the cashier does not see the expected amount before typing the count. *(My call: stops cashiers from just typing the number the app expects.)*
- Owner can add a **note** to a closed shift (e.g. "cashier paid back ₱200 on 5 Dec"). The note is extra; the shortage record stays. *(My call.)*
- Managers and owners who sell cash at the POS also need an open shift.

## 4. Cash refunds (returns)

A cash refund comes out of a drawer. *(My call:)* an approved cash refund is charged to the **open shift of the cashier who asked for the return**. If that cashier has no open shift, a cash refund cannot be approved (the screen says so); a GCash refund still can.

## 4a. Cash out needs proof and approval (user decision 2026-12-04)

1. Cashier fills: amount, reason, **who got the money** (e.g. "Delivery driver Juan, XYZ Supplier"), and **a photo of the receipt** (phone/tablet camera or file). Cannot be sent without the photo.
2. It becomes **Waiting for approval** and shows on the manager's and owner's screens (badge + dashboard), like returns. Approve/reject works from a phone.
3. Only after **Approve** does it count as cash out of the drawer. Reject needs a note; rejected = no change to expected cash.
4. Manager of that branch or the owner can approve. A person cannot approve their own cash out. *(My call.)*
5. Photo stays with the record; owner can later compare it with the supplier's bill. Photos: jpg/png/webp, max 5 MB, stored privately (not public URLs), only manager/owner of that branch can view. *(My call.)*
6. A cash out still waiting at end of shift does not count; closing shows "1 cash out still waiting" so the cashier knows. *(My call.)*

## 4b. GCash check (user decision 2026-12-04)

GCash money goes to the shop's GCash account, not the drawer, so it is checked separately.

1. The end-of-shift summary shows **both** totals: Cash ₱X and GCash ₱Y, plus every GCash sale with its reference number and amount.
2. Manager or owner opens the GCash app and marks each GCash sale **Found** or **Not found**. GCash refunds are listed and checked the same way.
3. **Not found** is permanent and shows to manager and owner like a cash shortage (no sign-off, no clearing). Owner can add a note.
4. GCash sales not checked yet stay on the dashboard ("12 GCash payments not checked yet") until checked.
5. Cashiers cannot mark their own GCash sales. *(My call.)*

## 4c. Optional GCash photo (user decision 2026-12-04)

- At the sale: optional photo of the customer's GCash screen (camera on tablet/phone, webcam on PC).
- Later: the sale's cashier can add it the same day from any logged-in device (e.g. their phone); managers/owner any time. Added once, never replaced.
- Private, shown on the sale, shift and GCash check pages. Extra evidence only; Found / Not found in the shop's GCash app stays the real check.
- `share-wifi.cmd` opens the app to phones on the same WiFi while it runs only on the PC.

## 5. Screens

1. **Cashier screen (POS):** if no open shift, a box "Start your shift: count the pondo" before cash sales. Header shows "Shift open since 8:02 AM" + buttons **Cash out / Cash in** and **End shift**.
2. **End shift:** type counted cash → result screen shows Exact / Short / Over in big text, with the breakdown.
3. **Shifts list (manager: own branch; owner: both):** date, cashier, branch, expected, counted, difference. Short rows red, over rows orange. Filter "only with differences".
4. **Shift detail:** start count, every cash sale, refund, cash out/in, end count, difference, owner notes.
5. **Dashboard:** "Needs your attention" gains "Short ₱X — Liza, Tagum, yesterday", "Cash out ₱1,500 waiting", "GCash payments not checked", "GCash not found".
5a. **Cash out request (cashier)** with camera/photo field; **cash out approval (manager/owner, phone-friendly)** showing the photo.
5b. **GCash check list (manager/owner):** each GCash payment with ref no., amount, time, cashier, and Found / Not found buttons.
6. **Reports:** new "Cash differences" section (per cashier: shifts, total short, total over) + Excel sheet.
7. **Branch settings (owner):** pondo amount per branch.

## 6. Data

- `branches.pondo` — centavos.
- `cash_shifts` — id, branch_id, user_id, opened_at, opening_count, expected_pondo, closed_at, counted, expected, difference, status (open/closed).
- `cash_movements` — id, cash_shift_id, type (out/in), amount, reason, paid_to, photo_path, status (waiting/approved/rejected, cash in = approved), decided_by, decided_at, decision_note, user_id, created_at. Never edited after a decision.
- `sales.gcash_check` (unchecked/found/not_found), `gcash_checked_by`, `gcash_checked_at`; same three on `returns` for GCash refunds.
- `cash_shift_notes` — id, cash_shift_id, user_id (owner), note, created_at.
- `sales.cash_shift_id` (nullable), `returns.cash_shift_id` (nullable, for cash refunds).

## 7. Tests that must exist

- Cash sale without open shift is refused; GCash sale is allowed.
- Expected = start + cash sales − cash refunds − cash out + cash in; voided and paper sales left out.
- ₱1 short shows as Short ₱1.00 on manager and owner lists; cashier of the other branch / other manager cannot see it.
- A closed shift's count cannot be changed; no route deletes or clears a difference.
- Cashier cannot open two shifts; cannot close someone else's shift.
- Cash refund approval goes to the requester's open shift; refused when they have none.
- Cash out without a photo is refused; waiting/rejected cash outs don't change expected cash; approved ones do; cashier can't approve own; other branch manager can't approve or view the photo.
- GCash: cashier can't mark; Found/Not found can't be changed after marking; Not found shows on manager + owner lists; unchecked count on dashboard.

## 8. Not included

Coin/bill breakdown (₱1000 × 2, ₱500 × 1…), cash drawer hardware, automatic GCash verification (checking is done by a person with the GCash app), handing one drawer between two cashiers mid-shift.
