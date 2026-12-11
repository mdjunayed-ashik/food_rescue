# Part 2 - Business and marketplace (Contributor 2)

**Commit this part on its own branch: `feature/part2-business-marketplace`, then open a pull request.**

## What this part contains
| Area | Files |
|---|---|
| Stock logic | `includes/inventory.php` (batch/production stock from the ledger, expiry, validation helpers), `includes/listings.php` (reservation, release, expiry of listings, notifications) |
| Business pages | `business/dashboard.php`, `products.php`, `batches.php`, `production.php`, `sales.php`, `waste.php`, `listings.php`, `requests.php`, `reports.php` |
| Marketplace pages for organizations | `org/browse.php`, `org/requests.php`, `org/pay.php` |
| Expiry job | `cron/expire_check.php` |
| Documentation | `docs/contributors/PART2_BUSINESS_MARKETPLACE.md` |

## Responsibilities
- Inventory rules: batches, production, sales, waste, `Inventory_Transactions` ledger.
- Listing rules (DONATION / DISCOUNTED_SALE), request approval with `SELECT ... FOR UPDATE` locking, simulated payment, release on failed payment.
- Food-safety rule: nothing is listed or approved after `safe_until`.

## Depends on
Part 1 (`includes/auth.php`, `helpers.php`, `header.php`, `stats.php`, database) and Part 3 (`includes/org.php` is used by the three `org/` pages).

## Suggested commit message
`Add business inventory, listings, requests, payment and expiry handling`

## How to test
See `docs/TEST_CHECKLIST.md`, section A, tests 3 to 7 and 11.
