# Build progress

## Done
- Plan (docs/PLAN.md)
- Foundation: main file, helpers, icons, install (tables/roles/cron), settings
- Emails, security (token/honeypot/rate limit), submissions (enquiries/subscribers/CSV/email delivery), forms
- Storage (protected files), access + roles + manual enrolment + parent link
- Subscription drivers (WP Swings, Stripe Billing) + manager
- Video (Drive/YouTube/Vimeo/Bunny), LMS core, auth (login/register/consent)
- Student folders, WooCommerce integration (gateways, resources, masterclass products)
- Layout (site-wide header/footer), content-update system, shared UI helpers, student hub markup
- Elementor widget base + 33 widgets, legal starter texts
- Plugin bootstrap (class-plugin.php)
- Admin menu + screens (Overview, Video links + CSV, How to use), enquiry status, one-click setup + checklist
- Front-end design system (assets/css/amk.css), front JS (amk.js), admin CSS/JS, wp-login styling
- Visual review at 390/768/1440 + fixes
- Tests: tests/lint.sh, tests/server/run.php (99 checks pass), tests/browser/run.js (47 checks pass)
- Elementor template exports (elementor-templates/, 12 pages), readme.txt, docs/SETUP-PAYMENTS.md, languages/amk-platform.pot

- Clean WordPress install test (14 Dec 2026): ZIP uploaded via Plugins → Add New → Upload, activated, "Build my website" ran in 14 s with every step OK; running it again added nothing (same page/course/lesson/product/FAQ counts). Server tests 99/99 and browser tests 47/47 also pass on the clean site.
- Final ZIP: dist/amk-platform-v1.0.0.zip (90 files)

