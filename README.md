# Restaurant POS

Open-source restaurant POS for Indian restaurants. It covers billing, tables, KOT/KDS, captain app, inventory, CRM, online orders, GST and multi-outlet management, and its workflows are familiar to people coming from other POS systems.

Built with Laravel 13, Blade, Bootstrap 5 and Alpine.js, on MySQL/MariaDB.

## How it runs

A plain web app: one Laravel server (PHP + MySQL/MariaDB) that every device opens in the browser: the billing PC, waiters' phones, kitchen tablets. No background workers, websockets or queues to run.

It is also an installable app (PWA): open it in Chrome or Edge and choose **Install**. Browsers allow installing only over **https** or on **localhost**.

**Printing:** KOTs and bills go straight to network thermal printers set up under Outlet setup → Printers (ESC/POS over the LAN, which works when the server is on the restaurant's network). Anything without a printer, or whose printer doesn't respond, opens in the browser's print dialog as an 80 mm ticket. So the app works with no printer set up at all.

## Development setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# create database `restaurant_pos` (WAMP MariaDB listens on 3307 by default)
php artisan migrate
php artisan pos:install          # restaurant, first outlet, owner login
php vendor/bin/pest              # tests (in-memory SQLite)
```

## Running it locally

```bash
npm run build                    # or: npm run dev
php artisan serve                # http://127.0.0.1:8000, sign in with the owner from pos:install
```

The billing screen is at `/pos`. Shortcuts: `/` search, Enter adds the top match, F2 KOT, F3 bill, F4 settle, F6 tables, F7 new pick-up, F8 new delivery, Esc back. Tickets without a printer open in the browser's print dialog.

The Billing module covers the billing screen, KOTs by kitchen station, bills, split payments, discounts, cancellations, table move/merge, order history, cash in/out and the day end. The Setup module covers outlet details, areas & tables, kitchen stations, printers and taxes. The Menu module covers categories, items, variations, add-ons, special prices, and Excel import/export.

## Help and the user manual

Every screen has a **Help** button that opens the manual (`/help`), with a screenshot for each step and a **Print / save as PDF** button. A ready-made PDF is in `docs/restaurant-pos-manual.pdf`.

The screenshots are real: `npm run docs` starts a throwaway database filled with a demo restaurant (`database/seeders/DemoDataSeeder.php`), drives Chrome or Edge through the app, and rewrites `public/manual-img/*.png` and the PDF. Run it again after changing how a screen looks. It never touches your own data.

## Layout

```
app/Core/        tenancy, roles/permissions, audit log, setup commands
Modules/<Name>/  feature modules (menu, billing, KOT, inventory…), via nwidart/laravel-modules
config/pos.php   GST state codes
public/          manifest.webmanifest, sw.js, offline.html, icons/ (PWA)
config/permissions.php  permission keys shown in the role editor
```

## License

AGPL-3.0
