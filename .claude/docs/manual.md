# The user manual (in-app Help)

Every screen has a **Help** button (`route('help')`) that opens the manual at `/help`; the same page prints to PDF. It is written for restaurant owners and
cashiers, not developers: plain language, step lists, a screenshot per screen.

## Pieces
| What | Where |
|---|---|
| Page text and structure | `resources/views/help/index.blade.php` (10 sections: `start setup menu billing captain printing orders dayend staff faq`) |
| Controller | `app/Http/Controllers/HelpController.php` (builds the "who can do what" table from `DefaultRoles`, so it can't drift) |
| Components | `x-help.shot name="…" caption="…" [:phone="true"]` → `public/manual-img/<name>.png`; `x-help.tip [type="warning"]` |
| Styles | `.help-*` in `resources/css/app.css` (incl. `@media print` for the PDF) |
| Help button + per-page anchors | `x-layouts.app` prop `help="menu"` etc.; billing screen and phone screen link to `#billing` / `#captain` in a new tab |
| Screenshot + PDF generator | `docs/capture.mjs` (`npm run docs`) |
| Demo data it photographs | `database/seeders/DemoDataSeeder.php` |
| Output | `public/manual-img/*.png` (36 files) and `docs/restaurant-pos-manual.pdf` |

## How `npm run docs` works
It makes a **throwaway SQLite database** in the temp folder, migrates, seeds `DemoDataSeeder`, starts its own `php -S` on port **8099** (working directory `public/`, using Laravel's `server.php`), drives
Chrome/Edge with `puppeteer-core` (set `CHROME_PATH` if the browser is somewhere unusual), saves the screenshots, prints `/help` to PDF with print CSS, then deletes the database and stops the server.
It never touches the real database or WAMP. Run `npm run build` first if you changed CSS/JS (it uses `public/build`).

The script only **reads and fills forms**: it signs in, and uploads a sample file to the import preview (which saves nothing). It never presses KOT/Bill/Settle or any Save button, so no printer is contacted. It shoots, in order: sign-in, ~15 admin pages, the printer/item/staff/role
forms filled in, an import preview from a small sample CSV (one update, two new, one new category, one bad row), an order's detail with its printed bill and KOT, the day report, the billing screen states
(floor, running order, ⋮ menu, new order, item window, split Settle window, discount, delivery customer), the waiter's phone screens (390×844 @2x), then the PDF.

## When you change the UI
1. Edit the screen. Update the matching section/steps/captions in `help/index.blade.php` (fields renamed, buttons moved, new feature → new paragraph + shot).
2. If a step needs a new picture: add a capture to `docs/capture.mjs` (use the helpers `go`, `clickText`, `rowLink`, `shot`, `shotEl`) and an `<x-help.shot name="new-name" …>`.
   If the new state needs data the demo restaurant lacks, extend `DemoDataSeeder` (it runs real services, so it also breaks loudly if rules change).
3. `npm run build && npm run docs`, then **look at the changed PNGs** (open them) and skim `/help`. Commit the PNGs and the PDF together with the code.
4. `tests/Feature/HelpTest.php` checks the sections exist, the role table matches the roles, and every kind of screen has a Help button; keep it passing.

## Gotchas
- **Never put images in `public/help/`**: a folder with the route's name makes Apache/`php artisan serve` serve the folder instead of the app (the Help page 404s). Images live in `public/manual-img/`.
- Selectors in `capture.mjs` match button **text** (`clickText(page, '.pos-item', 'Chilli Chicken')`); renaming a button or demo item breaks the script with a clear "Nothing matching…" error. Modals are
  targeted by their inline width (`.pos-modal[style*="560px"]`) because hidden modals stay in the DOM.
- Bootstrap's smooth scrolling makes screenshots taken right after `scrollIntoView` land mid-scroll; wait ~500 ms.
- Ticket shots use deviceScaleFactor 2 and no `(DUPLICATE)` mark (the script strips `&duplicate=1`).
- The PDF needs images eager-loaded before printing (the script flips `loading="lazy"` and waits).
- Keep wording honest about limits (pop-up blockers, https needed to install the PWA, printers must be on the same network). Don't promise features that were declined (split bill, kitchen display, reservations).
