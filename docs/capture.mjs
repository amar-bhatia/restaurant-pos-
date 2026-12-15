/**
 * Regenerates the manual's screenshots (public/manual-img/*.png) and the PDF (docs/restaurant-pos-manual.pdf).
 *
 *   npm run docs
 *
 * It needs Chrome or Edge installed (set CHROME_PATH if it is somewhere unusual) and PHP on the PATH.
 * It never touches your real database: it makes a throwaway SQLite database, fills it with the demo
 * restaurant (database/seeders/DemoDataSeeder.php), starts its own PHP server on port 8099, takes the
 * pictures, and cleans up. Run `npm run build` first if you changed CSS or JavaScript.
 */
import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import puppeteer from 'puppeteer-core';

const ROOT = path.resolve(import.meta.dirname, '..');
const OUT = path.join(ROOT, 'public', 'manual-img');   // not public/help: that would hide the /help page
const PORT = 8099;
const BASE = `http://127.0.0.1:${PORT}`;
const CHROME = process.env.CHROME_PATH ?? [
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
].find((p) => fs.existsSync(p));

if (!CHROME) throw new Error('Chrome or Edge not found. Set CHROME_PATH to its executable.');

const work = fs.mkdtempSync(path.join(os.tmpdir(), 'pos-docs-'));
const env = {
    ...process.env,
    DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(work, 'demo.sqlite'),
    CACHE_STORE: 'array', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', APP_DEBUG: 'false', APP_ENV: 'local',
};
fs.writeFileSync(env.DB_DATABASE, '');

