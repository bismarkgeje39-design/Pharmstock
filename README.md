# PharmStock — Intelligent Pharmacy Inventory & Restock Decision Support System

**PharmStock** is a BTech Computer Science Information Systems & AI group project built with **PHP 8**, **HTML**, **Tailwind CSS**, and **MySQL (`phpMyAdmin` / InnoDB)**. It integrates all three Information Systems tiers (**TPS**, **MIS**, and **AI DSS**) together with **Role-Based Access Control (RBAC)** and **FEFO (First-Expired, First-Out)** medication batch tracking.

---

## Key Features

### 1. First-Time Setup & Role-Based Governance (`setup_admin.php`, `login.php`, `staff.php`)
- **Initial Admin Registration (`setup_admin.php`):** On a fresh database (`0` admins), the pharmacy owner creates the Administrator username and password and seeds the initial suppliers, 8 drug batches, 14-day sales history, and draft Purchase Orders. Once created, setup locks automatically.
- **Hire & Sack Employees (`staff.php`):** Administrators create employee accounts (username + password), reset passwords, and can click **Sack / Revoke Access** (`is_active = 0`) at any time. Revoked employees are immediately kicked out of active sessions (`db.php`) and blocked at `login.php` with an `HTTP 403 Access Denied` audit entry.
- **Role Restrictions:** Employees see only the POS Cashier terminal (`pos.php`); Admin controls (`dashboard.php`, `inventory.php`, `ai_forecast.php`, `staff.php`) stay locked.

### 2. Transaction Processing System — TPS (`pos.php`)
- Search and filter medications by therapeutic category (**Antimalarial**, **Antibiotic**, **Analgesic**, **Vitamin**, **Antidiabetic**), sorted automatically by **FEFO** (`expiry_date ASC`).
- Interactive shopping cart with live **5% NHIL/Tax** calculation, payment methods (**Mobile Money**, **Cash**, **Card**), atomic MySQL stock deduction, and printable sales receipts.

### 3. Management Information System — MIS (`dashboard.php`)
- Live operational KPIs: **Today's Revenue**, **Active Drug Batches**, **Low-Stock Alerts**, and **Near-Expiry Batches (<= 60 days)**.
- 7-day sales revenue bar chart, inventory asset valuation breakdown by category, audit activity feed, and one-click **CSV Report Export** (`pharmstock_mis_report.csv`).

### 4. Decision Support System & AI Forecasting — DSS (`ai_forecast.php`)
- **14-Day Weighted Trend Demand Forecasting:** Computes 7-day vs. prior 7-day demand velocity directly from MySQL sales items to calculate days-until-stockout risk levels and recommended Purchase Order quantities.
- **Purchase Order Workflow:** Draft, Approve, and Mark Delivered (`+Restock` adds ordered packs straight into `drugs.stock_qty`).
- **Ask PharmStock AI:** Natural-language assistant grounded in live MySQL inventory, expiry, and revenue tables (supports optional `GEMINI_API_KEY` plus an offline SQL-grounded rule engine).

### 5. Database Management & Audit Trail (`inventory.php`, `database.sql`)
- Full Administrator CRUD for drug batches and pharmaceutical suppliers, with audit-safe stock zeroing when batches are referenced by historical sales or Purchase Orders.
- Normalized **7-table InnoDB relational schema** with foreign keys (`users`, `suppliers`, `drugs`, `sales`, `sale_items`, `purchase_orders`, `audit_logs`) ready for **phpMyAdmin Designer** ERD visualization.

---

## Project Architecture (12 Core Files)

| File | Layer | Responsibility |
| :--- | :--- | :--- |
| `database.sql` | Database | Creates `pharmstock` database and 7 InnoDB tables with foreign keys |
| `db.php` | Core / Security | MySQL connection, currency formatter, audit helper, live `is_active` session check |
| `index.php` | Router | Smart entry point (`setup_admin.php` -> `login.php` -> role home) |
| `nav.php` | UI Shell | Shared HTML layout, responsive dark-teal sidebar, flash alerts |
| `style.css` | Styles | Compiled Tailwind CSS stylesheet (works 100% offline in XAMPP) |
| `setup_admin.php` | RBAC Setup | One-time Admin registration and sample pharmacy data initialization |
| `login.php` | Auth | Username/password login, sign-out, HTTP `403` blocked-login protection |
| `staff.php` | Admin RBAC | Hire staff, reset passwords, revoke/restore login access |
| `inventory.php` | Admin CRUD | Add/update/delete drug batches, suppliers, and database audit logs |
| `pos.php` | TPS | Live POS checkout terminal and atomic MySQL stock deduction |
| `dashboard.php` | MIS | Executive KPIs, 7-day revenue chart, expiry/stock alerts, CSV export |
| `ai_forecast.php` | DSS / AI | Demand velocity forecasting, Purchase Order restocking, Ask PharmStock AI |

---

## Running Locally with XAMPP (Windows / macOS / Linux)

1. Copy this folder into your XAMPP web root:
   - Windows: `C:\xampp\htdocs\pharmstock`
   - macOS: `/Applications/XAMPP/htdocs/pharmstock`
   - Linux: `/opt/lampp/htdocs/pharmstock`
2. Start **Apache** and **MySQL** in the **XAMPP Control Panel**.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`), go to the **SQL** tab, import/paste [`database.sql`](database.sql), and click **Go**.
4. Open `http://localhost/pharmstock` in your browser to create your Administrator account and begin.
