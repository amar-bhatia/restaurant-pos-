---
name: update-manual
description: Keep the Restaurant POS in-app user manual (the /help page, its screenshots in public/manual-img and the PDF in docs) in step with the UI. Use after changing any screen's fields, buttons, flow or wording, adding a feature, or when asked to refresh, extend or fix the manual or its screenshots.
---

# Update the user manual

Full background: `.claude/docs/manual.md`. The manual is for restaurant owners and cashiers: plain words, numbered steps, one screenshot per screen or state.

## 1. Find what changed
Decide which manual section(s) cover the screen: `start setup menu billing captain printing orders dayend staff faq` (anchors in `resources/views/help/index.blade.php`).
Per-page Help buttons point at these anchors through the `help="…"` prop of `<x-layouts.app>`; a brand-new area needs a prop value that matches a section id.

## 2. Edit the text
- Rewrite only what is now untrue; keep the style (second person, short steps, `<x-help.tip>` for traps, `type="warning"` for things that can go wrong).
- Describe what exists. Don't promise declined features (split bill, kitchen display, reservations, offline mode). State real limits (pop-up blockers, https for installing, printers on the same network).
- The "who can do what" table is generated from `DefaultRoles`; if you add a permission worth showing, add it to the `$abilities` list in `HelpController`.

## 3. Pictures
- Existing picture out of date → just regenerate (step 4).
- New state or screen → add a step to `docs/capture.mjs` (helpers `go`, `clickText`, `rowLink`, `shot`, `shotEl`; keep it read-only: never click KOT/Bill/Settle/Save) and an `<x-help.shot name="…" caption="…">`.
  If the state needs data, extend `database/seeders/DemoDataSeeder.php`.
- Never put images in `public/help/` (it shadows the `/help` route). They belong in `public/manual-img/`.

## 4. Regenerate and look
```bash
npm run build        # CSS/JS must be current
npm run docs         # throwaway DB + own PHP server on :8099 + Chrome/Edge → public/manual-img/*.png and docs/restaurant-pos-manual.pdf
```
Then **open the changed PNGs** (Read them) and check: the right screen, no error pages, no cut-off modals, no real personal data (it uses demo data only). If the script stops with
"Nothing matching …", a button or demo item was renamed: update the selector or the seeder.

## 5. Verify and finish
```bash
php vendor/bin/pest tests/Feature/HelpTest.php     # sections exist, role table matches roles, Help buttons present
php vendor/bin/pint
```
Commit the PNGs and PDF together with the UI change (only when the user asks to commit).
