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

5. Mobile audit (1.0.3, run on every version): every page in every state at 360, 375, 390, 414 and 768 px.
   Needs WP-CLI for the test site, because it creates its own test data (free user, student, parent, courses,
   lessons, resources, an order, folder files) and removes it again at the end:
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" node tests/browser/mobile.js`
   It fails on clipped content (overflow hidden, fixed height or aspect ratio), horizontal scroll, anything outside
   the screen, buttons on top of text, text sticking out of its box, tap targets under 44×44 px, form fields under
   16 px, oversized headings, tables not stacked on phones, text closer than 16 px to the screen edge, stretched
   images, fixed bars covering the screen and a "coming soon" dialog that does not fit.
   Options: `AMK_SHOTS=<folder>` saves a 390 px screenshot of every page and state, `AMK_WIDTHS=360,390` and
   `AMK_ONLY=<name pattern>` check less. If it is stopped half way, remove the test data with
   `wp eval-file tests/fixtures/mobile-states.php teardown`.

6. Access control (1.0.4), admin screens and what a visitor sees, with a real administrator log in:
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" AMK_ADMIN_USER=<admin> AMK_ADMIN_PASS=<pw> node tests/browser/access-admin.js`
   It creates two courses and two lessons and removes them at the end, and puts "Free courses require login" back
   as it was. The full access matrix (128 combinations) is in the server tests (step 2).

7. Lesson player (1.0.5): Google Drive and YouTube on desktop Chromium, Android (Pixel 7) and iPhone 15 (WebKit):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" node tests/browser/player.js`
   Without internet access to Drive/YouTube it uses a stand-in player with the same button positions. For the real
   players add `AMK_REAL=1 AMK_DRIVE_VIDEO=<public Drive video link> AMK_YOUTUBE_VIDEO=<YouTube link>`.
   `AMK_SHOTS=<folder>` saves screenshots before and after play. WebKit must be installed for Playwright
   (`npx playwright install webkit` and, on Linux, `npx playwright install-deps webkit`); without it the iPhone
   part is skipped and says so.

8. Lesson player, visual (1.0.6): what Google Drive actually draws, measured from screenshot pixels, on desktop
   Chromium (1440 px), Android (Pixel 7) and iPhone 15 (WebKit):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" [AMK_REAL=1 AMK_DRIVE_VIDEO=<public Drive video link>] node tests/browser/player-visual.js`
   Each device is loaded three ways: normally; with the plugin's stylesheet held back 2 seconds and the player
   inside a hidden container that opens 2.5 seconds later; and the same with a 0 px wide container. After play the
   test draws a green square where Drive laid out its pop-out button, paints Drive's empty background magenta and the bottom edge of Drive's
   player cyan, takes a screenshot of the box and counts pixels: the pop-out must be within 80 px of the box's
   top-right corner, the thumbnail/video must cover at least 90% of the box, and the bottom edge must be visible.
   Without `AMK_REAL=1` Drive is replaced by a stand-in that lays its player out once, at the size its frame has
   when it loads (the reported bug), and never below 300 px tall (like Drive). `AMK_SHOTS=<folder>` keeps the
   screenshots; `AMK_LABEL=<word>` adds a word to their names; `AMK_JSON=<file>` writes the measurements.
   The real player also needs apis.google.com and play.google.com reachable, or Drive shows "Unable to load video".
   (Steps 7 and 8 test the Drive / YouTube iframe players, which are also the AMK player's fallback; they switch the
   AMK player off while they run and put the setting back afterwards.)

9. AMK player (1.0.7): Google Drive (with an API key) and YouTube in Plyr, on desktop Chromium, Android (Pixel 7)
   and iPhone 15 (WebKit):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" [AMK_REAL=1 AMK_DRIVE_VIDEO=<public Drive video link>] [AMK_ADMIN_USER=<admin> AMK_ADMIN_PASS=<pw>] [AMK_SHOTS=<folder>] node tests/browser/custom-player.js`
   Needs ffmpeg (it makes a 20-second H.264/AAC MP4 at the start), or `AMK_MP4=<file>`. It saves a test API key
   (not a real key) and five public test lessons, answers the browser's Drive API requests for the test file with
   that MP4 (byte ranges included), and puts everything back at the end. Checks: the AMK player shows with the
   Drive address, poster, playsinline and controlsList="nodownload"; it fills the 16:9 box; the controls are there in
   navy and gold; it plays; tapping the middle of the bar seeks to about 10 s and keeps playing; speed 1.5×; full
   screen (on the iPhone emulation, the request to iOS's own full-screen player); the right-click menu is off; a
   forced error and "no answer for 8 seconds" switch to the Drive player; YouTube errors or an unreachable YouTube
   switch to YouTube's player; every switch is in the Troubleshooting log with the device; no request to noembed.com
   or a CDN. `AMK_REAL=1` adds the real Drive API (Google's own answer to the invalid test key triggers the
   fallback to the real Drive player of `AMK_DRIVE_VIDEO`) and the real YouTube player; with the admin login it
   also checks the Troubleshooting log, the Video links status (Google asked from the server) and "Test key".
