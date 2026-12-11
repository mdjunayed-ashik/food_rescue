# Part 1 - Core platform (Contributor 1)

**Owner of the repository. Commit this part FIRST, directly on the `main` branch.**

## What this part contains
| Area | Files |
|---|---|
| Settings and secrets | `.gitignore`, `.env.example`, `.htaccess`, `config/db.php`, `config/.htaccess` |
| Database | `database/schema.sql` (26 tables), `database/seed.sql` (demo data), `database/check_install.php`, `database/set_demo_passwords.php`, `database/run_acceptance_tests.php` |
| Shared code | `includes/auth.php` (login + role guard), `includes/helpers.php` (CSRF, flash, escaping), `includes/header.php`, `includes/footer.php`, `includes/stats.php` |
| Login / register | `auth/register.php`, `auth/login.php`, `auth/logout.php` |
| Look and feel | `assets/css/style.css` (light + dark theme), `assets/js/app.js` |
| Public pages | `index.php`, `README.md` |
| Documentation | `docs/contributors/PART1_CORE_PLATFORM.md`, `docs/FILE_OWNERSHIP.md` |

## Responsibilities
- Keep the database schema as given in the project brief (26 tables, same names).
- Own the shared files above: **only this contributor edits them** (the other parts only use them), so there are no merge conflicts.
- Never commit `.env` or any real password.

## Suggested commit message
`Add core platform: database, config, authentication and layout`

## How to test this part alone
Import `database/schema.sql` and `database/seed.sql` in phpMyAdmin, run `database/set_demo_passwords.php` once, open `database/check_install.php` (26 tables) and log in as `admin@foodrescue.test` / `Test@1234`
(the admin dashboard needs the other parts, so only login and the home page work with Part 1 alone).
