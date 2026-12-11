# Test checklist

Password for all demo users: `Test@1234`. Use two browsers (one normal, one Incognito) so two users can be logged in at the same time.
Tick each box when the **Expected** result happens.

## A. Acceptance tests (brief Section 10)

| # | Test | Steps | Expected | Done |
|---|---|---|---|---|
| 1 | Business opens an admin URL | Log in as `bakery@foodrescue.test`, open `http://localhost/food_rescue/admin/dashboard.php` | Redirected to the business dashboard with "Access denied" | [ ] |
| 2 | Unverified ORG tries to request | phpMyAdmin: `UPDATE Organizations SET verification_status='PENDING' WHERE organization_id=2;` Log in as `org2@foodrescue.test`, open **Browse Food** | Blocked: "Only verified (approved) organizations can use this page". Afterwards run `UPDATE Organizations SET verification_status='APPROVED' WHERE organization_id=2;` | [ ] |
| 3 | Listing quantity above batch stock | Business, **Listings**: pick a batch and type a quantity larger than the "listable" number shown in the dropdown | "Quantity is more than the stock available for listing" | [ ] |
| 4a | Create after safe_until | Business, **Listings**: safe-until = a time in the past | "Safe-until must be in the future" | [ ] |
| 4b | Approve after safe_until | Create a listing that is safe for 3 minutes. As an org send a request. As the business open **Requests** and wait 3 minutes, then click **Approve** | Rejected, message says the listing is EXPIRED. Listing status becomes EXPIRED | [ ] |
| 5 | DONATION with price above 0 | Business, **Listings**: type Donation, discounted price 10 | "A DONATION must have discounted price 0" (database CHECK also refuses it: see `run_acceptance_tests.php`) | [ ] |
| 6 | DISCOUNTED_SALE price not below original | Type Discounted sale, original 400, discounted 400 (or more) | "Discounted price must be lower than the original price" | [ ] |
| 7 | Two ORGs request the last quantity | Listing quantity 10. `org1` requests 8, `org2` requests 8. Business approves `org1` first, then `org2` | First approval works. Second: "Not enough quantity left in this listing (left: 2)" | [ ] |
| 8 | Volunteer updates a task not assigned to them | Log in as `vol2`. Open **My Tasks**, right-click a button, **Inspect**, change the hidden `delivery_id` value to a delivery of `vol1`, click the button | "Task not found. You can only update tasks assigned to you." | [ ] |
| 9 | Allocate more than distribution item quantity | Org, **Distribution**: quantity distributed 5, give 3 + 3 to two beneficiaries | "allocations (6) are more than the quantity distributed (5)" | [ ] |
| 10 | Donation completed has no Transactions row | Complete a DONATION (distribution saved). phpMyAdmin: `SELECT * FROM Transactions WHERE request_id = <that request id>;` | 0 rows | [ ] |
| 11 | Payment FAILED releases stock | Approved DISCOUNTED_SALE request, org opens **Pay**, clicks **Simulate failed payment**. phpMyAdmin: `SELECT * FROM Inventory_Transactions ORDER BY inventory_transaction_id DESC LIMIT 5;` | A `RELEASE` row with the same quantity as the earlier `RESERVATION`. Request is CANCELLED | [ ] |
| 12 | Dashboard totals match SQL | See section D below | Numbers are equal | [ ] |

## B. Security tests

| # | Test | Steps | Expected | Done |
|---|---|---|---|---|
| S1 | Password hashing | phpMyAdmin, table `Users` | `password_hash` starts with `$2y$`, no plain text | [ ] |
| S2 | SQL injection | Login page: email `' OR 1=1 --`, any password | "Invalid email or password." | [ ] |
| S3 | XSS | Register a volunteer with name `<script>alert(1)</script>` and log in | The name is shown as text, no popup | [ ] |
| S4 | CSRF | On any form press F12, delete the hidden `csrf` input, submit | "Invalid security token" | [ ] |
| S5 | Pending account | Register a new business, try to log in before approval | "still waiting for admin approval" | [ ] |
| S6 | Blocked user | Admin, **Users**, block a user, then log in as that user | "Your account is blocked..." | [ ] |
| S7 | Data isolation | As `bakery`, open `business/products.php?edit=5` (product of the restaurant) | "Product not found" | [ ] |
| S8 | Cannot register as admin | Register page, F12, change the role option value to `ADMIN`, submit | "Please choose a valid account type." | [ ] |
| S9 | Files not downloadable | Open `http://localhost/food_rescue/includes/auth.php` and `.../database/schema.sql` | Forbidden (403) | [ ] |

## C. End-to-end workflows

