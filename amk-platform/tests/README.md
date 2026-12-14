# Tests

Run these on a **test copy** of the site, never on the live site: they create and delete users and posts.

1. Syntax: `bash tests/lint.sh`
2. Server tests (WP-CLI, after AMK → Setup has been run):
   `wp eval-file wp-content/plugins/amk-platform/tests/server/run.php --user=<admin>`
3. Browser tests (Node + Playwright with Chromium):
   copy `tests/fixtures/amk-test-mail.php` to `wp-content/mu-plugins/` on the test site (stops real emails), then
   `AMK_URL=https://test.example.co.uk node tests/browser/run.js`
   Optional, for the student checks (dashboard, wp-admin block, lesson page): a test student account that is
   enrolled, given as `AMK_STUDENT_USER=<email or username> AMK_STUDENT_PASS=<password>` (logs in through /login/).

Each runner prints ✓/✗ per check and exits with code 1 when anything fails.
