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
   Since 2.0.0 the Site Manager's Dashboard, AMK Overview, Courses, Lessons and Video links open AMK Studio, and a
   blocked screen lands on Studio's Home with a message: the test checks that instead of the old AMK Overview notice.
   Since 2.1.0 AMK Students, Student folders, Enquiries, Subscribers and the reviews waiting for approval open Studio
   too; the classic Students screen (enrol / end date) is checked as the administrator. Since 2.2.0 Class groups,
   Masterclasses and the Timetable screen open Studio as well, and since 2.3.0 Products, Add product, Coupons and
   WooCommerce Orders.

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

10. Mobile theatre for Google Drive (1.0.8, layout 1.0.9), on Android (Pixel 7, Chromium) and iPhone 15 (WebKit), each in portrait
   and landscape. The theatre is only for a touch screen up to 1024 px wide (both must be true); computers stay as
   before, which the test also checks:
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" [AMK_REAL=1 AMK_DRIVE_VIDEO=<public Drive video link>] [AMK_SHOTS=<folder>] node tests/browser/theatre.js`
   It creates one public Drive lesson (with a duration and a second lesson, so "Next lesson" shows), switches the AMK
   player off and the theatre on, and puts everything back at the end. Checks: the poster (16:9, Drive thumbnail,
   gold play button ≥ 72 px, "Tap to watch" + duration, gradient, no Drive link or frame on the page); a tap opens
   the layer (fixed over the whole viewport, black, z-index above everything, dialog + aria-modal, page locked and
   inert, ✕ ≥ 48 px top-left, title, rotate hint in portrait gone after 3 s, focus trap, full screen on Android
   only); the Drive frame is created then, at full size (since 1.0.9 portrait: the whole safe area below a 64 px
   top bar holding ✕, title and hint; landscape: the whole safe area right of a 64 px ✕ strip, built at least
   484 px tall (since 1.0.11, so Drive uses its one-row controls: checked as buttons in one row at the bottom, seek bar at the bottom, only the bottom shaded) and scaled down when shorter); Drive's own controls, shown for the check, all lie inside the frame
   and none is under ✕, the title or the hint (also after turning the phone); from screenshot pixels, Drive's pop-out
   is within 80 px of the video's top-right corner (in landscape, the layer's), the video covers ≥ 90 % and its
   bottom edge shows; turning the phone while open keeps the same Drive player (not loaded again, so the video keeps
   playing) and only resizes it; on Android Drive's frame has no full-screen permission and (real Drive) Drive shows no Full screen button of its own (since 1.1.1: it put the frame alone in full screen at the screen's height, where Drive's cramped layout came back), while iPhone keeps it; on Android, if full screen ends as the phone turns, the layer stays open and offers
   a Full screen button in landscape only (never in portrait), while leaving full screen without turning still closes it like Back; ✕, Back and Esc each
   close it, remove the frame, restore the page without a jump, return focus and bring "Next lesson" into view;
   reduced motion; computers unchanged (desktop 1440 px, a touch-screen laptop 1366 px with touch, a 900 px desktop
   window: Drive player on the page, no poster, no thumbnail download, a click plays in the page); the course
   picture when Drive has no
   thumbnail; theatre off; and the AMK player's fallback to Drive also getting the poster. Without `AMK_REAL=1`,
   Drive is a stand-in that lays itself out again when resized, is never shorter than 300 px and, like Drive's landscape phone
   layout, puts its control row 420 px down in a wide frame up to 480 px tall. Steps 7 and 8 switch the
   theatre off while they run (they check the Drive player on the page).
   Desktop before/after proof: run `AMK_ONLY=desktop AMK_LABEL=before AMK_SHOTS=<folder>` with the previous version
   installed, then the whole test on the new version with the same `AMK_SHOTS`: it compares the two 1440 px
   screenshots pixel by pixel (stand-in: no pixel may differ) and the box/frame sizes, classes and loading.

