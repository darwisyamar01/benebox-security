# BeneBox Security Hardening

This document records the security audit performed on the BeneBox PHP/MySQL donation platform, the remediation that was implemented, and the incidental defects found and fixed along the way.

## 1. Summary

The original codebase was a classic "student project" PHP application: each page opened its own session and database connection (with `root` / empty password hard-coded in dozens of files), built SQL with string interpolation, stored passwords and security answers in clear text, echoed database values straight into HTML, and relied on GET links to delete records. An attacker with a browser could:

- dump or modify arbitrary database rows through SQL injection (including the home-page search box);
- delete other users' items, events, and accounts with a single crafted link or GET request;
- hijack another account by reading plain-text passwords from a database dump, or by abusing trust in client-supplied reviewer / reporter / owner IDs;
- upload a `.php` file as an "image" and execute it from `uploads/`;
- steal sessions through unescaped stored XSS, and perform actions on behalf of logged-in users because no form had CSRF protection.

The remediation keeps the application as plain PHP 7.4+/8.x + MySQL (no framework, no Composer), but moves all security-sensitive code into a single bootstrap, `security.php`, and rewrites the pages to use it.

> **Status (26 Dec 2026):** **72 of 72 PHP files are on the hardened bootstrap.** The last four legacy pages — `Recipient/view-cart.php`, `Recipient/thankyoupage.php`, `Donor/view-cart-donor-side.php` and `Donor/thankyoupage-donor-side.php` — have been rewritten with the same role gate, CSRF-protected POST handlers, prepared statements and session-scoped ownership checks. No unhardened pages remain in the tree; the remaining items in section 7 are deployment/operational follow-ups. Verification is static plus unauthenticated HTTP smoke testing because no MySQL server was available locally (section 5).

### The eight fixes that matter most

| # | Problem | Fix | Why it works |
|---|---------|-----|--------------|
| 1 | **SQL injection everywhere** | Every query goes through the shared PDO connection (`db()`) and prepared statements with native prepares and bound parameters. Dynamic identifiers are hard-coded or whitelisted. | User input can never change the SQL syntax, only a value. |
| 2 | **Plain-text passwords and security answers** | New secrets use `password_hash(PASSWORD_DEFAULT)`. Login and password-reset verify both hashed and legacy values, and transparently upgrade legacy rows on first successful use (`verify_and_rehash_password`, `rehash_secret_answer_if_needed`). | A database leak no longer hands out usable credentials, and existing users keep working. |
| 3 | **Missing authentication / authorisation and IDOR** | `require_role('donor'|'recipient'|'admin')` is the first statement of every protected page. Identity comes from the session (`current_user_id()`), never from hidden fields or GET parameters. Updates and deletes include the owner ID in the `WHERE` clause and verify the target exists. | A donor cannot read or mutate a recipient's or another donor's data, and an admin page cannot be reached by a normal user. |
| 4 | **State-changing GET requests** | Deletes, clears, approvals, warnings and cart changes are POST-only and call `require_csrf()`. Legacy GET links were converted to small POST forms. | Destructive actions can no longer be triggered by an image tag, link or browser prefetch. |
| 5 | **No CSRF protection** | Every POST form includes `csrf_field()`; AJAX POSTs send the token in an `X-CSRF-Token` header. Tokens are compared with `hash_equals()`, and a fresh token is issued when a user logs in. | A third-party site cannot submit a valid form or fetch on behalf of a logged-in user. |
| 6 | **Stored / reflected XSS** | All dynamic output is escaped with `e()` (HTML text and attributes); PHP-to-JavaScript data uses `js()` (HEX-flagged JSON); JavaScript that used `innerHTML` with AJAX data was rewritten to build DOM nodes with `textContent`. | Attacker-supplied text is rendered as text, not markup or script. |
| 7 | **Unrestricted file uploads** | `store_image_upload()` accepts only real JPEG/PNG/GIF/WebP images (`getimagesize` + `finfo`), with a 5 MB and 8000 px limit, a random generated name, and `0644` permissions. `.htaccess` files in `uploads/`, `Donor/uploads/`, `Recipient/uploads/` and `Enter/uploads/` disable script execution and directory indexes. | An uploaded file cannot be a script, cannot overwrite another file, and cannot be executed even if it is served by Apache. |
| 8 | **Information disclosure & weak sessions** | Hard-coded credentials moved to `config.php` (environment-overridable). Exceptions and PDO errors are logged with `security_log()` and replaced by generic pages. Sessions use `HttpOnly`/`SameSite=Lax`/`Secure`-when-HTTPS cookies, strict mode, ID regeneration on login and every 15 minutes, a 30-minute idle timeout and a 12-hour absolute timeout. Security headers and a CSP are sent globally. | Error pages no longer reveal table names, SQL or stack traces, and stolen cookie values lose value quickly. |