const artisan = (...args) => execFileSync('php', ['artisan', ...args], { cwd: ROOT, env, stdio: 'pipe' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

let server;
try {
    console.log('Preparing the demo database…');
    artisan('migrate', '--force');
    artisan('db:seed', '--class=DemoDataSeeder', '--force');

    // Laravel's router script expects to run from the public folder (that is what `artisan serve` does).
    server = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', '.', path.join(ROOT, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: path.join(ROOT, 'public'), env, stdio: 'ignore' });
    for (let i = 0; i < 40; i++) {
        try { if ((await fetch(`${BASE}/up`)).ok) break; } catch { /* not up yet */ }
        await sleep(500);
    }

    fs.mkdirSync(OUT, { recursive: true });
    await capture();
} finally {
    server?.kill();
    fs.rmSync(work, { recursive: true, force: true });
}

// ---------------------------------------------------------------------------------------------

async function capture() {
    const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--hide-scrollbars', '--force-device-scale-factor=1'] });
    let shots = 0;

    /** Waits until the page has stopped loading things (Alpine renders, quote requests finish). */
    const idle = (page) => page.waitForNetworkIdle({ idleTime: 350, timeout: 10000 }).catch(() => {});
    const go = async (page, url) => { await page.goto(BASE + url, { waitUntil: 'load' }); await idle(page); };

    /** Click the first element matching the selector whose text contains the given text. */
    const clickText = async (page, selector, text) => {
        const ok = await page.evaluate((sel, t) => {
            const el = [...document.querySelectorAll(sel)].find((e) => e.innerText.replace(/\s+/g, ' ').includes(t));
            el?.click();
            return !!el;
        }, selector, text);
        if (!ok) throw new Error(`Nothing matching "${selector}" with text "${text}" on ${page.url()}`);
        await idle(page);
    };
    const hrefOf = (page, selector, text) => page.evaluate((sel, t) => {
        const el = [...document.querySelectorAll(sel)].find((e) => e.innerText.replace(/\s+/g, ' ').includes(t));
        return el?.href ?? null;
    }, selector, text);

    /** Path of a link inside the table row that contains the given text. */
    const rowLink = (page, rowText, linkSelector) => page.evaluate((text, sel) => {
        const row = [...document.querySelectorAll('tbody tr')].find((tr) => tr.innerText.includes(text));
        return row?.querySelector(sel)?.getAttribute('href') ?? null;
    }, rowText, linkSelector).then((href) => {
        if (!href) throw new Error(`No "${linkSelector}" link in the row "${rowText}" on ${page.url()}`);

        return href.replace(BASE, '');
    });

    /** Screenshot the top of the page, up to a maximum height. */
    const shot = async (page, name, maxHeight = 1000) => {
        const { width, height } = await page.evaluate(() => ({ width: window.innerWidth, height: document.documentElement.scrollHeight }));
        const original = page.viewport();
        const tall = Math.min(height, maxHeight);
        // Make the window as tall as the picture, so the fixed side menu reaches the bottom of it.
        if (tall > original.height) await page.setViewport({ ...original, height: tall });
        await page.screenshot({ path: path.join(OUT, `${name}.png`), clip: { x: 0, y: 0, width, height: tall } });
        await page.setViewport(original);
        console.log('  ✓', name);
        shots++;
    };
    const shotEl = async (page, selector, name) => {
        await (await page.$(selector)).screenshot({ path: path.join(OUT, `${name}.png`) });
        console.log('  ✓', name);
        shots++;
    };
    const login = async (page, username, password = 'demo1234') => {
        await go(page, '/login');
        await page.type('#login', username);
        await page.type('#password', password);
        await Promise.all([page.waitForNavigation(), page.click('form button.btn-primary')]);
        await idle(page);
    };
    const newPage = async (viewport) => {
        const context = await browser.createBrowserContext();
        const page = await context.newPage();
        await page.setViewport(viewport);
        await page.evaluateOnNewDocument(() => { window.print = () => {}; });   // the print pages call print() on load
        return page;
    };

    // ---------- sign in page ----------
    console.log('Sign-in');
    let page = await newPage({ width: 900, height: 620 });
    await go(page, '/login');
    await shot(page, 'login');
    await page.close();

    // ---------- admin pages (owner, desktop) ----------
    console.log('Admin pages');
    page = await newPage({ width: 1280, height: 760 });
    await login(page, 'asha');
    for (const [name, url, max] of [
        ['dashboard', '/', 760], ['outlet-details', '/setup/outlet', 1000], ['areas-tables', '/setup/areas', 1000], ['stations', '/setup/stations', 600],
        ['printers', '/setup/printers', 600], ['taxes', '/setup/tax-groups', 600], ['categories', '/menu/categories', 800], ['menu-items', '/menu/items', 900],
        ['addons', '/menu/addon-groups', 800], ['import', '/menu/import', 760], ['staff', '/setup/staff', 700], ['roles', '/setup/roles', 600],
        ['orders-list', '/billing/orders', 900], ['day-end', '/billing/day', 1000],
    ]) {
        await go(page, url);
        await shot(page, name, max);
    }

    // printer form, filled in
    await go(page, '/setup/printers/create');
    await page.type('#name', 'Kitchen');
    await page.type('#address', '192.168.1.51');
    await page.evaluate(() => document.querySelectorAll('input[name="station_ids[]"]').forEach((box, i) => { if (i !== 1) box.click(); }));
    await shot(page, 'printer-form', 900);

    // item form: Paneer Tikka, with a special price row added
    await go(page, '/menu/items');
    await go(page, await rowLink(page, 'Paneer Tikka', 'a[href$="/edit"]'));
    await clickText(page, 'button', 'Add price');
    await page.evaluate(() => {
        const area = document.querySelector('select[name="prices[0][area_id]"]');
        area.value = [...area.options].find((o) => o.text.includes('AC Hall')).value;
        area.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await page.type('input[name="prices[0][price]"]', '200');
    await shot(page, 'item-form', 1500);

    // import preview: a small sample file with an updated item, new items, a new category and one bad row
    await go(page, '/menu/import');
    const sample = path.join(work, 'new-dishes.csv');
    fs.writeFileSync(sample, [
        'Category,Item Name,Short Code,Variation,Price,Food Type,Tax',
        'Starters,Paneer Tikka,PT,Half,190,Veg,GST 5%',
        'Starters,Paneer Tikka,PT,Full,340,Veg,GST 5%',
        'Starters,Dahi Kebab,DK,,170,Veg,GST 5%',
        'Soups,Tomato Soup,TS,,110,Veg,GST 5%',
        'Soups,Sweet Corn Soup,SCS,,abc,Veg,GST 5%',
    ].join('\n'));
    await (await page.$('input[type=file]')).uploadFile(sample);
    await Promise.all([page.waitForNavigation(), page.click('form[action*="preview"] button.btn-primary')]);
    await idle(page);
    await shot(page, 'import-preview', 900);

    // staff and role forms, filled with real people
    await go(page, '/setup/staff');
    await go(page, await rowLink(page, 'Ravi Kumar', 'a[href$="/edit"]'));
    await shot(page, 'staff-form', 800);
    await go(page, '/setup/roles');
    await go(page, await rowLink(page, 'Cashier', 'a[href$="/edit"]'));
    await shot(page, 'role-form', 1100);

    // one order in detail, its printed bill and KOT, and the day-end report
    await go(page, '/billing/orders');
    await go(page, (await page.evaluate(() => [...document.querySelectorAll('tbody tr')].find((tr) => tr.innerText.includes('Table G2')).querySelector('a .bi-eye').closest('a').href)).replace(BASE, ''));
    await shot(page, 'order-detail', 1000);
    const billUrl = await hrefOf(page, 'a', 'Print bill');
    const kotUrl = await page.evaluate(() => [...document.querySelectorAll('a')].find((a) => a.href.includes('kots'))?.href);
    // Tickets are small, so photograph them at double resolution; the bill without the DUPLICATE mark.
    await page.setViewport({ width: 1280, height: 760, deviceScaleFactor: 2 });
    await go(page, billUrl.replace(BASE, '').replace('&duplicate=1', ''));
    await shotEl(page, '.ticket', 'bill-print');
    await go(page, kotUrl.replace(BASE, ''));
    await shotEl(page, '.ticket', 'kot-print');
    await page.setViewport({ width: 1280, height: 760 });
    await go(page, '/billing/day');
    await go(page, (await page.evaluate(() => document.querySelector('a[href*="/report"]').href)).replace(BASE, ''));
    await shot(page, 'day-report', 1100);
    await page.close();

    // ---------- billing screen (owner, desktop) ----------
    console.log('Billing screen');
    page = await newPage({ width: 1366, height: 768 });
    await login(page, 'asha');
    await go(page, '/pos');
    await page.waitForSelector('.pos-table');
    await shot(page, 'pos-floor');

    // a running order (T2): items already in the kitchen
    await clickText(page, '.pos-table', 'T2');
    await shot(page, 'pos-running');
    await page.keyboard.press('Escape');
    await idle(page);

    // a billed order (T5), with the ⋮ menu open
    await clickText(page, '.pos-table', 'T5');
    await page.click('.pos-cart .dropdown button');
    await sleep(300);
    await shot(page, 'pos-more');
    await page.keyboard.press('Escape');
    await go(page, '/pos');

    // a new order on a free table
    await clickText(page, '.pos-table', 'T6');
    await clickText(page, '.pos-item', 'Chilli Chicken');
    await clickText(page, '.pos-category', 'Main Course');
    await clickText(page, '.pos-item', 'Dal Makhani');
    await clickText(page, '.pos-item', 'Paneer Butter Masala');
    await clickText(page, '.pos-category', 'Breads');
    await clickText(page, '.pos-item', 'Tandoori Roti');
    await clickText(page, '.pos-item', 'Tandoori Roti');
    await clickText(page, '.pos-category', 'Starters');
    await shot(page, 'pos-order');

    // item window with variations and add-ons
    await clickText(page, '.pos-item', 'Paneer Tikka');
    await clickText(page, '.pos-modal button', 'Full');
    await clickText(page, '.pos-modal button', 'Garlic Mayo');
    await shot(page, 'pos-item-modal');
    await clickText(page, '.pos-modal button', 'Add to order');

    // settle with a split payment
    await clickText(page, '.pos-actions button', 'Settle');
    await page.waitForSelector('.pos-modal[style*="560px"] input[type=number]', { visible: true, timeout: 5000 }).catch(async () => {
        throw new Error('Settle window did not open. On screen: ' + await page.evaluate(() => document.body.innerText.slice(-400)));
    });
    await page.$eval('.pos-modal[style*="560px"] input[type=number]', (el) => { el.value = '1000'; el.dispatchEvent(new Event('input', { bubbles: true })); });
    await clickText(page, '.pos-modal button', '+ UPI');
    await page.$eval('.pos-modal[style*="560px"] input[placeholder="optional"]', (el) => { el.value = '1500'; el.dispatchEvent(new Event('input', { bubbles: true })); });   // guest hands over ₹1500
    await sleep(300);
    await shot(page, 'pos-settle');
    await page.keyboard.press('Escape');

    // discount window
    await clickText(page, 'button', 'Discount');
    await clickText(page, '.pos-modal button', 'Percent');
    await page.type('.pos-modal[style*="420px"] input[placeholder="0"]', '10');
    await page.type('.pos-modal[style*="420px"] input[placeholder^="Reason"]', 'Regular customer');
    await shot(page, 'pos-discount');
    await go(page, '/pos');

    // a delivery order: customer details
    await page.keyboard.press('F8');
    await idle(page);
    await clickText(page, '.pos-cart button', 'Customer');
    await page.type('.pos-modal[style*="460px"] input[inputmode="tel"]', '99887 76655');
    const fields = await page.$$('.pos-modal[style*="460px"] input.form-control');
    await fields[1].type('Rahul Verma');
    await fields[2].type('B-204, Sea View Apartments, Carter Road');
    await shot(page, 'pos-customer');
    await page.close();

    // ---------- waiter's phone ----------
    console.log("Waiter's phone");
    page = await newPage({ width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
    await login(page, 'ravi');
    await page.waitForSelector('.cap-table');
    await shot(page, 'captain-tables', 844);
    await clickText(page, '.cap-table', 'T6');
    await shot(page, 'captain-menu', 844);
    await clickText(page, '.list-group-item', 'Paneer Tikka');
    await clickText(page, '.cap-sheet button', 'Full');
    await shot(page, 'captain-sheet', 844);
    await clickText(page, '.cap-sheet button', 'Add');
    await clickText(page, '.list-group-item', 'Chilli Chicken');
    await clickText(page, '.cap-tabs button', 'Order');
    await sleep(300);
    await shot(page, 'captain-order', 844);
    await page.close();

    // ---------- the manual as a PDF ----------
    console.log('PDF');
    page = await newPage({ width: 1280, height: 900 });
    await login(page, 'asha');
    await go(page, '/help');
    await page.evaluate(async () => {
        document.querySelectorAll('img').forEach((img) => { img.loading = 'eager'; });
        await Promise.all([...document.images].map((img) => (img.complete ? 1 : new Promise((r) => { img.onload = img.onerror = r; }))));
    });
    await page.emulateMediaType('print');
    fs.mkdirSync(path.join(ROOT, 'docs'), { recursive: true });
    await page.pdf({
        path: path.join(ROOT, 'docs', 'restaurant-pos-manual.pdf'), format: 'A4', printBackground: true,
        margin: { top: '16mm', bottom: '18mm', left: '14mm', right: '14mm' },
        displayHeaderFooter: true, headerTemplate: '<span></span>',
        footerTemplate: '<div style="font-size:8px;width:100%;text-align:center;color:#888">Restaurant POS manual · page <span class="pageNumber"></span> of <span class="totalPages"></span></div>',
    });
    console.log('  ✓ docs/restaurant-pos-manual.pdf');

    await browser.close();
    console.log(`\nDone: ${shots} screenshots in public/manual-img/`);
}