- v1.0.0 merged to main (PR #1). GitHub release could not be created from this session (releases are blocked for this session type); the ZIP is in dist/ on main.
- v1.0.1 (14 Dec 2026): feature audit of parent link, under-18 consent email, student folders, lesson player, wp-admin block + login limit, animation switch, Hello theme conflict, masterclass booking, Join class button. Fixes: student email for tutor uploads, wp-login.php failures count towards the lock, masterclass booking closes at start (also direct links), no capacity = unlimited, dashboard refreshes when Join is due. Tests: server 171/171, browser 64/64 on the dev site, on the clean site after upgrading 1.0.0 → 1.0.1 by ZIP upload, and on a brand-new WordPress install with the one-click setup (14 s). ZIP: dist/amk-platform-v1.0.1.zip.

- v1.0.2 (15 Dec 2026): admin menus by category (AMK Learning / Classes / Students / Content / Inbox / Settings, old URLs redirect), new Students, Timetable and Legal text screens, inbox unread bubble; AMK Site Manager role (Shop Manager caps + six manage_amk_* caps, every AMK screen on these caps, allow-list URL guard, hidden menus/notices, admin-only switches for Media, Pages/Elementor, testimonial approval, Email delivery, "Create Site Manager user"); feature switches (12 switches, "Coming soon" dialog with editable message + Contact us, server enforcement in every handler, staff bypass with admin-bar notice, "Launch everything"). Tests: server 388/388; browser run.js 64/64; new browser admin-roles.js 140/140 (main dev site), all on the dev site, the clean site upgraded 1.0.1 → 1.0.2 by ZIP upload, and a brand-new WordPress install with the one-click setup. ZIP: dist/amk-platform-v1.0.2.zip.
- Not done in 1.0.2: "resource categories" and "Facebook link" from an earlier request — that request never reached the build session; waiting for details.

- v1.0.3 (15 Dec 2026): mobile fixes and audit. Locked / "video coming soon" lesson box no longer fixed 16:9 (icon and buttons were cut off); lesson page and dashboard no longer wider than the phone screen; lesson page full width; "Course lessons" fold-out under the video on phones; dashboard sidebar as a top tab bar; fluid headings (clamp); 44 px tap targets everywhere; FAQ questions wrap; "coming soon" dialog buttons styled and the dialog scrolls inside; WooCommerce basket/order/notice fixes. New permanent test tests/browser/mobile.js (35 pages/states × 360/375/390/414/768 px): 1.0.2 = 355 problems, 1.0.3 = 0. Screenshots: docs/mobile-screenshots/ (before/after at 390 px). Other tests: server 388/388, run.js 64/64, admin-roles.js 140/140. ZIP: dist/amk-platform-v1.0.3.zip.

- v1.0.4 (16 Dec 2026): 3-level access control (site switch "Free courses require login" → course "Login for this course" → lesson "Access"), all through amk_user_has_access(); paid courses stay students only, only a lesson "No login needed" opens a free preview. Admin badges with the reason in Courses, Lessons and Video links (dropdown saved with Save all), Quick Edit for courses; website labels on course cards, lesson list and lesson heading; guest note "Log in to save your progress and notes"; Login OFF → "Opening soon". One-time upgrade of course values (option amk_access_v104). Fixed: AMK list columns vanished after Quick Edit. Tests: server 445/445 (incl. 128-combination access matrix with HTML checks), run.js 64/64, admin-roles.js 140/140, new access-admin.js 29/29, mobile audit 39/39 states, 0 problems; clean site upgraded 1.0.3 → 1.0.4 by ZIP: access of all 46 courses/lessons unchanged, server 445/445, access-admin 29/29, run.js 64/64. ZIP: dist/amk-platform-v1.0.4.zip.

- v1.0.5 (16 Dec 2026): lesson player. 16:9 box with padding-top fallback; iframe fills it exactly, sizing also inline (a stripped or overridden player CSS made 1.0.4's iframe 300×150 top-left — reproduced, fixed); Drive pop-out cover 56×56 top-right, transparent, new setting "Hide Drive pop-out button" (computers only by default / all / never); YouTube via youtube-nocookie with rel=0, modestbranding=1, playsinline=1, every link format; provider auto-detected from the pasted link (server + live "Detected: …" label); lesson pages use viewport-fit=cover + env(safe-area-inset-*). Live site checked (1.0.4, no optimiser plugins; iframe fills the box in Chromium and WebKit). New tests/browser/player.js on desktop Chromium, Android Chromium and iPhone 15 WebKit with the real Drive and YouTube players (89/89) and stand-ins (89/89); screenshots in docs/mobile-screenshots/player/. Video streams (googlevideo.com) cannot be reached from the test machine.

- v1.0.6 (16 Dec 2026): Google Drive player.
  - Drive iframe is written with `data-src` and no `src`. amk.js sets `src` only once the box has a real width (above 0 and the same on two animation frames; ResizeObserver, with a poll fallback). If the width later changes by more than 80 px, Drive loads again once, after a 0.4 s pause, but never after someone has clicked into it and never in full screen.
  - Drive's player is never shorter than 300 px (measured), so on phones (box about 200 px) the bottom was cut off. In boxes under 300 px the frame is built at a 16:9 size 300 px tall and scaled down (Drive's buttons look about two thirds of their size on an iPhone).
  - Sizing is inline on the iframe (`inset:0`, 100%) and on the box (16:9). `loading="lazy"` removed; `data-no-lazy`, `data-skip-lazy`, `skip-lazy` and `no-lazyload` added. `<noscript>` fallback. YouTube unchanged apart from lazy.
  - Live site checked: LiteSpeed server with no LiteSpeed Cache headers and no lazy-load/optimiser markers (no `data-lazy-src`, `data-litespeed-src`, WP Rocket, Jetpack, Autoptimize); only Elementor's background lazyload.
  - New tests/browser/player-visual.js measures pixels with the stylesheet 2 s late and the player in a hidden or 0 px container, on desktop 1440, Android and iPhone 15: real Drive 1.0.5 30/36 (phones cut off), 1.0.6 36/36; stand-in 1.0.5 18/36, 1.0.6 36/36. Live page with the 1.0.6 player swapped in: all pass (screenshots in docs/mobile-screenshots/player-visual/).
  - Other tests: server 492/492, player.js real 108/108 and stand-in 108/108, run.js 64/64, admin-roles.js 140/140, access-admin.js 35/35, mobile 39/39 states. Clean site upgraded 1.0.5 → 1.0.6 by ZIP: server 492/492, player-visual (real) 36/36, run.js 64/64.
  - ZIP: dist/amk-platform-v1.0.6.zip.

- v1.0.7 (17 Dec 2026): AMK video player.
  - Google Drive with an API key (AMK Settings → Video): HTML5 video from the Drive API (`files/ID?alt=media&key=…`, `&resourceKey=` when the link has one), Drive thumbnail as poster, playsinline, controlsList="nodownload", right-click off. YouTube in the same player. Plyr 3.8.5 (MIT) bundled; icons, blank video and the YouTube title are local (no CDN, no noembed.com). YouTube's iframe_api script still loads from www.youtube.com.
  - Fallback to the Drive / YouTube iframe player on a video error, no metadata within 8 s, no start within 8 s of play, YouTube error or YouTube not ready within 8 s; Drive without Plyr keeps native controls. Each switch is logged (AMK → Troubleshooting, last 100, device only).
  - Settings → Video tab: player on/off, key (admin only), step-by-step key guide, "Test key". Video links: per-lesson "Drive – custom player ✓" / "Drive – fallback player" + reason / "YouTube – AMK player ✓", not-MP4 warning, 12 h cache, "Check again".
  - Fixed while testing: Chrome's mouseleave after a tap hid Plyr's control bar on touch screens; YouTube errors before "ready" were not passed on by Plyr; Hello Elementor's crimson button hover reached Plyr's menu.
  - Tests: server 577/577; custom-player.js stand-in 83/83 and real 99/99; player.js 108/108; player-visual.js 36/36; run.js 64/64; admin-roles.js 140/140; access-admin.js 35/35; mobile 39/39.
  - Clean site upgraded 1.0.6 → 1.0.7 by ZIP upload: server 577/577, run.js 64/64, custom-player.js 83/83.
  - Not testable here: a real API key, Google's real quotas, real iPhone full screen (iOS player) and whether iOS Safari sends the Referer on video requests.
  - ZIP: dist/amk-platform-v1.0.7.zip.

- v1.0.8 (18 Dec 2026): Mobile theatre for Google Drive.
  - Setting AMK Settings → Video → "Mobile theatre mode for Drive" (default On). Only for a touch screen up to 1024 px wide, where both must be true: `(max-width: 1024px) and (pointer: coarse)`. Computers, touch-screen laptops and narrow desktop windows keep the inline Drive player unchanged.
  - The page shows a 16:9 poster button: Drive thumbnail (requested with no referrer, because Google answers 429 to other sites' referrers), else the course picture; gold 76 px play button; "Tap to watch" + duration; navy gradient. No Drive link and no frame on the page.
  - A tap opens a fixed black layer (100dvh, z-index 2147483000, safe-area insets, body locked, page inert, dialog/aria-modal). The Drive iframe is created only once the layer's size is stable (after full screen on Android; none on iPhone): portrait = the largest 16:9 (built 300 px tall and scaled), landscape = the whole safe area. ✕ (48 px), title, rotate hint (portrait, 3 s).
  - Close with ✕, Back (history state) or Esc: removes the iframe, restores scroll and focus, brings "Mark complete / Next lesson" into view. Turning the phone reloads the frame once (300 ms debounce). The AMK player's fallback to Drive gets the poster too.
  - Tests: theatre.js real 196/196 and stand-in 196/196 (Pixel 7 + iPhone 15 WebKit, portrait + landscape; computers; desktop 1440 px 1.0.7 vs 1.0.8: 0 of 1,296,000 pixels differ, real and stand-in); server 602/602; run.js 64/64; admin-roles.js 140/140; access-admin.js 35/35; mobile 39/39; player.js 108/108; player-visual.js 36/36; custom-player.js stand-in 84/84 and real 99/99. player.js, player-visual.js and custom-player.js switch the theatre off while they run; mobile.js now expects the poster on lesson pages.
  - Not testable here: real phones (Safari toolbars, notch, Android's real Back gesture and full-screen behaviour), and Drive actually playing (the stream hosts are blocked here).
  - ZIP: dist/amk-platform-v1.0.8.zip.

- v1.0.9 (18 Dec 2026): Drive theatre fix: Drive's own controls now show in full on phones.
  - Reported from a real Android phone: in portrait, Drive's play button and time row were hidden below the video. Cause: the 1.0.8 portrait video was a 16:9 box (Drive built at 533 × 300, scaled to 412 × 232). Drive picks its controls from its frame's shape; a wide frame up to 480 px tall gets the landscape layout, which needs 420 px, so the play row (292–368 px) fell outside the 300 px frame.
  - Portrait: Drive fills the safe area below a 64 px top bar (✕, title, rotate hint), so it uses its phone layout (all controls fit; e.g. 412 × 775 on a Pixel 7, lowest control at 739 px). Landscape: Drive fills the safe area right of a 64 px ✕ strip and is built at least 420 px tall, scaled down to the screen (Pixel 7: 790 × 420 → 775 × 412). The inline desktop player keeps its 300 px rule unchanged.
  - Tests: theatre.js now reveals Drive's controls and checks they are all inside the frame and none is under ✕/title/hint (portrait, landscape and after turning). On the 1.0.8 code the check fails in portrait (play button ends at 368 of 300 px), matching the photo. Android "turned" screenshots are taken through CDP (Playwright's screenshot turned the emulated phone back).
  - Results: theatre.js real 224/224 and stand-in 224/224; desktop 1440 px 1.0.7 vs 1.0.9: 0 of 1,296,000 pixels differ (real and stand-in); server 605/605; run.js 64/64; admin-roles.js 140/140; access-admin.js 35/35; mobile 39/39; player.js 108/108; player-visual.js 36/36; custom-player.js stand-in 84/84 and real 99/99. Clean site upgraded 1.0.8 → 1.0.9 by ZIP upload: server 605/605, run.js 64/64, theatre.js 222/222.
  - Not testable here: a real phone, and Drive actually playing (stream hosts blocked): how Drive fits the moving video into a tall portrait frame while it plays.
  - ZIP: dist/amk-platform-v1.0.9.zip.

- v1.0.10 (18 Dec 2026): Drive theatre fix for landscape: turning the phone no longer restarts the video.
  - Reported from a real Android phone: turning to landscape made the page look reloaded, the video restarted and Drive's controls were wrong. Cause: the theatre loaded Drive again at the new size on every turn (1.0.8 design), which restarted it and also ended full screen.
  - Now the same Drive player is only resized (a probe confirmed Drive lays out its controls again on resize, without loading again: portrait 412 × 775 → landscape 790 × 420 → portrait, all controls inside each time).
  - Android: if full screen ends within 1.5 s of a turn, the layer stays open and, in landscape only, shows a 48 px Full screen button under ✕. Leaving full screen without a turn still closes it (Back). Portrait is unchanged (1.0.9 screenshots compared pixel by pixel).
  - Fixed: text-update versions compared as strings (max() put 1.0.9 above 1.0.10); new AMK_Content_Updates::newest().
  - ZIP: dist/amk-platform-v1.0.10.zip.

- v1.0.11 (18 Dec 2026): Drive theatre, landscape controls in one row.
  - Reported with photos from an Android phone (landscape): Drive's seek bar along the top, play button in the middle of the bottom, the other buttons floating on the right, the whole video dimmed. That is Drive's own phone-landscape layout, which it uses for a frame up to 480 px tall on a touch screen; the theatre built it 420 px tall.
  - A probe of the real Drive player found the switch at 481 px: from there Drive shows one row of buttons at the bottom, the seek bar just above, only a 110 px bottom strip shaded. The landscape frame is now built at least 484 px tall and scaled to the screen (Pixel 7: 910 × 484 → 775 × 412). Portrait unchanged.
  - New checks in theatre.js (one row, seek bar at the bottom, bottom-only shade): fail on 1.0.10 with the real Drive player, pass on 1.0.11.
  - ZIP: dist/amk-platform-v1.0.11.zip.
- v1.1.0 (19 Dec 2026): Vimeo as a lesson video provider, always in the AMK player.
  - Links: any Vimeo link or embed code, with "Detected: Vimeo" (also the CSV import).
  - Player: Plyr with Vimeo's controls off (controls=0, title=0, byline=0, portrait=0, badge=0, vimeo_logo=0, pip=0, dnt=1), cropped. A transparent shield sends clicks and taps to the AMK player, and vimeo.com links are blocked.
  - Security: the id and hash are fetched by AJAX (nonce, rate limit, access check), never in the HTML.
  - Progress: resume, watched parts, 90% "Mark complete" highlight.
  - Settings: optional token and "Check video" (privacy, downloads, embed domains, buttons, logo, plan).
  - Errors: a message to the student, logged in Troubleshooting.
  - Docs: docs/VIDEO-SETUP.md and the How to use page.
  - Tests: tests/browser/vimeo.js (stand-in and real Vimeo) on desktop Chrome, Android and iPhone; screenshots in docs/mobile-screenshots/player/vimeo/.
  - Vimeo would not stream video to the automated test browsers (PlaybackError from Vimeo's own player), so real playback still has to be checked on a phone.
  - No free-plan video was available to test, so what Vimeo shows on a Free account is taken from Vimeo's help pages.
  - ZIP: dist/amk-platform-v1.1.0.zip.
- v1.1.1 (19 Dec 2026): Drive theatre on Android, full screen from inside the video.
  - Reported with photos from an Android phone: landscape now looked right (1.0.11), but after tapping the Full screen button inside the video Drive's seek bar went to the top, the video was dimmed and the buttons were scattered.
  - Cause: that button is Drive's own. It put Drive's frame alone in full screen at the screen's height (about 360 px in landscape), where Drive uses its phone-landscape layout, and the browser's full-screen rules override the 484 px frame and its scaling.
  - Fix: on Android the theatre layer is already in full screen, so Drive's frame now gets no full-screen permission. A probe of the real Drive player confirmed that Drive then leaves its Full screen button out and keeps every other control (play, ±10 s, mute, captions, speed, settings). iPhone keeps the button, as before.
  - New checks in theatre.js: the frame's permission on Android and iPhone, and (real Drive) no Full screen button from Drive on Android.
  - ZIP: dist/amk-platform-v1.1.1.zip.
- v1.2.0 (19 Dec 2026): watch-time tracking and completion rules.
  - New table {prefix}amk_watch (database version 3): watched ranges stored as merged intervals, unique seconds, %, last position, first/last watched, completed at, how.
  - Tracking in every player with an API: AMK player (Google Drive video, YouTube), Vimeo, Bunny (player.js). Counts only while playing, tab visible, speed up to 2×; optional "muted the whole time" rule. Heartbeat every 15 s and on pause, end, pagehide and visibilitychange (nonce, logged-in, rate-limited). The server rebuilds the % from the ranges, caps at the length and drops ranges longer than the real time that passed; replayed heartbeats are ignored.
  - Google Drive's own player: "page open and visible" time only, labelled "Estimated (Drive)" on the lesson page, the Progress report, the CSV and the parent summary. Setting to allow manual completion for Drive lessons.
  - Lesson length: Vimeo (oEmbed/API), YouTube and Bunny (API key, or the player's own report when an editor's player reports it or two students' players agree), Google Drive (typed H:M:S fields on the lesson; warning on Video links when missing). Shown in the lesson list and on course cards.
  - Rules in AMK Settings → Learning with a per-course override: minimum % (90), lock Mark complete (on), lock Next lesson (off), no skipping ahead (off, API players only). Friendly "Watched 14:20 of 19:30 (73%)…" text; resume from the last position.
  - AMK Students → Progress: filters (student, course, class group, dates), per-lesson rows with the ⚠️ Skipped flag, per-student course summaries, CSV (formula-safe), reset / mark complete / undo. Parents see the same summary read only.
  - Not done: Mux is not a provider in the plugin (needs the client's Mux token). Real Bunny playback was not reachable from the test machine (stand-in only). Real playback still needs a phone check.
  - Tests: server 767/767; browser watch.js 60/60 (stand-in AMK/Drive player, Bunny player.js stand-in, Drive own player; desktop + Pixel 7 + iPhone layout); full earlier browser suite re-run: run 64, admin-roles 140, access-admin 35, mobile 39, player 108, player-visual 36, custom stand-in 84, custom real 99, theatre stand-in 251, theatre real 257, Vimeo stand-in 127, Vimeo real 92 (all passed).
  - ZIP: dist/amk-platform-v1.2.0.zip.

- v2.0.0 (19 Dec 2026): AMK Studio, phase 1.
  - /studio app (includes/class-studio.php, includes/class-studio-api.php, assets/studio/, Preact + htm bundled in assets/vendor/preact): sidebar with badges, Home, Courses & videos (wizard, lesson list with reorder/duplicate/move/publish/delete + Undo, lesson editor Details/Video/Who can watch/Files with autosave, live link detection and Drive length, Save & next), course settings with completion rules, "?" guides and Help centre, toasts with 10-second Undo, confirm dialogs. Other sections show "Coming to Studio soon" with their classic screen.
  - Site Managers land in Studio after log in and from the screens it replaces (Dashboard, AMK Overview, Courses, Lessons, Video links); blocked screens go to Studio Home with a message. Admins keep wp-admin, with the toolbar link and "Open WordPress admin".
  - REST amk/v1: login + nonce + capability on every route, per-user rate limits (changes 120/min, link checks 300/min, uploads 30/10 min), 422 errors naming the field.
  - Not done in this phase: Quiz step, Mux and direct upload to Mux/Bunny (need the client's keys), first-login tour (phase 5), Studio JS strings are English only (not yet translatable), sections of phases 2–5.
  - Tests: server 867/867 (dev, and the clean site after a ZIP upgrade from 1.2.0); studio.js 89/89 (dev with the final code, and the clean site); earlier suites re-run: run 64, admin-roles 140 (updated for the Studio redirects), access-admin 35, mobile 39, player 108, player-visual 36, custom stand-in 84, custom real 99, theatre stand-in 251, theatre real 257, Vimeo stand-in 127, Vimeo real 92, watch 60 (all passed). Screenshots: docs/studio-screenshots/.
  - ZIP: dist/amk-platform-v2.0.0.zip.

- v2.1.0 (19 Dec 2026): AMK Studio, phase 2 (Students and Messages).
  - Students (includes/class-studio-people.php, assets/studio/students.js): list with filters (all, members, free accounts, work to review, needs attention, class group), search, 20 per page, CSV report (formula-safe); details in tabs Progress (watch time, ⚠ Skipped, mark complete / not complete with Undo, reset with confirm), Private folder (open, feedback → student and parent emailed, upload, delete with confirm), Account (details, groups, membership and free access until a date, password email limited to 3 an hour, parent links, private notes). Add student, CSV import (check first, then add), Parents list.
  - Messages (includes/class-studio-inbox.php, assets/studio/messages.js): enquiries (unread / needs a reply / replied / done, search in name, email and message, reply by email with Reply-To, done / unread / delete with Undo), reviews (approve, hide, edit with Undo; follows the Site Manager switch), subscribers (search, remove with Undo, CSV).
  - Site Managers are sent to Studio from AMK Students, Student folders, Enquiries, Subscribers and pending reviews. Sidebar badges load on every Studio screen.
  - REST amk/v1: 29 new route/method pairs (49 in total), same protection as 2.0.0; Site Managers can only manage student, free and parent accounts.
  - Fixes found by the tests: the file link in Studio was HTML-encoded (403), pending reviews showed "-0001" dates, search only matched titles, the search box was too tall on phones. The capability filter translated labels before init, so WordPress logged "Translation loading … triggered too early" on logged-in pages (since 1.x); it now uses plain capability names. Studio's extra headers are only sent when headers have not started.
  - Not done in this phase: quiz scores and attendance in the Progress tab (phase 3; the tab says so). Parent accounts are not created from Studio: a parent email links an existing parent or the parent when they sign up with that email.
  - Tests: server 997/997 (dev, and the clean site after a ZIP upgrade from 2.0.0); studio.js 154/154 (dev and clean site; Site Manager workflows including feedback → student dashboard + email and approve review → on the site, admin, student, visitor, 390 px, iPhone 15, reduced motion); earlier suites re-run on dev: run 64, admin-roles 140, access-admin 35, mobile 39, player 108, player-visual 36, custom stand-in 84, custom real 99, theatre stand-in 251, theatre real 257, Vimeo stand-in 127, Vimeo real 92, watch 60 (all passed). No PHP notices from the plugin during the full run. Screenshots: docs/studio-screenshots/ (1440 px, 390 px, iPhone 15).
  - ZIP: dist/amk-platform-v2.1.0.zip.

- v2.2.0 (20 Dec 2026): AMK Studio, phase 3 (Quizzes, Classes & attendance, Announcements).
  - Quizzes (includes/class-quiz.php, Studio lesson step "Quiz"): up to 10 questions, pass mark (site default 70%), tries, "must pass to complete"; marked on the server, answers never in the page before an attempt; table {prefix}amk_quiz; AJAX with a no-JS fallback; scores in Students → Progress (Reset quiz) and the parent summary.
  - Classes & attendance (includes/class-attendance.php, includes/class-studio-classes.php, assets/studio/classes.js): class groups with students and Meet link, masterclasses (booking product sync, attendees from paid orders), term dates and holidays, timetable preview, register (Present / Late / Absent, notes, not before the class, holidays need none), attendance % in Studio and on the parent dashboard, CSV (formula-safe), Home item and badge for registers due today, Next live class skips holidays. Table {prefix}amk_attendance (database version 4).
  - Announcements (includes/class-announcements.php, assets/studio/announcements.js): private post type amk_announcement; audiences everyone / members / a class group / parents of a group; send now or schedule (90 days), cancel, history, delete with Undo; dashboard box (60 days) and email in batches of 25 a minute with a daily catch-up; signed unsubscribe link + List-Unsubscribe one-click; "Important class information" goes to everyone.
  - Site Managers sent to Studio from Class groups, Masterclasses and the Timetable. REST amk/v1 now has 72 route/method pairs, all in the permission test.
  - Fixes found while checking: Meet links were refused when the DNS lookup failed (format check now), group members were labelled "free account" by mistake, the register's hidden radios were 42 px (12 px in Safari): they now cover the whole 44 px button. Test suite: rate buckets reset between sections, the "mail failure" enquiry is removed, run.php now restores settings and feature switches even if it stops part-way (a crashed run this session had left a test login message and a test enquiry address on the dev site: both put back by hand).
  - Not done in this phase / not verifiable here: real email delivery and WP-Cron batches on the live host; masterclass attendees with real paid orders on the live shop. Elementor's own AI module logs a fatal error when "Add new product" is opened (Elementor bug, seen before 2.2.0 too).
  - Tests: server 1117/1117 (dev, and the clean site after a ZIP upgrade from 2.1.0: DB version 4 and both tables created); studio.js 220/220 on dev (quiz fail/pass → complete, register → parent dashboard, announcement → only that group; 1440, 390 px, iPhone 15); studio.js 220/220 on the clean site after the upgrade; earlier suites re-run on dev: run 64, admin-roles 140 (138 on the first pass because of the leftover test login message; 140 once it was put back), access-admin 35, mobile 39, player 108, player-visual 36, custom stand-in 84, custom real 99, theatre stand-in 251, theatre real 257, Vimeo stand-in 127, Vimeo real 92, watch 60 (all passed). Quiz without JavaScript checked by hand. No PHP notices from the plugin. Screenshots: docs/studio-screenshots/.
  - ZIP: dist/amk-platform-v2.2.0.zip.

## In progress

Nothing in progress. Next: AMK Studio phase 4 (Resources and Orders & payments), when the user asks.

## AMK Studio (requested 19 Dec 2026, brief: AMK-Studio-Prompt.md; designs: amk-design-reference/studio/)
A full-screen management app at /studio for administrators and the AMK Site Manager, on a REST namespace amk/v1 (nonce, capability, sanitising, rate limits), bundled JS (no CDN), AMK navy/gold with Fraunces + Inter. It is too large for one release, so it ships in phases; each phase is a release with tests, ZIP and a Roman Urdu report.
- Phase 1 (2.0.0): shell and foundations. /studio template, sidebar with action badges, Site Managers sent to Studio (and kept out of wp-admin), "Open WordPress admin" for admins, REST base with the permission matrix test, toasts, 10-second undo, confirm dialogs, "?" guides. Home (quick actions, Needs your attention, numbers, launch checklist, activity). Courses & videos (courses list, lessons list, lesson editor: Details, Video with live detection and length, Who can watch, Files; new-course wizard; reorder, duplicate, move, publish, delete with undo, autosave, Save & next). Completion rules per course (from 1.2.0).
- Phase 2: Students (filters, search, CSV, detail tabs Progress / Private folder / Account, add student, CSV import, parents) and Messages (enquiries with reply, reviews to approve, subscribers).
- Phase 3: Quizzes (up to 10 questions, pass mark, retries, "must pass to complete" with the watch rule), Classes & attendance (groups, masterclasses, term dates, register, attendance % for students and parents, CSV), Announcements (audiences, dashboard + email, schedule, history).
- Phase 4: Resources wizard (WooCommerce products), Orders & payments (orders, refunds through the Woo API, subscriptions, failed renewals, plans, coupons, Stripe/PayPal status links).
- Phase 5: Website content (top bar, home, about, contact, social, AQA badge, FAQs, legal, photos; widgets get a "use Studio content" source), Settings cards (payments, feature switches, video services with Test, learning, email, users, Studio), first-login tour and Help centre, screenshots at 390 and 1440 px in docs/studio-screenshots/.
- Mux: not a provider in the plugin yet (only Google Drive, YouTube, Vimeo, Bunny). Adding it (links, playback, length, direct upload) needs a Mux account and API token from the client; planned with Phase 1's video step once the token is available. Direct upload to Bunny needs the Bunny API key.

## Notes
- GitHub push works from the session branch claude/sweet-cray-wh3d7b; releases cannot be created from this session type (ZIPs are kept in dist/).