11. Vimeo in the AMK player (1.1.0), on desktop Chrome 1440 px, Android (Pixel 7) and iPhone 15 (WebKit):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" [AMK_REAL=1] [AMK_VIMEO=<public Vimeo link>] [AMK_SHOTS=<folder>] [AMK_ONLY=desktop|android|iphone] node tests/browser/vimeo.js`
   It creates a paid test course with three Vimeo lessons (free preview, students only, a missing video) plus an
   enrolled student and a free account, and removes them at the end. Google Chrome is used where installed
   (`AMK_CHROME=<path>` to choose), because Playwright's Chromium cannot decode Vimeo's video.
   Checks:
   - Locked students-only lesson for a visitor and a free account: lock card, no video id and no Vimeo address in the HTML, no request to Vimeo, and the AJAX call refuses the id.
   - Enrolled student: the page has no id. The player is ready with only the course controls and no title. Buttons are at least 40 px (44 px on phones). There is no vimeo.com link, and a vimeo.com link added later is disarmed. Every tap point over the video reaches the shield or an AMK control, never Vimeo's frame, which is also out of the keyboard order. The embed address carries the course parameters. The poster is the Vimeo thumbnail.
   - Speed menu (0.75–2) and speed set on Vimeo; full screen from the AMK button, with the shield still in place.
   - Visitor on the free preview gets the player. A missing video shows a clear message and is logged in Troubleshooting.
   Without `AMK_REAL=1`, Vimeo's player script and player page are a stand-in, so the test also checks:
   - a tap plays (and on phones a second tap shows the controls); seek, ±10 s and a tap on the progress bar;
   - position and watched parts saved in the watch-time table (1.2.0), also after a seek while paused; resume ("Carrying on from 0:30");
   - "Mark complete" locked at 87% and unlocked and highlighted once really watched past 90% (not by skipping).
   The stand-in page draws a title, a vimeo.com link and a control bar where Vimeo's have them, to show they are cropped and covered.
   With `AMK_REAL=1` (needs vimeo.com, player.vimeo.com, i.vimeocdn.com, f.vimeocdn.com and Vimeo's video hosts), Vimeo's real player is used. Where Vimeo will not stream to an automated browser, the test checks the AMK player's message instead and says so; "Mark complete" is then checked from saved progress.

12. Watch-time tracking (1.2.0), with stand-in players (nothing leaves the machine):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" AMK_STUDENT_USER=... AMK_STUDENT_PASS=... AMK_ADMIN_USER=... AMK_ADMIN_PASS=... [AMK_SHOTS=<folder>] node tests/browser/watch.js`
   It changes the Learning settings, creates a course with four test lessons and the student's progress on them, and puts the settings back and deletes them at the end.
   - Google Drive in the AMK player (a 20 s MP4 made with ffmpeg answers the Drive API address): "Mark complete" locked before watching; at 50% still locked and refused by the server; at 2× to the end unlocked, completed "by the student", course bar updated.
   - A forged heartbeat (10 s of video right after start, "percent: 100") cut down; the same heartbeat again ignored.
   - Seeking 0:03 → 0:15 counts only what played; watching 0:00–0:03 again adds nothing; 4× (not a player speed) adds nothing.
   - Resume at the last position; the mute rule (muted the whole time: nothing; sound on: all of it); skipping ahead blocked when the rule is on (going back allowed); "Lock Next lesson".
   - Drive's own player after a fallback: "Estimated (Drive)", page time counted, honest message; "Allow manual completion for Drive lessons".
   - Bunny Stream: a stand-in page speaking player.js like Bunny's player (events asked for, watched time counted, a jump adds only what played after it). Real Bunny is not reachable from the test machine.
   - The heartbeat refuses a wrong nonce and visitors who are not logged in; no panel for visitors.
   - Phones (Pixel 7 Chromium, iPhone 15 WebKit): no sideways scrolling, the panel and message fit under the video, "Mark complete" is a full-width 48 px button.
   - AMK Students → Progress: lesson row, ⚠️ Skipped (marked complete by an admin at 50%), "Estimated (Drive)", CSV download (and refused with a wrong nonce), reset.
   Server checks (tests/server/run.php, "Watch-time tracking" and "Progress report"): interval merging, seeking forward, rewatching, 2×, cap at the length, forged %, replay, too-fast jumps, sessions, estimates, rules and course overrides, Lock Next lesson, lengths (typed, fetched, reported), the AJAX door (login, nonce, access, rate limit), legacy completions, Skipped flags, CSV formula guard, reset and admin actions (capability, nonce), the parent summary.

13. AMK Studio (2.0.0, 2.1.0, 2.2.0 and 2.3.0), with real log ins, on desktop Chrome 1440 px, a 390 px phone (Chromium) and iPhone 15 (WebKit):
   `AMK_URL=... AMK_WP="wp --path=/path/to/wordpress" AMK_SM_USER=<site manager> AMK_SM_PASS=... AMK_ADMIN_USER=... AMK_ADMIN_PASS=... AMK_STUDENT_USER=... AMK_STUDENT_PASS=... [AMK_SHOTS=<folder>] node tests/browser/studio.js`
   It creates a "Studio test course …" through the wizard and deletes it at the end. Before each part it clears
   the Studio rate-limit counters for the test (one test user makes several minutes' worth of changes in seconds;
   the limit itself is checked by the server tests).
   - Site Manager: logging in and opening wp-admin land in Studio; Home tiles, attention list and checklist.
   - Wizard (validation as you type, 3 lessons from the titles), lesson editor: autosave, an empty title flagged, a wrong
     Google Doc link flagged and named from another step, unknown and Mux links explained, Google Drive recognised,
     75 minutes flagged, 12:30 saved as a typed length; Who can watch with Undo; a PDF uploaded and removed (asks first);
     Save & next; reorder by arrows and by dragging, with Undo; duplicate, delete with Undo, move to another course;
     course settings and completion rules with Undo; delete a course and bring it back; "Coming to Studio soon" screens;
     Help centre; every button and link at least 44 px; no JavaScript errors and no failed Studio API calls.
   - Administrator: still lands in wp-admin, has the toolbar link and "Open WordPress admin" in Studio.
   - Students and Messages (2.1.0), as the Site Manager, with its own test student, parent, file, enquiry, review
     and subscriber (deleted at the end; settings and Site Manager switches restored): the classic screens open Studio;
     the Students badge; "Work to review", search; open the file; send feedback → the student and parent are emailed
     (the test mail log, see below) and the student sees it on their dashboard; Progress note; Account: email flagged
     as you type, name saved and undone, free access until a date, remove access (asks first) and Undo, password
     email, parent shown, private notes; Parents list; Download report (CSV); Add student (empty form flagged, account
     and email); Import (check: 1 ready and 1 problem, nobody added; then add); enquiry read → reply emailed → done →
     Undo → delete → Undo; reviews: without the Site Manager switch Approve is off and explained; with it, edit and
     approve → the review appears on the website's Reviews page; subscribers: search, remove and Undo, CSV.
     Emails are recorded by `tests/fixtures/amk-test-mail.php` (copy it to wp-content/mu-plugins on a test site only).
   - Quizzes, Classes & attendance, Announcements (2.2.0), with its own two students, a parent and a course (deleted
     at the end; settings restored): the Site Manager writes a 2-question quiz in the lesson's Quiz step (problems
     flagged as you type, autosave, 2 tries, must pass); the student opens the lesson's Quiz tab (no answers or
     explanations in the page), an unanswered question is flagged, a wrong answer gives 50% with "1 try left" and the
     lesson stays incomplete, the right answers give 100%, show the explanations and complete the lesson (checked on
     the server). The classic Class groups list opens Studio; a new class group (empty form, end before start and an
     http Meet link flagged), a student added by search, the register taken (Late with a note) → the parent's
     dashboard shows Late, the note and 100%; Students → Progress shows attendance and quizzes 1 / 1. A masterclass
     (past date and a wrong price flagged, saved hidden), term dates (an unnamed holiday flagged), the timetable
     preview. An announcement to the new class group (empty form flagged, live count "1 person", confirm) → only that
     student is emailed, only that student sees it on their dashboard, the other student and the parent do not. The
     "?" guides for Classes, the register and Announcements; 44 px targets on the register.
   - Resources, Orders & payments (2.3.0), as the Site Manager, with its own resource, discount code, order and failed
     membership payment (deleted at the end; the cheque payment settings restored): the upload wizard (no title
     flagged, a text file refused, a cover picture, the summary) publishes a WooCommerce product (checked on the
     server: purchasable, downloadable, £2.75, category, cover); download limit saved; delete with Undo; the student
     sees it on the website's Resources page and can put it in the basket; a discount code made in Studio (shown in
     capitals, 20% off this resource only) takes £2.75 to £2.20 in the basket and at checkout, and the order is placed
     (paid by cheque: the test mail plugin allows cheque while the option amk_test_offline_payments is set). In the
     order: resend receipt (emailed), a private note, a part refund of more than was paid refused, a part refund of £1
     (asks first; "Part refunded" with the reason), then the rest → Refunded. With WP Swings subscriptions: the Home
     item and Orders banner for a failed membership payment, Failed renewal lists the member, "Send payment reminder"
     emails them; a plan price change warns that existing members keep their price and Cancel changes nothing.
     Payments: no Connect button for the Site Manager, links to the Stripe and PayPal dashboards. The "?" guides.
   - Student and visitor: /studio answers 403 or asks to log in; the API refuses them.
   - Phones: menu tucked away and closing after a choice, one column at a time with a Back link, no sideways
     scrolling, 44 px targets, the Undo message fits; the 2.2.0 screens (Classes, a group, the register, masterclasses,
     a masterclass, term dates, timetable, Announcements, Progress, the Quiz step) and the 2.3.0 screens (Resources,
     the wizard, a resource, Orders, an order, Subscriptions, Plans, Discount codes, Payments) have no sideways
     scrolling, and the register, Announcements, an order, a resource and Discount codes have 44 px targets. Reduced motion switches animations off.
   The server tests (`tests/server/studio.php`, run by run.php) check every Studio API route for visitors, students,
   free accounts, parents, a wrong or missing nonce, Site Managers and administrators, the rate limits, validation
   (422 with the field), undo and restore, files, Home numbers, the Studio page headers and redirects, and that the
   Studio scripts are bundled (no CDN, no eval, no innerHTML).
   `tests/server/studio-people.php` (2.1.0) adds the Students and Messages routes: who may use them (inbox-only staff
   may read enquiries but not students; Site Managers cannot open staff accounts), add a student (each field checked,
   the set-password email, an existing parent linked, a parent with no account kept for later), edit and Undo, class
   group filter, search, access with Undo, the password email limit, parents, Mark complete / reset, folder feedback
   (emails, the student's dashboard, no duplicate send, others refused), CSV formula guard, the import reader
   (semicolons, byte-order mark, column names, dates), enquiries (search, read, done, reply with Reply-To and the
   quote, a failed email reported, delete and restore), reviews (the Site Manager switch, edit, approve → on the
   website, Undo) and subscribers (search, CSV, remove, restore, 409 after subscribing again).
   `tests/server/studio-phase3.php` (2.2.0) adds quizzes, classes and announcements: staff with only the Classes
   capability may use /classes but not /announcements, inbox-only staff may not use /classes; the quiz checks (11
   questions, one or five answers, the same answer twice, no correct answer, pass mark, tries), answers never in the
   page before an attempt, an unanswered question, fail with a try left (answers still hidden), pass → the lesson is
   complete, out of tries → 409, best score, Students → Progress and the parent summary, Reset quiz, a quiz without
   "must pass"; class groups (end before start, http Meet link), parents cannot be added, the register (future date
   refused, other groups' students ignored, a changed mark replaces the old one), attendance % (present + late out of
   all marked, no marks = none, not 0%), Progress and the parent dashboard (another parent sees nothing), CSV formula
   guard, term dates and holidays, "due today" on Home and the badge at a set time, before the class and in half term,
   Next live class after half term, delete and Undo, past marks kept, registers removed with the group; masterclasses
   (past date, price, booking product, attendees from a paid WooCommerce order, delete stops selling, Undo, hidden on
   the website); announcements (a private post type, audiences, empty audience refused, sent only to the chosen group,
   the parents of a group, escaped on the dashboard, List-Unsubscribe headers, signed links, the unsubscribe page only
   asks, one-click, forged links refused, important messages still sent, scheduling limits, cancel, the daily catch-up,
   batches of 25, history pages, delete and Undo, 60 days / 3 on the dashboard).
   `tests/server/studio-shop.php` (2.3.0, needs WooCommerce) adds Resources and Orders & payments: guests, students,
   free accounts, parents and inbox-only staff are refused on every shop route; the resource checks (title, category,
   price, download limit and days, card line, publishing without a PDF), PDF and picture checks (PHP file, a picture
   named .pdf, text named .png, SVG), uploads that did not arrive in the request refused; the wizard makes a published,
   purchasable, downloadable product with the right category and tags, the PDF in the protected folder ("deny from
   all") and the cover with alt text; edit (price, limits, title → download label, category and subject tag, free),
   replace the PDF (same download id, old file deleted). Orders: search and filters, refund checks (no amount, 0, more
   than paid), a failed order (409), part then full refund (Part refunded, Refunded, downloads stop, 409 again, noted),
   stock put back, a refund through a stand-in gateway that supports refunds, resend receipt, notes (HTML removed, no
   email). With WP Swings: failed renewals, the Home badge and item, the Failed renewal list, reminders (active
   membership 409, students refused, the "Pay now" email, 10-minute block); plans (members and different prices, the
   main plan can't be switched off, checks, a price change leaves existing members' price alone, a new annual plan).
   Discount codes: checks, capitals, duplicates, 20% off one resource in a real WooCommerce basket, not on another
   product, edit to £1.50 off, delete stops the code, Undo. Payments (dashboard links, Connect for administrators
   only), the Site Manager redirects, delete and Undo, and the PDF deleted with the product.