| # | Workflow | Steps | Expected | Done |
|---|---|---|---|---|
| W1 | Donation (workflow B) | Business creates DONATION listing -> org requests -> business approves -> org assigns volunteer -> volunteer Picked Up -> Delivered -> org records distribution | Request and listing COMPLETED, `RESCUE` row in `Inventory_Transactions`, no Transactions row | [ ] |
| W2 | Discounted sale (workflow A) | Same, but after approval the org presses **Pay Now** before assigning | Transactions row PAID with amount = quantity x discounted price | [ ] |
| W3 | Waste | Business, **Waste**: record waste from a batch | Waste history row + a `WASTE` row in `Inventory_Transactions` | [ ] |
| W4 | Expiry | Open `http://localhost/food_rescue/cron/expire_check.php` | Message with the number of expired batches and listings | [ ] |
| W5 | Complaint | Business sends a complaint, admin sets IN_PROGRESS then RESOLVED | User sees the new status and a notification | [ ] |

## D. Dashboard totals equal SQL (test 12)

Compare the dashboard number with the query result in phpMyAdmin (SQL tab).

```sql
-- Business dashboard "Donated (completed)" for business_id = 1
SELECT COALESCE(SUM(fr.requested_quantity),0) FROM Food_Requests fr
JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
WHERE fl.business_id = 1 AND fl.listing_type = 'DONATION' AND fr.request_status = 'COMPLETED';

-- Business dashboard "Rescued by sale (completed)" for business_id = 1
SELECT COALESCE(SUM(fr.requested_quantity),0) FROM Food_Requests fr
JOIN Food_Listings fl ON fl.listing_id = fr.listing_id
WHERE fl.business_id = 1 AND fl.listing_type = 'DISCOUNTED_SALE' AND fr.request_status = 'COMPLETED';

-- Admin dashboard "Money paid (BDT)"
SELECT COALESCE(SUM(amount),0) FROM Transactions WHERE payment_status = 'PAID';

-- Admin dashboard "Total waste (qty)"
SELECT COALESCE(SUM(wasted_quantity),0) FROM Waste_Records;

-- Admin dashboard "Beneficiaries served"
SELECT COUNT(DISTINCT beneficiary_id) FROM Beneficiary_Allocations;

-- Org dashboard "Food received (qty)" for organization_id = 1
SELECT COALESCE(SUM(requested_quantity),0) FROM Food_Requests
WHERE organization_id = 1 AND request_status = 'COMPLETED';
```

## E. Layout check
Resize the browser to phone width (or press F12, then the phone icon). The menu must collapse into a button, tables must scroll sideways inside their box, cards must stack in one column.

## F. Automatic database check
Open `http://localhost/food_rescue/database/run_acceptance_tests.php`. All checks must be PASS. It changes no data.

## G. Chat (extra feature)

First open `http://localhost/food_rescue/database/install_chat.php` once. Use two browsers (normal + Incognito).

| # | Test | Steps | Expected | Done |
|---|---|---|---|---|
| C1 | Admin <-> Business | Admin: **Messages** icon, choose the bakery, send "Hello". Business: Messages | Message appears (within 3 seconds, no reload). Reply works both ways | [ ] |
| C2 | Admin <-> Organization | Admin writes to `org1` | Works | [ ] |
| C3 | Business <-> Organization | `bakery` writes to `org1` | Works | [ ] |
| C4 | Org <-> its volunteer | `org1` writes to `vol1`; `vol1` replies | Works | [ ] |
| C5 | Volunteer sees only its org | Log in as `vol1` | Contact list has only Annapurna Food Aid (not `org2`, not admin, not businesses) | [ ] |
| C6 | Admin has no volunteers | Admin contact list | Only businesses and organizations | [ ] |
| C7 | Business has no volunteers | `bakery` contact list | Only Admin and organizations | [ ] |
| C8 | Org sees only own volunteers | `org2` contact list | Only `vol3` as volunteer | [ ] |
| C9 | Forbidden chat by URL | As `vol1` open `chat.php?with=1` (admin id) | "You are not allowed to chat with that user." | [ ] |
| C10 | Unread badge | Send a message to a user who is on another page | Red number on the chat icon; contact shows a red count; opening the chat clears it | [ ] |
| C11 | Empty / long message | Send only spaces; send 1001+ characters | Not sent / error text | [ ] |
| C12 | No HTML injection | Send `<b>hi</b><script>alert(1)</script>` | Shown as plain text, no popup | [ ] |
| C13 | Chat not installed | (Only if you skip install_chat.php) | Page shows how to install, site still works | [ ] |

## H. Light / dark mode

| # | Test | Steps | Expected | Done |
|---|---|---|---|---|
| T1 | Toggle | Click the moon/sun button in the top bar | Whole site switches; icon changes | [ ] |
| T2 | Remembered | Switch to dark, press F5, open another page | Still dark, no white flash | [ ] |
| T3 | Charts | Open a dashboard in dark mode, then toggle | Chart text and grid stay readable | [ ] |
| T4 | Tables and forms | Check Batches, Listings, Reports in dark mode | Readable tables and inputs, no white blocks | [ ] |
| T5 | Login page | Log out, toggle theme on the login page | Works for guests too | [ ] |
