# Smart Food Waste Reduction & Food Rescue Management System

A DBMS course project. Food businesses list surplus food, verified NGOs request it, volunteers deliver it,
and the organizations give it free to people in need. The system also tracks inventory batches, expiry,
production, sales and waste.

**Stack:** PHP 8 (PDO, prepared statements) · MySQL 8 / MariaDB 10.5+ (InnoDB) · Bootstrap 5 · Chart.js · XAMPP

## Roles
| Role | What they do |
|---|---|
| ADMIN | Approve/reject businesses and organizations, block users, monitor listings/requests/payments, handle complaints, see analytics |
| BUSINESS | Products, batches, production, sales, waste, listings (DONATION / DISCOUNTED_SALE), approve/reject requests, reports |
| ORG | Browse food, request, pay (simulated), manage volunteers and beneficiaries, assign deliveries, record distribution, reports |
| VOLUNTEER | Set availability, see own tasks, mark Picked Up / Delivered |

Beneficiaries (people who receive food) have no login. Only the organization pays, never the volunteer.

## Setup (XAMPP on Windows)
1. Install XAMPP. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this folder to `C:\xampp\htdocs\food_rescue`.
3. Open http://localhost/phpmyadmin
   - **Import** tab -> choose `database/schema.sql` -> Go (creates the database and 26 tables).
   - Click `smart_food_rescue_db` on the left -> **Import** tab -> choose `database/seed.sql` -> Go.
4. Open http://localhost/food_rescue/database/set_demo_passwords.php once, then **delete** that file.
5. Check the install: http://localhost/food_rescue/database/check_install.php (26 tables) and
   http://localhost/food_rescue/database/run_acceptance_tests.php (database rules).
6. Open http://localhost/food_rescue/

If your MySQL root password is not empty, change `DB_PASS` in `config/db.php`.
Charts need internet (Chart.js and Bootstrap come from a CDN).

## Demo logins (password for all: `Test@1234`)
| Role | Email |
|---|---|
| Admin | admin@foodrescue.test |
| Business (bakery) | bakery@foodrescue.test |
| Business (restaurant) | restaurant@foodrescue.test |
| Organization 1 | org1@foodrescue.test |
| Organization 2 | org2@foodrescue.test |
| Volunteers | vol1@foodrescue.test, vol2@foodrescue.test, vol3@foodrescue.test |

vol1 and vol2 belong to Organization 1, vol3 to Organization 2.
New BUSINESS and ORG registrations stay PENDING until the admin approves them. Volunteers are active at once.

## Quick walk-through
**Donation (free):** Business creates a DONATION listing -> Org requests -> Business approves (stock reserved)
-> Org assigns a volunteer -> Volunteer marks Picked Up, then Delivered -> Org records the distribution
-> request and listing become COMPLETED.

**Discounted sale:** same, but after approval the Org pays (simulated "Pay Now") before assigning a volunteer.
A failed payment releases the reserved stock.

**Waste:** Business records spoiled/expired food (Waste page). Every batch movement is written to `Inventory_Transactions`.

## Chat and light/dark mode (extra features)
- **Light / dark mode:** the moon/sun button in the top bar. The choice is remembered; first visit follows your computer's setting.
- **Chat (text messages only):** the chat icon in the top bar, or `chat.php`. One extra table `Messages` is used (so 26 tables of the brief + 1).
  Create it once by opening `http://localhost/food_rescue/database/install_chat.php`.

| Role | Can chat with |
|---|---|
| ADMIN | Businesses, Organizations |
| BUSINESS | Admin, Organizations |
| ORG | Admin, Businesses, the volunteers of its own organization |
| VOLUNTEER | Only the organizations it belongs to |

## Settings (.env) and secrets
`config/db.php` reads its settings from environment variables or from a `.env` file in the project folder.
Copy `.env.example` to `.env` and edit it when your database is not the XAMPP default. **Never upload `.env` to GitHub** (it is in `.gitignore`).
Without a `.env` file the XAMPP defaults are used (localhost, root, empty password).

## Team parts (3 contributors)
| Part | Area | Details |
|---|---|---|
| 1 | Core platform: database, config, login/register, layout/theme, home page | `docs/contributors/PART1_CORE_PLATFORM.md` |
| 2 | Business and marketplace: inventory, listings, requests, payment, expiry | `docs/contributors/PART2_BUSINESS_MARKETPLACE.md` |
| 3 | Organizations, volunteers, admin, chat, notifications, complaints, docs | `docs/contributors/PART3_ORG_VOLUNTEER_ADMIN_CHAT.md` |

The file-by-file list is in `docs/FILE_OWNERSHIP.md`.

## Folder structure
```
food_rescue/
  config/db.php           database connection (PDO, timezone Asia/Dhaka)
  includes/               auth, helpers, header/footer, inventory, listings, stats helpers
  auth/                   register, login, logout
  admin/                  dashboard, verify, users, monitor, complaints
  business/               dashboard, products, batches, production, sales, waste, listings, requests, reports
  org/                    dashboard, browse, requests, pay, volunteers, beneficiaries, distribution, reports
  volunteer/              dashboard, tasks
  cron/expire_check.php   expires batches and listings (also done automatically on page loads)
  database/               schema.sql, seed.sql, check_install.php, run_acceptance_tests.php
  docs/                   VIVA_NOTES.md, TEST_CHECKLIST.md
  assets/css/style.css
  index.php, notifications.php, complaints.php, chat.php, chat_api.php
```

## Reset the database
phpMyAdmin: drop `smart_food_rescue_db`, import `schema.sql` and `seed.sql` again, then run step 4 again.

## Documents
- `docs/TEST_CHECKLIST.md` - acceptance tests (brief Section 10) with exact steps
- `docs/VIVA_NOTES.md` - ER explanation, normalization, transactions, likely viva questions

## Troubleshooting
| Problem | Fix |
|---|---|
| Blank page | Read the last line of `C:\xampp\apache\logs\error.log` |
| "Database connection failed" | MySQL not running, or wrong `DB_PASS` in `config/db.php` |
| 404 | Folder must be exactly `htdocs\food_rescue` |
| Charts missing | No internet access for the Chart.js CDN |
| CHECK constraint test fails | MySQL older than 8.0.16 / MariaDB older than 10.2 - update XAMPP |
