# NAS Group ERP

A multi-company ERP system built for **NAS Group**. Three businesses run from one codebase with shared users and company-scoped access.

---

## Companies

| Company | Business | Slug | URL prefix |
|---|---|---|---|
| **Chevron Lines Ltd.** | C&F customs clearing | `chevron-lines` | `/chevron` |
| **NAS Freights & Logistics** | Freight and logistics (export, import, transport) | `nas-freights` | `/nas-freights` |
| **NAS Trading** | Trading and import | `nas-trading` | `/nas-trading` |

Each company has its own branches. A user picks a company, then a branch.

---

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 12
- **Database:** MySQL (tests run on in-memory SQLite)
- **Frontend:** Bootstrap 5, jQuery, DataTables (server-side), SweetAlert2, Select2, loaded from CDN
- **Lists:** `yajra/laravel-datatables-oracle`
- **PDF:** `barryvdh/laravel-dompdf`
- **Excel:** `phpoffice/phpspreadsheet`
- **Activity log:** `spatie/laravel-activitylog`
- **Auth:** custom session login by username or email (no Breeze or Jetstream)

---

## Features

### Chevron Lines (C&F)

- **Jobs:** Import and Export, Regular and Transport; several pack, weight and assessable value lines; container and LCL lines; job supplier
- **Job expenses:** expense heads and categories, draft approval
- **Bills:** one per job and bill type; item-wise VAT; Receiptable or Non-receiptable items; amounts may be minus or blank
- **Customer billing rules:** commission table, fixed charges and notes, including container-wise charges
- **Customer print formats:** a separate bill print for each customer layout, with a General fallback, a format switcher and a Bill Format Guide
- **Money receipts:** bill payment and advance, partial collection, AIT, VAT, settlement
- **Numbering:** job and bill prefixes per job type and branch; customer prefix in bill numbers
- **Main branch:** sees every branch and can work on other branches' jobs, expenses, bills and receipts within set limits
- **Reports:** Job Expense, Job Expense Summary, Job Bill

### NAS Freights & Logistics

- **RFQ:** import quotations with buy and quote rates; one RFQ can have many booking jobs
- **Import bookings/jobs:** Sea, Air and Road shipments, financial summary, job expenses, bills and invoice prints
- **Export bookings/jobs:** Party Documents (party invoice, B/L, HAWB/HBL, EXP, S.B.), transport, job expenses and bills
- **Transport:** bookings, cover vans, customer bills, supplier bills and supplier payments
- **Money receipts:** separate for export, import and transport
- **Accounts follow-up:** due lists
- **Reports:** Booking, Bill Details, Party Bill Summary, Mushak-6.3 print

### NAS Trading

- LCs, LC expenses and LC bill statements
- Shipments and deliveries
- Customer bills, money receipts and due lists
- Masters: customers, suppliers, importers, C&F agents, PSI companies, transport companies, ports, items, expense heads, banks

### Accounting

- Chart of accounts, fund (cash and bank) ledgers and party ledgers
- Vouchers posted from money receipts, job expenses and bills
- Job cost kept as Work in Process until the bill moves it to cost of sales
- Bank and cash statement upload with ledger pick and partial settlement
- Ledger reports

### Administration

- Companies, employees, designations, users
- Roles and permissions
- Activity log, "My Activity Log", and Created by / Updated by on records

---

## Project Structure

```
app/
  Http/Controllers/
    Chevron/          # Chevron Lines
    NasFreights/      # NAS Freights
    NasTrading/       # NAS Trading
    Admin/            # Admin and Accounting
    Api/              # Bulk import endpoints
    Shared/           # Base controllers shared by the companies
  Models/
    Chevron/          # ChevronXxx
    NasFreights/      # NasFreightsXxx
    NasTrading/       # NasTradingXxx
  Services/           # Business logic (accounting, billing, receipts)
routes/
  web.php             # Login, company picker, admin
  chevron.php         # /chevron/*
  nas-freights.php    # /nas-freights/*
  nas-trading.php     # /nas-trading/*
  api.php             # Excel imports, preview then confirm
resources/views/
  admin/  chevron/  nas-freights/  nas-trading/  shared/  layouts/
context/plans/        # Design and implementation plans
tests/                # PHPUnit
```

---

## Setup

```bash
git clone https://github.com/tushar2499/cnf-erp.git
cd cnf-erp
composer install
npm install                  # needed by composer dev
cp .env.example .env
php artisan key:generate
```

`.env.example` defaults to SQLite. Set `DB_CONNECTION=mysql` and the `DB_*` values in `.env`, then:

```bash
php artisan migrate
php artisan db:seed                              # companies, branches, expense heads, first user
php artisan db:seed --class=PermissionSeeder
php artisan storage:link
```

The first user's login is in `database/seeders/DatabaseSeeder.php`. Change its password after the first sign-in.

---

## Development

```bash
composer dev                 # server, queue, logs and Vite
# or
php artisan serve            # http://localhost:8000

composer test                # all tests
php artisan test --compact tests/Feature/ExampleTest.php
vendor/bin/pint              # code style
```

---

## Plans

[`context/plans/README.md`](context/plans/README.md) lists every plan with its status. Features still being built or checked are marked there.

---

## Built By

**Advertising For Business – A4B**