## 2. Architecture

```
config.php         Environment-overridable settings (DB credentials, session
                   timeouts, upload limit, debug flag). Returns an array.
security.php       The single bootstrap required by every PHP entry point.
                   - error handling & logging (no details to visitors)
                   - security headers + CSP
                   - session cookie hardening, idle/absolute timeout, ID rotation
                   - db(): one shared PDO connection per request
                   - output helpers: e(), js()
                   - request helpers: post_str/get_str/post_int/get_int/...
                   - CSRF: csrf_token/csrf_field/csrf_verify/require_csrf
                   - auth: login_user/logout_user/require_role/current_user_id
                   - password + security-answer hashing and legacy upgrades
                   - throttling (file-based, schema-independent)
                   - upload validation and storage
                   - app_url/redirect/abort/json_error (sub-folder aware)
Enter/             Registration, login, logout flows and password recovery
Admin/             Admin dashboard and management pages + Admin/logout.php
Donor/             Donor-facing pages (profile, items, events, cart, reports)
Recipient/         Recipient-facing pages (browse, cart, reports, chat)
uploads/           Runtime image storage (+ .htaccess, index.html)
```

Every page starts with:

```php
require_once __DIR__ . '/../security.php';
require_role('donor');          // or 'recipient' / 'admin'
$userId = current_user_id();
```

`security.php` starts the session, so individual pages no longer call `session_start()`.

### Configuration

Set these environment variables in production instead of editing `config.php`:

| Variable | Default | Notes |
|----------|---------|-------|
| `BENEBOX_DB_HOST` | `localhost` | |
| `BENEBOX_DB_PORT` | `3306` | |
| `BENEBOX_DB_NAME` | *(auto-detect `benebox`/`BeneBox`)* | Set explicitly in production. |
| `BENEBOX_DB_USER` | `root` | Use a least-privilege account. |
| `BENEBOX_DB_PASS` | *(empty)* | Must be set. |
| `BENEBOX_DEBUG` | off | Only enable on a local machine. |

Deployment checklist:

1. Create a MySQL user that only has `SELECT, INSERT, UPDATE, DELETE` on the BeneBox schema and set `BENEBOX_DB_*` accordingly.
2. Serve over HTTPS (the session cookie automatically gains `Secure`; HSTS is sent).
3. Keep the `.htaccess` files inside the upload directories (Apache). For nginx, deny script execution in those directories in the site config.
4. Make sure the PHP process can write to `Donor/uploads`, `Recipient/uploads`, `Enter/uploads` and `uploads`, and to its temp directory (for throttling files).
5. **Rotate** the old hard-coded database password and the Google Maps API key that used to be embedded in `Recipient/event-details.php`.
6. Clear existing PHP session storage when deploying (old sessions are not accepted because the new guards require the canonical `user_role` + role ID keys).

## 3. Audit: prioritised weaknesses

Severity reflects exploitability and impact on the original code.

### Critical

1. **SQL injection (many files).** Examples: home-page donor/recipient searches interpolated `$_GET['search']` and `$_SESSION['donor_id']` directly into `LIKE` and `!=` clauses; item, event, profile, report and review pages interpolated GET IDs; login and forgot-password forms interpolated emails; `get_items.php` interpolated `donor_id`; several `DELETE`/`UPDATE` handlers built SQL from request values. *Remediation:* all queries converted to PDO prepared statements with bound values; `LIKE` wildcards are bound too.
2. **Unrestricted file upload / potential remote code execution.** `donate-item.php`, `edit-details.php`, `report-donor-side.php`, `report.php`, `edit-item-donor-side.php`, `add-event.php` (and the courier "proof of payment" form) used the client file name or extension and plain `move_uploaded_file()` into web-served `uploads/` directories. *Remediation:* central content-validated image uploader, random names, 5 MB / dimension limits, upload directories blocked from executing scripts, optional image replacement unlinks failed uploads.
3. **Plain-text password and security-answer storage.** Registration and recovery wrote raw values; login compared raw strings. *Remediation:* `password_hash()`/`password_verify()` for passwords, hashed normalised answers, legacy verification + transparent rehash on successful use. Password policy: at least 8 characters, at most 72 bytes, at least one letter and one digit.
4. **Missing authorisation checks / IDOR.** Several pages only checked `isset($_SESSION['donor_id'])` (or checked nothing); admin pages inconsistently checked `admin_id`; deletes and edits trusted a GET/POST ID without checking ownership; review forms trusted a `given_by`/reviewer parameter; `CheckYourItems.php` accepted arbitrary item IDs; `delete-event.php`, `delete-item.php`, `update-item.php`, `edit-event.php`, `edit-item-donor-side.php`, `clear_cart*.php`, `thankyoupage*.php` lacked owner scoping. *Remediation:* `require_role()` on every page, owner IDs from the session, ownership predicates on every read/write, existence and state checks for referenced rows.
5. **State-changing GET endpoints (CSRF-able).** `Donor/delete-item.php`, `Donor/delete-event.php`, `Donor/clear_cart-donor-side.php`, `Recipient/clear_cart.php`, `Admin/manage-recipients.php?delete_id=`, `Admin/manage-events.php` actions, `Donor/resolved-reports-donor-side.php`, `profile.php` JS redirects, etc. *Remediation:* POST-only handlers with CSRF tokens; every link converted to a POST form; GET only displays data (and is rejected with 405/redirect on mutation endpoints).
6. **No CSRF protection anywhere.** *Remediation:* CSRF token field on every POST form, `require_csrf()`/`csrf_verify()` on every handler, `X-CSRF-Token` support for AJAX; tokens rotated at login and compared in constant time.

