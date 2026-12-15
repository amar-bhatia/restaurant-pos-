<x-layouts.app title="Help & user manual">
    @php
        $toc = [
            'start' => ['Getting started', []],
            'setup' => ['Setting up your restaurant', ['Outlet details' => 'outlet', 'Areas and tables' => 'tables', 'Kitchen stations' => 'stations', 'Printers' => 'printers', 'Taxes' => 'taxes']],
            'menu' => ['The menu', ['Categories' => 'categories', 'Items' => 'items', 'Add-ons' => 'addons', 'Import and export' => 'import']],
            'billing' => ['The billing screen', ['Tables' => 'floor', 'Taking an order' => 'order', 'KOT, bill and payment' => 'pay', 'Running orders' => 'running', 'Discounts' => 'discounts', 'Pick up and delivery' => 'pickup', 'Move, merge, cancel' => 'manage', 'Keyboard shortcuts' => 'keys']],
            'captain' => ['The waiter\'s phone screen', []],
            'printing' => ['Printing', []],
            'orders' => ['Orders', []],
            'dayend' => ['Cash and the day end', []],
            'staff' => ['Staff and roles', []],
            'faq' => ['Questions and fixes', []],
        ];
    @endphp

    <div class="help-print-cover">
        <h1 class="display-4">{{ config('app.name') }}</h1>
        <p class="fs-3 text-secondary">User manual</p>
        <p class="text-secondary">{{ $currentTenant?->name }} · {{ now()->format('d F Y') }}</p>
    </div>

    <x-page-header title="Help & user manual" subtitle="How to use every part of the app">
        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary help-actions"><i class="bi bi-printer"></i> Print / save as PDF</button>
    </x-page-header>

    <div class="row g-4">
        <aside class="col-lg-3 d-print-none">
            <nav class="help-toc">
                @foreach ($toc as $id => [$title, $subs])
                    <a href="#{{ $id }}" class="fw-semibold">{{ $loop->iteration }}. {{ $title }}</a>
                    @foreach ($subs as $label => $sub)
                        <a href="#{{ $sub }}" class="sub">{{ $label }}</a>
                    @endforeach
                @endforeach
            </nav>
        </aside>

        <div class="col-lg-9 help-doc">

            {{-- ===================== 1. GETTING STARTED ===================== --}}
            <section id="start">
                <h2>1. Getting started</h2>
                <p>This app runs your restaurant's billing: tables, orders, kitchen order tickets (KOTs), bills, payments, the menu and the day-end cash count. It works in an ordinary web browser on a computer, tablet or phone. There is nothing to install on each device.</p>

                <h3>Signing in</h3>
                <p>Open the address of your POS server in the browser and sign in with your <strong>username</strong> (or email) and <strong>password</strong>. Tick <em>Keep me signed in on this device</em> on your own phone or the billing computer, so you don't have to sign in every time.</p>
                <x-help.shot name="login" caption="The sign-in page." />
                <p>Where you land depends on your role. Owners, managers and cashiers land on the dashboard. Waiters (captains) land on the phone ordering screen.</p>

                <h3>Finding your way around</h3>
                <p>The menu on the left is grouped by job. You only see what your role allows.</p>
                <ul>
                    <li><strong>Billing</strong>: the billing screen, the list of orders, and the day end.</li>
                    <li><strong>Menu</strong>: items, categories, add-ons, taxes, and import / export.</li>
                    <li><strong>Outlet setup</strong>: outlet details, areas and tables, kitchen stations, printers.</li>
                    <li><strong>People</strong>: staff and roles.</li>
                </ul>
                <x-help.shot name="dashboard" caption="The dashboard shows a checklist of what is still to set up." />

                <h3>First-time checklist</h3>
                <ol class="steps">
                    <li>Fill in <a href="#outlet">Outlet details</a>: name, address, GSTIN and your bill settings.</li>
                    <li>Create your <a href="#tables">areas and tables</a>.</li>
                    <li>Check your <a href="#stations">kitchen stations</a> (a Kitchen and a Bar are created for you).</li>
                    <li>Add your <a href="#menu">menu</a>, one item at a time or by <a href="#import">importing an Excel file</a>.</li>
                    <li>Add your <a href="#staff">staff</a> and give each person a role.</li>
                    <li>Optionally connect <a href="#printers">printers</a>. The app works without them.</li>
                    <li>Open the <a href="#billing">billing screen</a> and take a test order.</li>
                </ol>

                <h3>Who can do what</h3>
                <p>Every staff member has a <strong>role</strong>, and the role decides what they see and what they are allowed to do. These are the built-in roles (you can change them under <a href="#staff">People → Roles</a>).</p>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle small">
                        <thead class="table-light"><tr><th></th>@foreach ($matrix as $role => $row)<th class="text-center">{{ $role }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($abilities as $label => $key)
                            <tr>
                                <td>{{ $label }}</td>
                                @foreach ($matrix as $role => $row)
                                    <td class="text-center">{!! $row[$label] ? '<i class="bi bi-check-lg text-success"></i>' : '<span class="text-secondary">–</span>' !!}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <h3>Installing it as an app</h3>
                <p>In Chrome or Edge, an <strong>Install</strong> icon appears in the address bar. Installed, the POS opens in its own window like an app, straight into the billing screen. On a phone, choose <em>Add to Home screen</em> from the browser menu.</p>
                <x-help.tip>Browsers only allow installing when the address starts with <code>https://</code> (or is <code>localhost</code>). On your shop's Wi-Fi without https you can still use the POS normally in the browser.</x-help.tip>
            </section>

            {{-- ===================== 2. SETUP ===================== --}}
            <section id="setup">
                <h2>2. Setting up your restaurant</h2>
                <p>All of this is under <strong>Outlet setup</strong> in the left menu. You need the <em>Outlet settings</em> permission, which owners have.</p>

                <h3 id="outlet">Outlet details</h3>
                <p>Your outlet's name, address, phone, <strong>GSTIN</strong> and <strong>FSSAI</strong> number. These print on every bill. The GSTIN is checked for the correct format.</p>
                <p>The right-hand side holds the billing rules:</p>
                <ul>
                    <li><strong>Menu prices include GST</strong>: switch on if the prices you set already contain tax. Off means GST is added on top.</li>
                    <li><strong>Round off</strong>: round the bill total to the nearest rupee, or not at all.</li>
                    <li><strong>Service charge</strong>: a percentage, and which order types it applies to (usually Dine In only). It is taxed at the same rate as the food.</li>
                    <li><strong>Discount limit</strong>: the highest discount percentage staff can give without a manager. Owners and managers have no limit.</li>
                    <li><strong>Bill number prefix</strong>: for example <code>SRB/</code> gives bills SRB/1, SRB/2… Numbers restart every April, as Indian GST rules expect.</li>
                    <li><strong>Header and footer text</strong>, and whether the FSSAI number prints on bills.</li>
                </ul>
                <x-help.shot name="outlet-details" caption="Outlet details and billing settings." />

                <h3 id="tables">Areas and tables</h3>
                <p>An <strong>area</strong> is a section of the restaurant (Main Hall, AC Hall, Garden…). Add areas first, then add tables inside them.</p>
                <ol class="steps">
                    <li>Type the area name at the top right and click <strong>Add area</strong>.</li>
                    <li>On the area, click <strong>+ Tables</strong>. Choose a prefix (for example <code>T</code>), the first and last numbers, and the number of seats. Prefix <code>T</code> from 1 to 10 creates T1 to T10 in one go.</li>
                    <li>Click any table to rename it, change its seats, move it to another area or switch it off.</li>
                </ol>
                <x-help.shot name="areas-tables" caption="Areas with their tables. Click a table to edit it." />
                <x-help.tip>Areas can also have their own prices. For example, a Cold Coffee can cost ₹160 in the AC Hall and ₹140 elsewhere (see <a href="#items">special prices</a>).</x-help.tip>

                <h3 id="stations">Kitchen stations</h3>
                <p>A station is a place where food is made: Kitchen, Bar, Tandoor, Desserts… Every menu item belongs to a station. When a KOT is sent, the items for each station are printed on that station's own ticket, so the tandoor chef only sees tandoor items.</p>
                <x-help.shot name="stations" caption="Kitchen stations and how many items each one has." />

                <h3 id="printers">Printers</h3>
                <p>Connect thermal receipt printers so KOTs and bills print by themselves. This is optional: without printers, the app opens a print window in your browser instead (see <a href="#printing">Printing</a>).</p>
                <ol class="steps">
                    <li>Click <strong>Add printer</strong>.</li>
                    <li>Give it a name (Kitchen, Bar, Counter).</li>
                    <li>Enter its <strong>IP address</strong> (print a self-test page from the printer to find it) and keep port 9100. A printer shared from a Windows PC over USB can be used instead: choose <em>Windows shared printer</em> and enter its share name.</li>
                    <li>Choose the paper width: 80 mm or 58 mm.</li>
                    <li>Tick <strong>Print bills</strong> for the counter printer, and tick the <strong>stations</strong> whose KOTs should print here.</li>
                    <li>Save, then click <strong>Test</strong> on the printers list to print a test page.</li>
                </ol>
                <div class="help-shots">
                    <x-help.shot name="printers" caption="Your printers and what each one prints." />
                    <x-help.shot name="printer-form" caption="Adding a printer." />
                </div>

                <h3 id="taxes">Taxes</h3>
                <p>A tax group is a named set of taxes, such as <strong>GST 5%</strong> = CGST 2.5% + SGST 2.5%. GST 5%, GST 18% and No Tax are created for you. Each menu item points to one tax group. Add your own groups here if you need other rates.</p>
                <x-help.shot name="taxes" caption="Tax groups." />
            </section>

            {{-- ===================== 3. MENU ===================== --}}
            <section id="menu">
                <h2>3. The menu</h2>
                <p>Under <strong>Menu</strong> in the left menu. Changing the menu needs the <em>Edit menu</em> permission; everyone else can only look.</p>

                <h3 id="categories">Categories</h3>
                <p>Categories group the items on the billing screen (Starters, Main Course, Breads…). A category can sit under a parent, for example <em>Mocktails</em> under <em>Beverages</em>. Items of a sub-category appear with their parent on the billing screen. A category that still has items can't be deleted.</p>
                <x-help.shot name="categories" caption="Categories, with their parent and item count." />

                <h3 id="items">Items</h3>
                <x-help.shot name="menu-items" caption="The item list. Filter by category, type or status, and search by name or short code." />
                <p>Click <strong>Add item</strong>. The fields:</p>
                <ul>
                    <li><strong>Short code</strong>: a quick code like <code>PT</code>. Cashiers type it on the billing screen to add the item instantly.</li>
                    <li><strong>Food type</strong>: Veg, Non Veg or Egg. This shows as the green, red or yellow mark.</li>
                    <li><strong>Tax</strong> and <strong>Kitchen station</strong>: which tax group applies and which station's KOT the item goes on.</li>
                    <li><strong>Variations</strong>: Half / Full, Regular / Large, and so on, each with its own price. The cashier chooses one when adding the item.</li>
                    <li><strong>Special prices</strong>: a different price in one area, or for one order type (for example Delivery). The most specific match wins.</li>
                    <li><strong>Add-ons</strong>: tick the add-on groups this item offers.</li>
                </ul>
                <x-help.shot name="item-form" caption="Editing an item with variations, special prices and add-ons." />
                <x-help.tip>The switch on each row of the item list turns an item on or off. An item that is off disappears from the billing screen without being deleted.</x-help.tip>

                <h3 id="addons">Add-ons</h3>
                <p>An add-on group is a set of extras, such as <em>Choose your dip</em> (Mint Chutney, Garlic Mayo…) or <em>Extras</em> (Extra Butter, Extra Cheese). Set the minimum and maximum a customer may pick (0 means no limit), then tick the group on the items that offer it.</p>
                <x-help.shot name="addons" caption="Add-on groups and their prices." />

                <h3 id="import">Import and export</h3>
                <p>Moving from another system, or typing a long menu? Use <strong>Menu → Import / Export</strong>.</p>
                <ol class="steps">
                    <li>Click <strong>Download template</strong> and fill it in Excel: one row per item, or one row per variation (repeat the item name).</li>
                    <li>Upload the file. Nothing is saved yet: you get a <strong>preview</strong> showing which items are new, which will be updated, and any rows that have problems, with the reason.</li>
                    <li>Click <strong>Import</strong> to confirm.</li>
                </ol>
                <x-help.shot name="import" caption="The import page, with the file format on the right." />
                <x-help.shot name="import-preview" caption="The preview before anything is saved." />
                <p>Column names from other systems (Item Name, Rate, Item Code, Veg/Non Veg, GST…) are recognised automatically. Importing again updates existing items (matched by short code, or by category and name) instead of creating duplicates. <strong>Export current menu</strong> gives you the same layout, so you can edit it in Excel and import it back.</p>
            </section>

            {{-- ===================== 4. BILLING ===================== --}}
            <section id="billing">
                <h2>4. The billing screen</h2>
                <p>Open it from <strong>Billing → Billing screen</strong>. This is the screen the cashier works on all day. It is made for touch screens and also works fully with a keyboard.</p>

                <h3 id="floor">Tables</h3>
                <p>The first thing you see is the floor. Each table is a tile:</p>
                <ul>
                    <li><strong>White, dashed</strong>: free. It shows the number of seats.</li>
                    <li><strong>Blue</strong>: running order. It shows the amount so far and how long the table has been seated.</li>
                    <li><strong>Green</strong>: bill printed, waiting for payment.</li>
                </ul>
                <p>Use the area buttons at the top to show one area. Pick up and delivery orders appear underneath. The floor refreshes by itself every few seconds, so a second screen stays up to date.</p>
                <x-help.shot name="pos-floor" caption="The floor: free, running and billed tables." />

                <h3 id="order">Taking an order</h3>
                <ol class="steps">
                    <li>Tap a <strong>free table</strong>.</li>
                    <li>Choose a category on the left, then tap items. Or type a name or <strong>short code</strong> into the search box and press <kbd>Enter</kbd> to add the first match.</li>
                    <li>If the item has variations or add-ons, a window opens. Choose Half / Full, tick extras, set the quantity and add a kitchen note such as "less spicy".</li>
                    <li>New items show in the cart on the right, highlighted yellow, until they are sent to the kitchen. Use <strong>+ / −</strong> to change quantities and <strong>+ note</strong> to add a note.</li>
                    <li>Use the <strong>person</strong> button above the cart for the number of guests and the customer's name and phone.</li>
                </ol>
                <div class="help-shots">
                    <x-help.shot name="pos-order" caption="New items in the cart, with live totals." />
                    <x-help.shot name="pos-item-modal" caption="Choosing a variation and extras." />
                </div>
                <p>The totals under the cart update as you add items, with GST worked out exactly as it will be on the bill. Prices always come from the menu, so they can't be altered by accident on the screen.</p>
                <x-help.tip>Item out of stock? <strong>Right-click</strong> it with a mouse to mark it out of stock. It turns grey and can't be added until you do the same again.</x-help.tip>

                <h3 id="pay">KOT, bill and payment</h3>
                <p>Three big buttons at the bottom of the cart:</p>
                <ul>
                    <li><strong>KOT</strong> (<kbd>F2</kbd>): sends the new items to the kitchen. One ticket is printed for each station involved. You can send KOTs as many times as you like while the guests keep ordering.</li>
                    <li><strong>Bill</strong> (<kbd>F3</kbd>): prints the bill. Any items not yet sent go to the kitchen first. The bill gets its number now. The table turns green.</li>
                    <li><strong>Settle</strong> (<kbd>F4</kbd>): takes payment and closes the order. The table becomes free again.</li>
                </ul>
                <p>In the Settle window, pick the payment mode (Cash, Card, UPI, Wallet, Due, Other) and the amount. For cash, enter the amount the guest handed over to see the <strong>change to return</strong>. To <strong>split</strong> the payment, click <em>+ Card</em>, <em>+ UPI</em>… and divide the amount. The <strong>Settle</strong> button turns on when the payments add up to the bill exactly.</p>
                <x-help.shot name="pos-settle" caption="Settling a bill with a split payment." />
                <x-help.tip><strong>Due</strong> (credit) needs the customer's name and phone number, and only roles allowed to give credit can use it.</x-help.tip>

                <h3 id="running">Running orders</h3>
                <p>Tap a blue table to open its order again. Items already sent show <em>KOT sent</em>. You can add more items and send another KOT. Sent items can't be edited, only cancelled:</p>
                <ul>
                    <li><strong>Cancel an item</strong> (the ✕ button): choose how many to cancel and give a <strong>reason</strong>. A cancellation slip prints in the kitchen with that reason, so nobody cooks it.</li>
                    <li><strong>Complimentary</strong> (the gift button): the item stays on the bill at zero.</li>
                </ul>
                <x-help.shot name="pos-running" caption="An order that is already in the kitchen." />

                <h3 id="discounts">Discounts</h3>
                <p>Click <strong>Discount</strong>, choose percent or a rupee amount, enter the value and a reason. The reason is required and is kept in the audit log. Staff can only go up to the outlet's discount limit; a manager or owner can give more. GST is worked out on the discounted amount, as the law requires.</p>
                <x-help.shot name="pos-discount" caption="Giving a discount." />

                <h3 id="pickup">Pick up and delivery</h3>
                <p>Use <strong>Pick Up</strong> (<kbd>F7</kbd>) or <strong>Delivery</strong> (<kbd>F8</kbd>) at the top. Add the customer's phone, name (and the address for delivery) with the person button. These orders don't need a table. Quick billing works well for pick up: add the items and press Settle straight away.</p>
                <x-help.shot name="pos-customer" caption="Customer details on a delivery order." />

                <h3 id="manage">Move, merge, reopen, reprint, cancel</h3>
                <p>The <strong>⋮ menu</strong> next to the order title has the less common actions:</p>
                <ul>
                    <li><strong>Move table</strong>: the guests changed tables. Pick a free table.</li>
                    <li><strong>Merge another order in</strong>: two tables joined together. All the items move to this order.</li>
                    <li><strong>Reopen bill</strong>: for a mistake on a printed bill, before it is paid. The bill number is kept. Needs permission.</li>
                    <li><strong>Reprint bill</strong>: prints a copy marked <em>DUPLICATE</em>.</li>
                    <li><strong>Cancel order</strong>: cancels everything. Anything already in the kitchen gets a cancellation slip. A reason is required once the kitchen has been told, and cancelling needs permission.</li>
                </ul>
                <x-help.shot name="pos-more" caption="The ⋮ menu of a running order." />
                <x-help.tip type="warning">A <strong>settled</strong> bill can't be edited, which keeps your accounts honest. If something is wrong, ask a manager.</x-help.tip>

                <h3 id="keys">Keyboard shortcuts</h3>
                <table class="table table-sm" style="max-width: 460px">
                    <tr><td><kbd>/</kbd></td><td>Search items</td></tr>
                    <tr><td><kbd>Enter</kbd> in search</td><td>Add the first match</td></tr>
                    <tr><td><kbd>F2</kbd></td><td>Send KOT</td></tr>
                    <tr><td><kbd>F3</kbd></td><td>Print bill</td></tr>
                    <tr><td><kbd>F4</kbd></td><td>Settle</td></tr>
                    <tr><td><kbd>F6</kbd></td><td>Back to the tables</td></tr>
                    <tr><td><kbd>F7</kbd> / <kbd>F8</kbd></td><td>New pick up / delivery order</td></tr>
                    <tr><td><kbd>Esc</kbd></td><td>Close a window, or go back to the tables</td></tr>
                </table>
            </section>

            {{-- ===================== 5. CAPTAIN ===================== --}}
            <section id="captain">
                <h2>5. The waiter's phone screen</h2>
                <p>Waiters (the <strong>Captain</strong> role) take orders at the table on their phone. They sign in with their own username and password and land on this screen. It does ordering only: printing bills and taking payment stay at the counter.</p>
                <ol class="steps">
                    <li><strong>Tables</strong>: choose an area, then tap a table. Blue tables already have an order.</li>
                    <li><strong>Menu tab</strong>: search or pick a category, and tap an item. Variations and extras open in a panel from the bottom, with quantity and a note for the kitchen.</li>
                    <li><strong>Order tab</strong>: see what is already in the kitchen and what is new. Change quantities, add notes, set the number of guests.</li>
                    <li>Tap <strong>Send KOT</strong>. The kitchen prints it, and you are back at the tables.</li>
                </ol>
                <div class="help-shots">
                    <x-help.shot name="captain-tables" caption="Tables." :phone="true" />
                    <x-help.shot name="captain-menu" caption="Menu tab." :phone="true" />
                    <x-help.shot name="captain-sheet" caption="Choosing a variation." :phone="true" />
                    <x-help.shot name="captain-order" caption="Order tab and Send KOT." :phone="true" />
                </div>
                <x-help.tip>Managers and cashiers can open this screen too, from the account menu on the billing screen. Add the page to the phone's home screen for one-tap access (see <a href="#start">Installing it as an app</a>).</x-help.tip>
            </section>

            {{-- ===================== 6. PRINTING ===================== --}}
            <section id="printing">
                <h2>6. Printing</h2>
                <p>The app prints two kinds of tickets: <strong>KOTs</strong> for the kitchen and <strong>bills</strong> for the guest.</p>

                <h3>Network printers</h3>
                <p>If you added <a href="#printers">printers</a>, tickets print straight from the server the moment you press KOT or Bill, with no print window. KOTs go to the printer of each station. Bills go to the printer marked <em>Print bills</em>. The printers must be on the same network as the POS server.</p>
                <p>If a printer is switched off or can't be reached, the app does <strong>not</strong> wait around. It shows a warning and opens the ticket in the browser's print window instead, so the order is never held up.</p>

                <h3>Printing from the browser</h3>
                <p>With no printers set up, a print window opens after KOT and Bill. It is laid out for 80 mm receipt paper. In the browser's print dialog:</p>
                <ul>
                    <li>choose your receipt printer, and set <strong>paper size</strong> to 80 mm (or your roll's width);</li>
                    <li>set <strong>margins</strong> to <em>None</em> or <em>Minimum</em>, and turn <strong>Headers and footers</strong> off;</li>
                    <li>tick <em>Remember settings</em> if your browser offers it, so you only do this once.</li>
                </ul>
                <div class="help-shots">
                    <x-help.shot name="bill-print" caption="A printed bill." />
                    <x-help.shot name="kot-print" caption="A kitchen order ticket." />
                </div>
                <x-help.tip type="warning">If the print window never appears, your browser is blocking pop-ups for the POS address. Click the blocked-pop-up icon in the address bar and choose <em>Always allow</em>.</x-help.tip>
                <x-help.tip>You can print a KOT by hand any time and give it to the captain or the cook: open the order under <a href="#orders">Orders</a> and click <strong>Print</strong> next to the KOT. The same page can reprint the bill.</x-help.tip>
            </section>

            {{-- ===================== 7. ORDERS ===================== --}}
            <section id="orders">
                <h2>7. Orders</h2>
                <p><strong>Billing → Orders</strong> lists the orders of the current business day. Pick another date to look at an earlier day, filter by status, or search by bill number, order number or customer. The total of settled orders is at the bottom.</p>
                <x-help.shot name="orders-list" caption="Today's orders." />
                <p>Click the eye icon to see one order in full: items, taxes, who was the captain, every payment and every KOT. <strong>Open</strong> takes a running order back to the billing screen.</p>
                <x-help.shot name="order-detail" caption="One order in detail, with a Print link for each KOT." />
            </section>

            {{-- ===================== 8. DAY END ===================== --}}
            <section id="dayend">
                <h2>8. Cash and the day end</h2>
                <p>The app works in <strong>business days</strong>. A day starts with the first order and stays open until you run the <strong>day end</strong>, even after midnight, so a late-night bill belongs to the evening it started in. Find it under <strong>Billing → Day end &amp; cash</strong>.</p>
                <h3>During the day</h3>
                <ul>
                    <li><strong>Opening cash</strong>: the money in the drawer when you start. Enter it once and click <em>Set opening</em>.</li>
                    <li><strong>Cash in / out</strong>: record money put into or taken out of the drawer (a float, milk bought, a withdrawal) with a reason. These feed the expected cash.</li>
                    <li>The page always shows sales so far, the split by payment mode, and the <strong>cash that should be in the drawer</strong>.</li>
                </ul>
                <x-help.shot name="day-end" caption="The day-end page." />
                <h3>Closing the day</h3>
                <ol class="steps">
                    <li>Settle or cancel every running order. The day can't close while any are open, and the page lists them.</li>
                    <li>Count the cash and enter how many notes of each value you have. The page shows the difference from the expected amount.</li>
                    <li>Add a note if you like and click <strong>Close the day</strong>.</li>
                </ol>
                <p>The figures are saved as a <strong>day-end report</strong> (gross sales, discounts, each tax, net sales, orders by type and payment mode, cash count and difference). You can print it, and find it again under <em>Past days</em>. The next order automatically starts a new day.</p>
                <x-help.shot name="day-report" caption="The day-end report." />
            </section>

            {{-- ===================== 9. STAFF ===================== --}}
            <section id="staff">
                <h2>9. Staff and roles</h2>
                <p>Under <strong>People</strong>. You need the <em>Manage staff and roles</em> permission, which owners have.</p>
                <h3>Staff</h3>
                <p>Click <strong>Add staff</strong>, enter the name, a username and a password, and choose the person's <strong>role</strong>. <strong>Works at</strong> limits them to one outlet; leave it on <em>All outlets</em> for owners and managers. To change a password, open the person and type a new one. To stop someone signing in without deleting them, switch off <strong>Can sign in</strong>: if they are signed in right now, they are signed out at their next click. Removing a person keeps all their past orders.</p>
                <div class="help-shots">
                    <x-help.shot name="staff" caption="Staff list." />
                    <x-help.shot name="staff-form" caption="Adding a staff member." />
                </div>
                <h3>Roles</h3>
                <p>A role is a named set of permissions. Use the built-in ones, change them, or add your own, for example a <em>Supervisor</em> who can give discounts and see reports but can't cancel bills. Tick the permissions the role should have.</p>
                <div class="help-shots">
                    <x-help.shot name="roles" caption="Roles." />
                    <x-help.shot name="role-form" caption="Choosing permissions for a role." />
                </div>
                <x-help.tip>The app protects you from locking yourself out. You can't deactivate or delete yourself or the last owner. And nobody can give a role (or edit someone) with more access than they have themselves, so a manager allowed to manage staff can't create an owner.</x-help.tip>
            </section>

            {{-- ===================== 10. FAQ ===================== --}}
            <section id="faq">
                <h2>10. Questions and fixes</h2>

                <h3>An item is missing on the billing screen</h3>
                <p>Check that the item is switched <strong>on</strong> in Menu → Items, that its category is active, and that it is not marked out of stock (greyed out; right-click to switch back).</p>

                <h3>The printer doesn't print</h3>
                <p>Use <strong>Test</strong> on the Printers page. If it says it could not reach the printer, check that the printer is on, on the same network, and that the IP address is right (print its self-test page to confirm; the address can change unless it is fixed in the router). In the meantime, tickets still open in the browser so work continues.</p>

                <h3>A table still shows as running but the guests have gone</h3>
                <p>Tap it and settle the order, or cancel it from the ⋮ menu with a reason.</p>

                <h3>The day end says I have running orders</h3>
                <p>Every order must be settled or cancelled first. The page lists them with a link to each.</p>

                <h3>I need to correct a bill that is already paid</h3>
                <p>Settled bills can't be edited. Record the correction your usual way (for example a note in the day-end report) and speak to the owner.</p>

                <h3>I forgot my password</h3>
                <p>Ask the owner to open you under People → Staff and set a new password. If the owner forgets theirs, it can be reset from the server by whoever looks after it.</p>

                <h3>Keeping your data safe</h3>
                <p>All your data is in one database on the POS server. Ask whoever looks after the server to take a <strong>backup every day</strong> (for example with MySQL's <code>mysqldump</code>, or the backup tool in WAMP) and to keep a copy off the computer, such as on a USB drive or cloud storage.</p>

                <h3>Is there a user who sees everything for several outlets?</h3>
                <p>Yes. Staff with <em>Works at: All outlets</em> get an outlet switcher at the top of the screen to move between outlets.</p>
            </section>
        </div>
    </div>
</x-layouts.app>
