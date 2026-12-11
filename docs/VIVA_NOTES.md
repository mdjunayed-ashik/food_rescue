# Viva notes

## 1. Project in two sentences
A platform where food businesses list surplus food (free donation or discounted sale), verified NGOs request it,
volunteers deliver it, and the NGO distributes it free to beneficiaries. The database tracks inventory batches,
expiry, production, sales, waste, reservations, payments, deliveries and every distribution.

## 2. ER explanation (26 tables of the brief + 1 extra chat table)

**Identity**
- `Users` is the login table. A user has at most one profile row: `Businesses`, `Organizations` or `Volunteers` (1 : 0..1, `user_id` is UNIQUE).
- `Organization_Members` links Organizations and Users (many-to-many, UNIQUE(organization_id, user_id)). It says which volunteers belong to which NGO.

**Catalog and stock**
- `Food_Categories` 1 : M `Food_Products`. `Businesses` 1 : M `Food_Products`.
- `Food_Products` 1 : M `Inventory_Batches` (purchased stock with expiry) and 1 : M `Production_Records` (cooked food with safe_until).
- `Production_Records` 1 : M `Sales_Records`.
- `Inventory_Batches` 1 : M `Inventory_Transactions` (the stock ledger: PURCHASE, WASTE, RESERVATION, RELEASE, RESCUE).
- `Waste_Records` belongs to exactly ONE source: a batch OR a production record (CHECK constraint).

**Rescue workflow**
- `Businesses` 1 : M `Food_Listings`. A listing has exactly one source (batch XOR production) and a type (DONATION price 0, DISCOUNTED_SALE 0 < price < original).
- `Food_Listings` 1 : M `Food_Requests` M : 1 `Organizations`.
- `Food_Requests` 1 : 0..1 `Transactions` (request_id UNIQUE) 1 : M `Payments`. Donations never get a Transactions row.
- `Food_Requests` 1 : M `Deliveries` M : 1 `Volunteers`.
- `Deliveries` 1 : M `Distribution_Records` M : 1 `Organizations`.
- `Distribution_Records` 1 : M `Distribution_Items` M : 1 `Food_Products`.
- `Distribution_Items` 1 : M `Beneficiary_Allocations` M : 1 `Beneficiaries`. This is the junction table: many items go to many beneficiaries.
- `Beneficiaries` M : 1 `Organizations` (they have no login).

**Chat (extra feature)**: `Messages` (sender_id and receiver_id both reference `Users`; one row = one text message, `is_read` flag).

**Support**: `Notifications`, `Complaints` (to Users), `Listing_Status_History` (audit trail of listing status changes), `Organization_Verifications` (documents), `Product_Images`.