### High

7. **Stored and reflected XSS.** Raw `echo`/`<?=` of names, messages, reasons, review text and locations; inline JavaScript built `<option>` and list HTML by concatenating item names from AJAX JSON; PHP data interpolated into JS strings. *Remediation:* `e()` everywhere, `js()` for JS literals, DOM building with `textContent`, CSP as defence in depth.
8. **Hard-coded DB credentials and verbose database errors.** `root` with an empty password was duplicated across pages, and connection/query errors were printed to the browser (`die("Connection failed: " . $conn->connect_error)`, `echo "Database error: " . $e->getMessage()`, uncaught PDO exceptions). *Remediation:* credentials in `config.php` with env overrides; one `db()` connection; `try/catch (PDOException)` with `security_log()` and generic messages; a global exception handler and `display_errors=0`.
9. **Weak session handling.** Sessions used PHP defaults (no `HttpOnly`, no `SameSite`, no strict mode), were never regenerated on login, never expired and had no common identity keys; logout was a GET request. *Remediation:* hardened cookie flags, strict mode, ID regeneration on login and periodically, idle/absolute timeouts, canonical session keys, POST+CSRF logout, `Admin/logout.php` added (it was missing even though admin pages posted to it).
10. **Account enumeration and brute-force.** Registration revealed whether an email or phone already existed; forgot-password revealed whether an email existed; login had no throttling. *Remediation:* generic duplicate-registration message, decoy security question for unknown emails, reset state kept server-side in `$_SESSION['password_reset']`, file-based throttling on IP and account (login 5 failures / 15 min per account and 20 / 15 min per IP; answer attempts throttled).
11. **Exposed Google Maps API key.** `Recipient/event-details.php` embedded a key in the iframe URL. *Remediation:* key removed from source; map embed now reads an optional `google_maps_api_key` config value or falls back to a safe link. The old key should be revoked/rotated.
12. **Weak password-reset flow.** Reset state was carried through trustable hidden fields; the new-password step did not enforce a policy. *Remediation:* state machine stored in the session with a 10-minute expiry, CSRF on each step, hashed-answer verification, password policy and "not the same as current" check, update scoped to the user ID and email.
13. **Session-role confusion in login.** Donor login could authenticate non-donor rows / role-specific keys were not consistent. *Remediation:* each login endpoint queries only its own table and writes canonical keys (`user_role`, `user_id`, role ID, `user_name`); `require_role()` checks both role and role-specific ID.

### Medium

