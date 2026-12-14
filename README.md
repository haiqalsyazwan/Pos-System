# Counterline POS

Counterline is a single-store POS built with Laravel 13, Inertia, React, and SQLite. It includes a searchable register, printable receipts, sales and payment history, inventory movements, purchase receiving, shift reconciliation, CSV reports, and staff access control.

## Local setup

Use PHP 8.4 or newer, Composer, Node 22.21 or newer, and the PHP SQLite extensions.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder
npm ci
npm run build
php artisan serve
```

For frontend development, run `npm run dev` in another terminal. Set the store name, ISO currency code, and tax rate in `.env` before taking sales. `POS_TAX_BASIS_POINTS=600` applies 6% tax to the order after any discount. The database is intended to track one currency.

Create a verified Admin account with Tinker on a new installation. Use a unique password and replace the example email.

```bash
php artisan tinker
```

```php
$admin = App\Models\User::create([
    'name' => 'Store Administrator',
    'email' => 'admin@example.com',
    'password' => 'replace-with-a-unique-password',
]);
$admin->forceFill(['email_verified_at' => now()])->save();
$admin->assignRole('Admin');
```

Counterline is for staff use. Sign in as an Admin and use **Staff** to create employee accounts. Create categories, products, suppliers, and a register, then add stock through **Inventory → Adjust** or receive a purchase order. Open a shift before taking a sale. Closing a shift compares counted cash with the opening float and recorded cash transactions.

On a purchase order, select **Receive delivery** and enter the quantities that arrived. Only those quantities are added to inventory. The order stays open until all items are received. Once the first delivery is recorded, the order lines are locked to preserve the delivery history. Use **Suppliers → Order history** to review a supplier's past orders and outstanding quantities.

For prepared food, create each ingredient from **Products → Add product** and choose grams, millilitres, or pieces as its stock unit. Receive ingredient purchases or add starting stock in **Inventory**. Open **Recipe** on the sellable product and enter ingredient amounts per serving. Checkout deducts those amounts and blocks sales when ingredients run short. Use **Inventory → Record waste** to deduct discarded stock with a reason. Refunds and cancellations leave ingredients used for prepared items deducted.

Cash checkout calculates change. A card or transfer entry records a payment already completed on an external terminal or banking app. A refund or cancellation records a full reversal and returns the items to inventory. Complete any external refund through the original payment provider.

In **Reports → Product sales & profit**, choose a date range to see units sold, net sales before tax, product cost, and gross profit by product. Checkout saves the ingredient or unit cost for each sale, so editing a recipe or cost affects future sales only. Set a fractional recipe cost per gram, millilitre, or piece on the ingredient when needed. Older sales appear in sales totals with unavailable costs. Refunds apply to the original sale date, and ingredients used in refunded meals remain a cost.

### Demo data

For a disposable local database, set `POS_DEMO=true`, then run:

```bash
php artisan db:seed --class=DemoPosSeeder
```

| Role    | Email               | Password     |
| ------- | ------------------- | ------------ |
| Admin   | `admin@gmail.com`   | `admin123`   |
| Manager | `manager@gmail.com` | `manager123` |
| Cashier | `cashier@gmail.com` | `cashier123` |

The demo also includes an eight-item café catalog and an open register shift under `demo@counterline.test`. Its default password is `CounterlineDemo2026!`. Set `POS_DEMO_PASSWORD` to a value of at least 12 characters before seeding to override that account’s default. Reseeding preserves existing accounts’ passwords and roles.

The sample history includes six customers, 21 sales over the last seven days with cash, card, and transfer payments, seven reconciled shifts, and two purchase orders (one received and one pending). Sales and received purchases also populate the stock movement ledger. Rerunning the seeder preserves the existing sample history.

### Verification

```bash
npm run types:check
php artisan test
```
