# Tests

Run these on a **test copy** of the site, never on the live site: they create and delete users and posts.

1. Syntax: `bash tests/lint.sh`
2. Server tests (WP-CLI, after AMK Settings → Setup has been run):
   `wp eval-file wp-content/plugins/amk-platform/tests/server/run.php --user=<admin>`
3. Browser tests (Node + Playwright with Chromium):
   copy `tests/fixtures/amk-test-mail.php` to `wp-content/mu-plugins/` on the test site (stops real emails), then
   `AMK_URL=https://test.example.co.uk node tests/browser/run.js`
   Optional, for the student checks (dashboard, wp-admin block, lesson page): a test student account that is
   enrolled, given as `AMK_STUDENT_USER=<email or username> AMK_STUDENT_PASS=<password>` (logs in through /login/).

Each runner prints ✓/✗ per check and exits with code 1 when anything fails.

4. Admin menus, Site Manager role and feature switches (1.0.2), with real log ins:
   first create a Site Manager test user, e.g.
   `wp user create amk-sm-test sm-test@example.test --role=amk_site_manager --user_pass=<password>`, then
   `AMK_URL=... AMK_ADMIN_USER=<admin> AMK_ADMIN_PASS=<pw> AMK_SM_USER=amk-sm-test AMK_SM_PASS=<pw> AMK_STUDENT_USER=<student> AMK_STUDENT_PASS=<pw> node tests/browser/admin-roles.js`
   It switches features off and on again ("Launch everything" at the end) and creates one extra Site Manager user
   through the "Create Site Manager user" button: delete that user afterwards.
