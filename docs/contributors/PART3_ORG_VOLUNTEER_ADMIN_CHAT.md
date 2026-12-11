# Part 3 - Organizations, volunteers, admin, chat and docs (Contributor 3)

**Commit this part on its own branch: `feature/part3-org-volunteer-admin-chat`, then open a pull request.**

## What this part contains
| Area | Files |
|---|---|
| Role helpers | `includes/org.php`, `includes/volunteer.php`, `includes/chat.php` |
| Organization pages | `org/dashboard.php`, `volunteers.php` (members + assign delivery), `beneficiaries.php`, `distribution.php`, `reports.php` |
| Volunteer pages | `volunteer/dashboard.php`, `volunteer/tasks.php` |
| Admin pages | `admin/dashboard.php`, `verify.php`, `users.php`, `monitor.php`, `complaints.php` |
| Chat | `chat.php`, `chat_api.php`, `database/install_chat.php`, `database/chat_migration.sql` (extra table `Messages`) |
| Notifications and complaints | `notifications.php`, `complaints.php` |
| Documentation | `docs/TEST_CHECKLIST.md`, `docs/VIVA_NOTES.md`, `docs/contributors/PART3_ORG_VOLUNTEER_ADMIN_CHAT.md` |

## Responsibilities
- Delivery and distribution rules (volunteer assignment, pickup/delivered, allocations never above the distributed quantity).
- Admin verification, user blocking, monitoring and complaints.
- Chat rules: Admin-Business, Admin-Org, Business-Org, Org-Volunteer (own organization only).

## Depends on
Part 1 (shared code and database) and Part 2 (`includes/listings.php`, `includes/inventory.php`).

## Suggested commit message
`Add organization, volunteer, admin, chat, notification and complaint modules`

## How to test
`docs/TEST_CHECKLIST.md`: section A tests 1, 2, 8, 9, 10, section C (workflows) and section G (chat).