14. **No security headers or CSP.** *Remediation:* `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS, and a Content-Security-Policy that still allows the existing Tailwind/Chart.js/jQuery CDNs and inline scripts/styles (to be tightened further by moving inline JS/CSS to files later).
15. **Broken and unsafe URL handling.** Hard-coded lowercase `/donor/...`, `/recipient/...`, `/admin/...`, `/enter/...`, `/BeneBox/...` paths and JS `window.location.href = '/donor/...'` broke on case-sensitive servers or sub-folder installs; hidden links pointed at the wrong pages. *Remediation:* `app_url()`/`redirect()` derive the application base path from the current script; every link, form action and JS redirect uses the correct-case path.
16. **Uploaded filenames leaked and collided.** User-supplied names could overwrite files and leak metadata. *Remediation:* random hex names + validated extension; old uploaded images are referenced through `basename()` (`image_url()`).
17. **Inconsistent table naming (warning vs warnings).** `Admin/manage-donors.php` wrote to a non-existent `warnings` table while the rest of the app used `warning`. *Remediation:* unified on `warning` with the columns used by `Admin/warning.php` (`user_type`, `user_id`, `warning_message`, `issued_by`, `issued_at`); verify the actual schema before deploying.
18. **Shared state and logic bugs in cart/checkout.** Month reset ignored the year, `given` was never set to `'yes'`, wrong column alias `availability`, missing update handler, wrong item availability grouping. *Remediation:* see section 4.

## 4. Incidental bugs found and fixed

These functional defects (outside the security list above) were found while rewriting the pages:

| Area | Defect in the original code | Fix |
|------|-----------------------------|-----|
| Navigation | `Enter/welcome.php` sign-up links pointed at `login-admin.php` instead of registration; several links and JS redirects used lower-case, root-absolute paths (`/donor/...`, `/recipient/...`) that break on case-sensitive or sub-folder hosts. | Links now target `register-type.php`; all URLs and redirects go through `app_url()` / `redirect()`. |
| Admin logout | Admin pages posted to `Admin/logout.php`, which did not exist. | `Admin/logout.php` added; logout everywhere is a POST form with CSRF (and `Donor/logout.php`, `Recipient/logout.php` added where missing). |
| Reporting | Donor and recipient report pages AJAX-loaded `get_items.php`; `Donor/get_items.php` did not exist, and the JS built `<option>` HTML by concatenating item names. | Both report pages now render donors/items server-side with escaped values. `Recipient/get_items.php` remains as a hardened, recipient-only JSON endpoint; the unused client-side loader was removed. |
| Maps | `Recipient/event-details.php` embedded a Google Maps API key directly in the iframe URL. | Key removed from source; the page reads an optional config value (`google_maps_api_key`) and otherwise shows a safe fallback. The old key must still be revoked. |
| Warnings | `Admin/manage-donors.php` wrote to a non-existent `warnings` table while other pages used `warning`. | Unified on `warning` with the columns used by `Admin/warning.php` (`user_type`, `user_id`, `warning_message`, `issued_by`, `issued_at`). Confirm against the live schema. |
| Monthly limits | Cart pages compared only the month number (`date('m')`) and ignored the year, so a stored count could be reused across a year boundary; one page used a wrong column alias / item availability grouping. | Rewritten checks compare `date('Y-m')` and treat a missing or old date as zero; availability requires `given = 'no'`, no `taken_by`, and no checkout date. |
| Checkout state | Delivery-method updates trusted a posted `donor_id` and could update items outside the user's own cart; the thank-you pages ran checkout updates on any GET request and counted all-time items as the monthly total; cart/checkout handlers mixed session keys and lacked an update handler. | Cart operations use `current_user_id()` and scope every read/write to the logged-in donor/recipient, verifying that a posted delivery-method target is a donor present in the user's own cart. `view-cart*.php` handles remove, delivery-method update and "proceed" only on POST with `require_csrf()`; stale/unavailable rows are shown read-only and never deleted on GET. Checkout is completed only from a CSRF-protected POST inside a transaction that locks the user and cart rows (`FOR UPDATE`), re-checks the monthly limit using a year-aware month comparison, checks out only unavailable (`given='No'`, `taken_by IS NULL`, `checkout_date IS NULL`) rows, increments the counter by the rows actually checked out, and redirects to a read-only GET summary. Courier details are validated (recipient flow) or held server-side in the session (donor flow) before confirmation. |
| Received status | `items.given` was never consistently set to `'Yes'` after hand-over, so item lists filtered on `given='yes'` could stay empty. | Recipient `CheckYourItems.php` and donor `checkyouritem-donor-side.php` mark `given = 'Yes'` only for the logged-in recipient's/donor's own handed-over items. |

## 5. Verification

- `php -l` on every PHP file (PHP 8.3.38 CLI).
- Helper-level tests for escaping, password policy, phone/email/date validation, hashing, CSRF tokens and `app_url()`.
- HTTP smoke tests against the PHP built-in server: security headers and CSP present; session cookie `HttpOnly; SameSite=Lax`; login CSRF rejection returns the friendly error; valid CSRF reaches the handler and a missing database produces a generic message; unauthenticated Admin pages redirect to `/Enter/login-admin.php`.
- Static verification script (`tools/verify-security.ps1`, outside the application folder) checking: all files bootstrap `security.php`, no `session_start()`/`mysqli`/`new PDO`/`move_uploaded_file` outside `security.php`, no hard-coded API keys or DB passwords, every POST form contains `csrf_field()`, no raw `<?= $… ?>` echoes, no root-absolute hard-coded links, and logout references are POST forms.
- Latest static run after rewriting the last four legacy pages: 72 PHP files, **0 lint failures**, **0 files missing the bootstrap**, **0 legacy DB/session/upload calls outside `security.php`**, **0 hardcoded-secret matches**, **0 POST forms without CSRF**. The unescaped-output heuristic flagged 186 lines (down from 214): the 21 lines inside the four rewritten pages were reviewed (integer casts, `e()`, and literal attribute flags) along with the earlier sample, and no true positive was found. The URL/redirect check flagged only the two safe `js(app_url(...))` declarations; the `innerHTML`/inline-handler check flagged only literal `confirm()` handlers and one safe `preview.innerHTML = ''`. All 35 files that contain SQL mutations were reviewed: writes are POST-only with CSRF and ownership scoping, and the four rewritten checkout/cart pages keep all state changes inside POST branches (GET only reads and displays).
- HTTP smoke tests against the PHP built-in server with unauthenticated requests: all four rewritten checkout pages (and both courier pages) return `302` to the matching login page (`/Enter/login-recipient.php` or `/Enter/login-donor.php`) with the security headers and `HttpOnly; SameSite=Lax` cookie intact. Authenticated checkout flows were not exercised end-to-end because no MySQL server was available (see Limitations).
- HTTP smoke tests with unauthenticated requests: protected `Enter`/`Donor`/`Recipient`/`Admin` pages redirect to the matching login page; `/Recipient/get_items.php` returns HTTP 401 JSON; logout POSTs without CSRF return 403; login/registration/forgot-password without CSRF show the friendly error; pages that reach the database without a server show the generic database message (no credentials or SQL leaked).

### Limitations

- No MySQL server or schema dump was available in the working environment, so database-backed flows were verified by code review and static checks rather than end-to-end runs. Column names were preserved from the original queries; confirm the `warning` table columns against the real schema.
- Legacy plain-text passwords and security answers remain in the database until each account logs in / resets; the code upgrades them transparently. A one-off admin script to force rehash without waiting for logins can be added if required.

## 6. Remaining recommendations

- Revoke and replace the old Google Maps key and database credentials that were committed in the original source.
- Move to HTTPS everywhere; keep `BENEBOX_DEBUG` off in production.
- Replace security questions with email-based reset tokens when an email service is available (answers are low-entropy).
- Tighten CSP by moving inline `<script>`/`style` blocks to files and dropping `'unsafe-inline'`; add SRI hashes once CDN asset versions are pinned.
- Add automated integration tests with a seeded test database and dependency/security scanning to CI.
- Consider CAPTCHA / edge rate limiting for login and registration; add MFA for admin accounts.

## 7. Remaining work and follow-ups

No PHP pages remain on the legacy pattern: every entry point bootstraps `security.php`, enforces its role, uses prepared statements and escapes output. The four checkout pages rewritten last (`Recipient/view-cart.php`, `Recipient/thankyoupage.php`, `Donor/view-cart-donor-side.php`, `Donor/thankyoupage-donor-side.php`) now match the rest of the codebase:

- cart remove / delivery-method / proceed and checkout completion are POST-only with `require_csrf()`;
- delivery-method updates are whitelisted to `pickup`/`courier` and scoped to the logged-in user's own cart rows, verifying the posted `donor_id` is a donor present in that cart;
- thank-you pages are read-only on GET; checkout runs inside a `FOR UPDATE` transaction and only touches available rows in the user's own cart;
- all output uses `e()` / `js()` and all images and form targets use `image_url()` / `app_url()`.

Remaining follow-ups are operational rather than unhardened code:

- Revoke/rotate the old Google Maps key and the old database credentials, as noted in sections 2 and 6.
- Confirm the `warning` table columns against the live schema and run an end-to-end checkout test against a seeded MySQL database (the code was checked statically and by unauthenticated smoke tests only).
- Decide whether to keep `Recipient/get_items.php` (recipient-only JSON endpoint) or remove it with the old AJAX loaders.
- Keep `tools/verify-security.ps1` in CI so future edits cannot silently reintroduce legacy calls, unescaped output or CSRF-less forms.
- Move inline scripts/styles to files to allow dropping `'unsafe-inline'` from the CSP, and replace security questions with email-based reset tokens when an email service is available.