```mermaid
erDiagram
  Users ||--o| Businesses : has
  Users ||--o| Organizations : has
  Users ||--o| Volunteers : has
  Organizations ||--o{ Organization_Members : has
  Users ||--o{ Organization_Members : joins
  Businesses ||--o{ Food_Products : owns
  Food_Categories ||--o{ Food_Products : groups
  Food_Products ||--o{ Inventory_Batches : has
  Food_Products ||--o{ Production_Records : has
  Production_Records ||--o{ Sales_Records : has
  Inventory_Batches ||--o{ Inventory_Transactions : ledger
  Inventory_Batches ||--o{ Waste_Records : source
  Production_Records ||--o{ Waste_Records : source
  Businesses ||--o{ Food_Listings : creates
  Inventory_Batches ||--o{ Food_Listings : source
  Production_Records ||--o{ Food_Listings : source
  Food_Listings ||--o{ Food_Requests : receives
  Organizations ||--o{ Food_Requests : sends
  Food_Requests ||--o| Transactions : paid_by
  Transactions ||--o{ Payments : has
  Food_Requests ||--o{ Deliveries : delivered_by
  Volunteers ||--o{ Deliveries : does
  Deliveries ||--o{ Distribution_Records : leads_to
  Organizations ||--o{ Distribution_Records : records
  Distribution_Records ||--o{ Distribution_Items : contains
  Distribution_Items ||--o{ Beneficiary_Allocations : split_into
  Beneficiaries ||--o{ Beneficiary_Allocations : receives
  Organizations ||--o{ Beneficiaries : manages
```
(Paste the block into https://mermaid.live to get a picture for your slides.)

## 3. Normalization

- **1NF**: every column holds one atomic value and there are no repeating groups. A distribution does not store "a list of beneficiaries" in one column: it is split into `Distribution_Records` -> `Distribution_Items` -> `Beneficiary_Allocations`.
- **2NF**: every table has a single-column primary key (surrogate id), so no attribute depends on only a part of a key. Pairs that must be unique use a UNIQUE constraint, e.g. (product_id, batch_number), (organization_id, user_id).
- **3NF**: no non-key attribute depends on another non-key attribute. Examples: the owner's name and email live only in `Users`, not in `Businesses`; the category name lives only in `Food_Categories`; the product name only in `Food_Products`.
- **Stock is derived, not stored**: `Inventory_Batches.quantity` is the quantity *received*. Available stock is calculated from `Inventory_Transactions`, so there is no second copy that can go out of date (no update anomaly).

**Controlled redundancy (say this if asked):** some values are intentionally stored as a *snapshot* so history stays correct when the source changes later:
`Food_Listings.original_price / discounted_price` (price at listing time), `Transactions.amount` (what was really paid),
`Deliveries.pickup_location / delivery_location` (addresses at delivery time), `Distribution_Records.total_people` (people reached that day), and `Food_Listings.product_id` (kept next to the source for simple queries, as given in the brief's schema).

## 4. Transactions, locking and concurrency

**ACID in this project**
- **Atomicity**: several rows change together or not at all. Example: approving a request updates the request, writes a RESERVATION row, may set the listing RESERVED and writes a history row. If any step fails we `ROLLBACK`.
- **Consistency**: CHECK, UNIQUE and FOREIGN KEY constraints keep the data valid even if the PHP code has a bug (`database/run_acceptance_tests.php` proves it).
- **Isolation**: InnoDB (default REPEATABLE READ) plus `SELECT ... FOR UPDATE` row locks.
- **Durability**: InnoDB commits are permanent.

**Where transactions are used**
| Action | File | What is locked / written |
|---|---|---|
| Register | `auth/register.php` | Users + profile row together |
| Admin approve/reject | `admin/verify.php` | profile row locked, Users status, notification |
| Add batch / waste | `business/batches.php`, `waste.php` | batch + ledger row, source row locked |
| Sale | `business/sales.php` | production row locked, so no overselling |
| Create listing | `business/listings.php` | source row locked, quantity re-checked |
| **Approve request** | `business/requests.php` | listing, request, source locked; RESERVATION row; status history |
| Pay / failed payment | `org/pay.php` | Transactions + Payments; failed payment writes RELEASE |
| Assign volunteer | `org/volunteers.php` | listing, request, volunteer locked |
| Picked up / delivered | `volunteer/tasks.php` | listing and delivery locked |
| **Distribution** | `org/distribution.php` | records + items + allocations + request/listing COMPLETED + RESCUE row |
| Expiry | `includes/listings.php` | listing locked, requests cancelled, stock released |

**The "last quantity" example (Section 10, test 7)**
Listing has 10. Org A and Org B both ask for 8 (both PENDING). The business approves A: the listing row is locked with `FOR UPDATE`,
remaining (10) >= 8, request becomes APPROVED, remaining is now 2. When B is approved the same check runs and fails (2 < 8).
If both approvals happen at the same moment, the second transaction *waits* for the lock, then reads the new remaining value, so over-reservation is impossible.

**Lock order and deadlocks**: every flow locks the **listing row first**, then request, then delivery/source/volunteer. Using one fixed order prevents deadlocks.
Locks are taken first and normal reads come after, so each transaction sees the latest committed data. If MySQL ever aborts a transaction, the PHP `catch` does a rollback and shows a friendly message.

## 5. Constraints used
- **CHECK**: quantity > 0, family_size > 0, DONATION price = 0, DISCOUNTED_SALE 0 < price < original, listing/waste/verification have exactly one source.
- **UNIQUE**: Users.email, (product_id, batch_number), (organization_id, user_id), Transactions.request_id, Food_Categories.category_name.
- **FOREIGN KEY**: every relationship; deleting something that is still used is refused (e.g. a product with batches).
- **ENUM**: all statuses and types.

## 6. SQL concepts and where they appear
| Concept | Example |
|---|---|
| INNER JOIN (3-5 tables) | request -> listing -> product -> business -> organization (`business/requests.php`) |
| LEFT JOIN | waste from batch OR production (`business/waste.php`, reports) |
| Subquery / correlated subquery | `remaining` quantity of a listing; batch available stock |
| NOT EXISTS | deliveries still waiting for distribution (`org/distribution.php`) |
| GROUP BY + SUM/COUNT | dashboards and reports |
| COUNT(DISTINCT) | beneficiaries served |
| Conditional aggregation `SUM(CASE WHEN ...)` | stock reconciliation from the ledger (`business/reports.php`) |
| Transactions, `FOR UPDATE` | see section 4 |
| Audit table | `Listing_Status_History` |

## 7. Security
Passwords with `password_hash` / `password_verify`; all SQL through PDO prepared statements; output escaped with `htmlspecialchars` (the `e()` helper);
CSRF token on every POST form; `session_regenerate_id` on login; role guard on every page; users only touch their own rows (`business_id` / `organization_id` / `volunteer_id` in the WHERE);
server-side validation; PENDING and BLOCKED users cannot log in (status re-read from the database on every request); `.htaccess` blocks direct access to `config/` and `includes/`.

## 8. Food-safety rules (the important business logic)
Nothing can be listed, approved, picked up, delivered or distributed after `safe_until`. Expired batches become EXPIRED automatically.
When a listing expires, open requests are cancelled, reserved stock is released (RELEASE), unfinished deliveries stop and paid money is marked REFUNDED.

## 9. Likely viva questions
1. **Why a separate `Users` table and profile tables?** One login table for all roles; role-specific data goes in its own table (3NF, no NULL-heavy table).
2. **Why is `Beneficiary_Allocations` a separate table?** Many distribution items go to many beneficiaries (M:N), so it needs a junction table with its own quantity column.
3. **How do you stop two organizations from taking the same food?** A transaction with `SELECT ... FOR UPDATE` on the listing (and source) row; the check and the update happen while the row is locked.
4. **What happens when a payment fails?** The Transactions row is FAILED, a RELEASE row is added to the ledger, the request is CANCELLED and the listing becomes AVAILABLE again.
5. **Why is the stock not a column?** A stored number can drift. We derive it from the ledger (`Inventory_Transactions`), which also gives a full history.
6. **Why does a Waste record have exactly one source?** A CHECK constraint `(batch_id IS NOT NULL AND production_id IS NULL) OR (batch_id IS NULL AND production_id IS NOT NULL)`.
7. **Why can't production waste be written to the ledger?** The schema's `Inventory_Transactions.batch_id` is NOT NULL, so production stock is calculated from sales, waste and approved requests instead.
8. **What is a deadlock and how did you avoid it?** Two transactions wait for each other's locks. We always lock in the same order (listing -> request -> delivery/source/volunteer).
9. **Which isolation level?** InnoDB default REPEATABLE READ; correctness for the critical parts comes from explicit row locks.
10. **Why `PDO` prepared statements?** The query and the data travel separately, so user input can never change the SQL (no SQL injection).
11. **Why do some tables store a price/address copy?** A snapshot keeps history correct (denormalization on purpose, see section 3).
12. **How is the 3-day expiry alert produced?** `expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)` on AVAILABLE batches.
13. **How does the volunteer-only-sees-own-tasks rule work?** Every query and update has `d.volunteer_id = <logged-in volunteer>` in the WHERE clause.
14. **Why a separate Messages table and not Notifications?** Notifications are system messages to one user; Messages are two-way conversations with sender, receiver and read status.
15. **What would you add next?** Real payment gateway (bKash/Nagad), email/SMS notifications, map and distance for deliveries, image upload for products, login attempt limit.

## 9b. Honest limitations (good to mention first, before the examiner asks)
Payment is simulated; notifications are in-app only; the expiry job runs on page load and by opening `cron/expire_check.php` (a real server would use a scheduled task);
quantities of different units are added in dashboards as a rough indicator; no automated browser tests, only the checklist and the database test script.

## 10. Extra features: chat and dark mode

**Chat design.** One table `Messages(message_id, sender_id, receiver_id, message_text, is_read, created_at)`. Both `sender_id` and `receiver_id` are foreign keys to `Users`
(a user has many sent and many received messages, so Users 1:M Messages twice). A conversation is not stored separately: it is simply all messages between two user ids.
Indexes on (sender_id, receiver_id, message_id) and (receiver_id, is_read) make loading a conversation and counting unread messages fast.

**Who may talk to whom** is decided on the server in `includes/chat.php` for every message:
Admin-Business, Admin-Org, Business-Org, Org-Volunteer (only volunteers that are ACTIVE members of that organization in `Organization_Members`).
Admin-Volunteer and Business-Volunteer are not allowed. Even if someone edits the browser request, the server refuses (403).

**Chat SQL concepts:** a derived table joined back to `Messages` to get the LAST message of every conversation (`MAX(message_id)` + `CASE WHEN`),
`GROUP BY sender_id` for unread counts, subqueries on `Organization_Members` for the volunteer rule, prepared statements everywhere,
and a rate limit (30 messages per minute) counted with a query.

**How new messages appear:** the page asks `chat_api.php` for new messages every 3 seconds (polling). It is simple and works on XAMPP without extra servers.
Messages are inserted into the page with `textContent`, so nobody can inject HTML or scripts.

**Dark mode** is done with CSS variables and Bootstrap 5.3's `data-bs-theme`. The choice is saved in the browser (`localStorage`), no database needed.
