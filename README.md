# Tibay Hardware POS

A point-of-sale web app for a made-up hardware store with two branches (Tagum and Panabo). Portfolio project built with **Laravel + React (Inertia)**.

What it shows:

- **Two branches, one database.** Every branch-owned row has a `branch_id`; managers and cashiers only ever see their own branch, and the owner sees both.
- **Safe stock changes.** All stock moves go through one `StockService` inside database transactions with row locks. Stock can never go below zero, and every change is written to an append-only stock diary.
- **Stock transfers** between branches in two steps (sent → received), with cancel.
- **Roles:** owner, manager, cashier, checked on the server.
- **Cashier screen** with barcode search, units (a box of nails takes 25 kg off the count), discounts with per-role limits, cash/GCash, and a printable receipt.
- **Returns that need manager or owner approval**, built to be approved from a phone.
- **Cash shifts:** cashiers count the pondo at start and the drawer at end (blind count). Any difference, even ₱1, stays on record for the manager and owner. Cash outs need a receipt photo and someone else's approval; GCash payments are checked Found / Not found.
- **Reports** with an Excel download, and a dashboard with a hand-made SVG chart (lines, smooth or bars).
- Light and dark mode; works on phone, tablet and PC.

## Video (40 seconds)

[![Watch the Tibay POS video](docs/video/poster.png)](docs/video/tibay-pos-promo-16x9.mp4)

Watch: [wide 16:9](docs/video/tibay-pos-promo-16x9.mp4) · [tall 9:16 for phones](docs/video/tibay-pos-promo-9x16.mp4)

Voice: [ElevenLabs](https://elevenlabs.io) · Music: [Pixabay](https://pixabay.com/music/)

## Screenshots

| Owner dashboard | Cashier screen |
|---|---|
| ![Owner dashboard](docs/screenshots/01-dashboard.png) | ![Cashier screen](docs/screenshots/02-cashier-screen.png) |
| **Shifts and cash outs** | **Reports** |
| ![Shifts and cash outs](docs/screenshots/03-shifts-cash-outs.png) | ![Reports](docs/screenshots/04-reports.png) |
| **Products and stock** | **Stock transfer** |
| ![Products and stock](docs/screenshots/05-products-stock.png) | ![Stock transfer](docs/screenshots/06-transfer.png) |
| **Light mode** | **Approving a return on a phone** |
| ![Light mode](docs/screenshots/07-dashboard-light.png) | <img src="docs/screenshots/08-phone-return-approval.png" alt="Approving a return on a phone" width="260"> |

Plan: `docs/superpowers/specs/2026-12-03-hardware-pos-design.md` · Build plan: `docs/superpowers/plans/2026-12-03-hardware-pos.md`

## Run it (Windows)

Needs PHP 8.4, Composer and Node (PHP and Composer from the Laravel installer at laravel.com/docs/installation).

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
.\dev.cmd
```

Open http://127.0.0.1:8000.

**Phones on the same WiFi:** close `dev.cmd`, then run `.\share-wifi.cmd`. It prints the address to open on the phone, like `http://192.168.1.5:8000`. Use it only on a WiFi you trust. `migrate --seed` loads the demo store: about 300 products, 60 days of sales, two waiting returns and a transfer on the way.

## Demo logins

All demo accounts use the password `password`.

| Who | Email | Sees |
|---|---|---|
| Owner | ramon@tibay.test | Both branches, reports, users |
| Manager, Tagum | ana@tibay.test | Tagum only |
| Manager, Panabo | carlo@tibay.test | Panabo only |
| Cashier, Tagum | liza@tibay.test | Cashier screen, sales, returns |
| Cashier, Tagum | mark@tibay.test | Same |
| Cashier, Panabo | jun@tibay.test | Same |

## Tests

```powershell
php artisan test
```

```powershell
npm run types:check
```

## Notes and limits

- Receipts are simple printed slips: **not official BIR receipts**.
- GCash is recorded by reference number only; there's no payment connection.
- Needs internet once hosted. Outage plan: backup pocket WiFi, then paper sales typed in later (**Sales → Enter paper sale**).
- Version 1 limits: no offline mode, transfers are received in full only, and no credit (utang) accounts or quotations.
- Tests use PHPUnit (Pest needs PHP 8.4.1+).
- **Security:** `composer audit` lists Symfony advisories whose fixes need PHP 8.4.1+. This PC runs 8.4.0; update PHP, then run `composer update` before going online.
- Before showing it through a public tunnel, set `APP_DEBUG=false` and use demo data only.

## Versions

- Laravel 13.45.0
- PHP 8.4.0
- Node 26.13.1
- React 19.2
