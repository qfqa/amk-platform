=== AMK English Tutoring Platform ===
Contributors: orogoadvertising
Tags: tutoring, elementor, woocommerce, courses, gcse
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The complete website for AMK English Tutoring: live GCSE English classes, masterclasses, video courses, downloadable resources and a private student hub.

== Description ==

Designed & developed by OROGO ADVERTISING.

Everything the AMK English Tutoring website needs, built on free plugins:

* **AMK Studio (/studio):** a simple full-screen app for running the website: Home with what needs attention, Courses & videos with a 3-step new-course wizard and a step-by-step lesson editor. Site Managers work there instead of WordPress admin.
* **Admin menus by task:** AMK Learning, AMK Classes, AMK Students, AMK Content, AMK Inbox (with an unread count) and AMK Settings.
* **AMK Site Manager role:** runs orders, products, coupons and every AMK menu, without access to plugins, themes, users or WordPress settings (blocked even by direct link).
* **Feature switches:** prepare the site before launch. Switched-off features stay visible but show a friendly "coming soon" message, and the server refuses them too. "Launch everything" opens it all at once.
* **One-click website setup** (AMK Settings → Setup): pages built with Elementor, menus, photos, courses and lessons, class groups, masterclasses, FAQs, resources, legal pages and WooCommerce settings. Safe to run again.
* **"What's left to do" checklist** that ticks itself (Stripe, PayPal, video links, resource files, photos, legal approval, email delivery…).
* **33 Elementor widgets** (free Elementor) in the "AMK English Tutoring" category, each with simple content controls and an animation switch.
* **Student hub:** log in / create account (with parent or guardian email and consent for under-18s), dashboard, video courses with progress and notes, private folder for uploads with tutor feedback, parent accounts.
* **Access in one place:** free account, enrolled student (monthly membership or manual enrolment with an end date), admin.
* **Payments:** WooCommerce with Stripe (card, Apple Pay, Google Pay, Klarna for one-off purchases) and PayPal. Monthly membership with Subscriptions for WooCommerce (WP Swings) or built-in Stripe Billing.
* **Video links screen:** paste Google Drive or YouTube links in any format for all 40 lessons, CSV import/export, and see which player each lesson uses.
* **AMK video player:** Google Drive (with a Google Drive API key) and YouTube lessons play in one AMK-styled player (Plyr, bundled) with play, progress, time, volume, speed and full screen. If a video cannot play there, the lesson switches to the Drive / YouTube player by itself and the reason is listed in AMK → Troubleshooting.
* **Forms:** enquiries (saved with status New / Replied / Closed), newsletter (CSV export), reviews (always held for approval). Spam protection without CAPTCHAs.
* **Branded emails** and an Email delivery page with a test button.
* **Testimonials** are hidden everywhere until you approve a real one. No invented reviews, ratings or statistics.
* British English, £ GBP, accessible, mobile-first, respects "reduce motion".

== Installation ==

1. Install and activate: Elementor, WooCommerce, WooCommerce Stripe Payment Gateway, WooCommerce PayPal Payments, Subscriptions for WooCommerce (WP Swings), and the Hello Elementor theme (all free).
2. Upload `amk-platform-v1.2.0.zip` in Plugins → Add New → Upload Plugin and activate it.
3. Go to **AMK Settings → Setup** and click **Build my website**.
4. Work through **AMK Settings → Overview → What's left to do**.
5. Payments: see `docs/SETUP-PAYMENTS.md`.

== Frequently Asked Questions ==

= Where do I change the phone number, email or prices? =
AMK Settings → Settings. Every page reads from there.

= How do I add lesson videos? =
AMK Learning → Video links. Paste the Google Drive share link of each video (sharing: "Anyone with the link – Viewer"), or a YouTube link.

= How do I get the AMK player for Google Drive videos? =
AMK Settings → Video: create a Google Drive API key (the steps are on that screen), paste it, save and press "Test key". The video files must allow viewers to download them; files with downloading switched off keep using the Drive player. Without a key, Drive videos use the Drive player as before.

= Why does a Drive video open full screen on phones? =
That is the mobile theatre (AMK Settings → Video → "Mobile theatre mode for Drive"). Google's Drive player is built for big screens: squeezed into a phone page, its buttons end up small and cramped. So phones and tablets show a picture with a play button, and the video opens on a black full-screen layer where Drive has room and shows its own phone controls. Close it with ✕ or the phone's Back button. Switch it off there to show the Drive player on the page on every device.

= Does the plugin contact other services? =
Only when you use them: lesson videos load from Google Drive (drive.google.com, and with an API key the Google Drive API at www.googleapis.com; on phones the theatre poster loads the video's thumbnail from drive.google.com / lh3.googleusercontent.com) or YouTube (youtube-nocookie.com; the AMK player also loads YouTube's player script from www.youtube.com). The "Test key" button and the Video links check ask the Google Drive API from your server. Payments use Stripe and PayPal through WooCommerce.

= How do I remove the sample content? =
AMK Settings → Setup → "Sample content" → **Delete sample content**. It moves only the samples you never edited to the bin.

= Will updating the plugin overwrite my text? =
No. Text you changed in Elementor is never replaced. Only untouched default text can be refreshed, and you can undo that.

== Upgrade Notice ==

= 2.0.0 =
New: AMK Studio at yoursite/studio (also "AMK Studio" in the black bar at the top). Home shows what needs your attention; Courses & videos lets you build courses and edit lessons step by step, with autosave and Undo. Site Managers now go to Studio when they log in and when they open the WordPress screens Studio replaces; administrators keep WordPress admin. The other parts of the website still use their usual screens for now (Studio links to them). Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.2.0 =
New: real watch-time tracking. Students must watch at least 90% of a lesson video (you can change this in AMK Settings → Learning, or per course) before "Mark complete" opens. New report: AMK Students → Progress, with CSV and reset; parents see a summary on their dashboard. Type the length of each Google Drive lesson in "Video playback time" (AMK Learning → Video links shows which are missing). Lessons completed before this update still count but are flagged "Skipped" in the report. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.1.1 =
Fix for the Drive theatre on Android phones: Drive's own Full screen button is gone from the video. It made Drive switch to its cramped layout (seek bar along the top, the video dimmed, buttons scattered). The theatre already fills the screen, so nothing is lost. Portrait and iPhone are unchanged apart from that button. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.1.0 =
New: Vimeo lessons in the AMK player. Paste any Vimeo link or the whole embed code; students see only the AMK controls and nothing in the player leads to vimeo.com. Optional Vimeo access token and "Check video" in AMK Settings → Video. Guide: docs/VIDEO-SETUP.md. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.11 =
Fix for the Drive theatre on phones in landscape: Drive's controls now sit in one row at the bottom with the seek bar just above them, like a normal video player, and the video is no longer dimmed all over when the controls show. Portrait is unchanged. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.10 =
Fix for the Drive theatre on phones in landscape: turning the phone no longer restarts the video or makes the page look as if it reloaded. The same Drive player is kept and only resized, and if the phone leaves full screen while turning, a Full screen button brings it back. Portrait is unchanged. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.9 =
Fix for the Drive theatre on phones: in portrait, Drive's play button and time row were cut off below the video. Drive now gets a full-height portrait frame and shows its own phone controls in full; in landscape it gets the room its controls need. Computers are unchanged. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.8 =
Google Drive lessons on phones and tablets now open in a full-screen "theatre", where Drive's player is built at full size: a poster with a play button on the page, and a black full-screen layer on tap. Computers are unchanged. It can be switched off in AMK Settings → Video. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.7 =
New AMK video player for Google Drive (with a Google Drive API key, AMK Settings → Video) and YouTube, with an automatic switch to the Drive / YouTube player when a video cannot play there. YouTube lessons use the AMK player straight away; Drive lessons only once you add a key. The "Hide Drive pop-out button" and Bunny Stream settings moved to AMK Settings → Video. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.6 =
Google Drive lesson videos now always fill the player box: Drive is given its address only once the box has its real width, it loads again by itself if the box changes size a lot before anyone presses play, and on phones the whole video shows (nothing cut off at the bottom). The lesson player is no longer lazy-loaded. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.5 =
Lesson player fixes for Google Drive and YouTube on computers, Android and iPhone; YouTube links in any format, with the provider detected from the pasted link. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.4 =
Course access now has three levels: a site switch "Free courses require login" (AMK Settings → Feature switches, ON by default), "Login for this course" on each course and "Access" on each lesson. Your courses are converted automatically and nobody gains or loses access. One rule change: in a paid course, a lesson set to "Login required" now stays students only; to open a lesson of a paid course to everyone, set it to "No login needed (free preview)". Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.3 =
Mobile fixes: the locked lesson box no longer cuts off its lock icon and buttons, the dashboard and lesson pages no longer scroll sideways on phones, and every page was checked at 360, 375, 390, 414 and 768 px. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

= 1.0.2 =
The AMK menu is now six menus (Learning, Classes, Students, Content, Inbox, Settings); old links still work. New: AMK Site Manager role, Students screen and feature switches. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept, and every feature stays ON until you switch it off.

= 1.0.1 =
Masterclass booking now closes when a masterclass starts, failed logins on wp-login.php also count towards the lock, and students are emailed when you add a file to their folder. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

== Changelog ==

= 2.0.0 =
* New: AMK Studio, a full-screen app at /studio (or ?amk_studio=1) for administrators and AMK Site Managers, in the website's navy and gold. Phase 1 of the Studio plan: the app, Home, Courses & videos and course completion rules. Sidebar with Home, Courses & videos, Students, Classes & attendance, Resources and Orders & payments (with WooCommerce), Messages, Announcements, Website content, Settings and Help, each shown only to people allowed to use it, with badges for what needs action. Screens not moved into Studio yet show "Coming to Studio soon" with a button to their usual WordPress screen.
* Home: a greeting, quick-action tiles, "Needs your attention" (lessons without a video, Google Drive lessons without a length, student files waiting for feedback, new enquiries, reviews to approve), numbers at a glance, the launch checklist and recent activity.
* Courses & videos: course list with progress; a 3-step "New course" wizard (name and subject, who it is for, lesson titles, draft or published); lessons in order with drag and drop or arrow buttons, Duplicate, Move to another course, Publish/Unpublish and Delete, each with Undo; Course settings with the course's own completion rules (minimum watched, Lock Mark complete, Lock Next lesson, Prevent skipping ahead) and Delete course with Undo (the course and its lessons go to the bin and come back as they were).
* Lesson editor in four steps: Details (title, summary, Google Doc link, published, needs checking), Video (paste a YouTube, Vimeo, Google Drive or Bunny Stream link: it is recognised as you type; Mux links are explained as not connected yet; lengths filled in by themselves where the provider allows it, typed in hours, minutes and seconds for Google Drive), Who can watch, and Files (upload PDFs and other worksheets, view-only or download). Changes save by themselves 1.2 seconds after typing stops, problems are flagged as you type (a problem on another step names that step), and "Save & next lesson" moves on.
* Messages with a 10-second Undo, confirmation before anything that cannot be undone, a "?" guide on every screen and a Help centre, keyboard and screen-reader support, 44 px buttons, no sideways scrolling on phones and reduced motion respected.
* Site Managers are sent to Studio when they log in and when they open the WordPress screens Studio replaces (Dashboard, AMK Overview, Courses, Lessons and Video links). Administrators still land in WordPress admin and get "AMK Studio" in the toolbar and "Open WordPress admin" in Studio.
* REST API amk/v1 for Studio: every route needs a logged-in user, the REST nonce and the right capability; changes are rate-limited per user (changes 120 a minute, link checks 300 a minute, uploads 30 in 10 minutes); input is sanitised and checked (errors name the field), and file uploads use the existing protected lesson storage. The Studio page is never cached, cannot be framed by other sites and is not indexed.
* Preact and htm are bundled in the plugin (assets/vendor/preact, with their licences): nothing is loaded from a CDN.
* Tests: new server tests (permission matrix for every Studio route and user type, rate limits, validation, undo and restore, files, Home) and a new browser test tests/browser/studio.js (Site Manager workflows on desktop, administrator, student and visitor, a 390 px phone and iPhone 15). Screenshots in docs/studio-screenshots.

= 1.2.0 =
* New: watch-time tracking. Only the seconds really played count: each stretch is kept as a range of the video and ranges are merged, so seeking forward adds nothing and watching again is not counted twice. Time counts while the video plays at normal speed up to 2×, with the tab on screen; with the optional mute rule, playing muted at 0 volume the whole time does not count.
* The page sends a heartbeat every 15 seconds and on pause, end, leaving the page and hiding the tab (logged-in students only, nonce, rate limit). The server works the percentage out again from the ranges (a percentage sent by a browser is ignored), caps everything at the lesson's length, refuses more video than could have played since the previous heartbeat (2× plus 5 seconds), and ignores a heartbeat sent again. New table {prefix}amk_watch: watched ranges, watched seconds, percent, last position, first/last watched, completed at and how.
* Players: the AMK player for Google Drive, YouTube and Vimeo (Plyr, or the browser's own controls), and Bunny Stream through its player.js messages. Google Drive's own player (AMK player off, or a fallback) and YouTube without the AMK player report nothing: for those, the time the lesson was open and on screen is counted and labelled "Estimated (Drive)" on the page, in the report, the CSV and the parent view.
* Resume: lessons open at the last position (all players with an API). Vimeo progress saved by 1.1.0 is carried over.
* Lesson length: Vimeo (oEmbed), YouTube (YouTube Data API with the Google API key) and Bunny Stream (its video API with the new Bunny API key setting) are fetched and saved on the lesson. Google Drive lengths are typed in the new "Video playback time" fields (hours, minutes, seconds, checked when saved); AMK Learning → Video links warns about Drive lessons without one. A length reported by a player is saved when an editor's player reports it or two students' players agree. Lengths show in the lesson list (admin and the lesson sidebar) and on course cards.
* AMK Settings → Learning (with a per-course override): minimum watched to complete (90%), "Lock Mark complete until reached" (on), "Lock Next lesson until this lesson is complete" (off), "Prevent skipping ahead beyond the furthest watched point" (off; players with an API), the mute rule (off), and "allow Mark complete without the minimum" for Google Drive lessons (off).
* Students see a bar and a plain line under the video, for example "Watched 14:20 of 19:30 (73%). Watch at least 90% to complete this lesson." "Mark complete" stays locked (and is refused by the server) until the minimum; it is highlighted once reached. With Lock Next lesson, later lessons show a lock card with a button to the lesson to finish first, and their files and video are refused. The course bar counts lessons completed under these rules.
* New: AMK Students → Progress. Filters for student, course, class group and dates; a summary per student and course; per lesson the length, watched time, %, first and last watched, completed (yes/no and how). ⚠️ Skipped marks lessons completed below the minimum (before tracking began, or by an admin) and lessons passed over while a later one is complete. CSV download (cells guarded against spreadsheet formulas). Reset a lesson, mark it complete or undo (nonce and capability checks).
* Parents linked to a student see each course's summary and lessons, read only, on their dashboard.
* Lessons completed before 1.2.0 stay complete and count in the course bar; the report shows them as "Before watch tracking", flagged Skipped when less than the minimum was watched.

= 1.1.1 =
* Fix: Drive theatre on Android. Drive's own Full screen button (inside the video) put Drive's frame alone in full screen at the screen's height, about 360 px in landscape, where Drive uses its phone-landscape layout: seek bar along the top, the whole video dimmed and the buttons scattered. The 484 px frame from 1.0.11 cannot apply to an element in full screen. On Android the theatre itself is already in full screen, so Drive's frame now gets no full-screen permission and Drive leaves the button out; every other Drive control stays. If the phone leaves full screen, the theatre's own Full screen button (landscape) brings it back, as in 1.0.10.
* iPhone (where the theatre cannot use full screen) and computers are unchanged.

= 1.1.0 =
* New: Vimeo as a lesson video provider, always in the AMK player (Plyr, bundled). Students only see the course controls: play/pause, 10 seconds back and forward, progress bar with seeking, current and total time, volume and mute, speed (0.75, 1, 1.25, 1.5, 2), captions (only when the video has them) and full screen. There is no Share, Like, Watch later, picture-in-picture, download, AirPlay or Chromecast button, and no title.
* Vimeo's player is embedded with controls=0, title=0, byline=0, portrait=0, badge=0, vimeo_logo=0, pip=0, dnt=1, transparent=0 and playsinline, plus the private hash of unlisted videos. Plyr crops Vimeo's frame so its own title and control bar sit out of view. A transparent shield over the frame sends every click and tap to the AMK player: a click plays or pauses; on touch screens a tap plays a paused video and otherwise shows the controls. Vimeo's frame takes no taps and is out of the keyboard order, links to vimeo.com inside the player are blocked, and the right-click menu is off.
* The Vimeo id and hash are not in the lesson page. The player asks for them with an AJAX call (nonce, rate limit, the same access check as the lesson page), so locked visitors only ever see the lock card. The poster is the video's Vimeo thumbnail, read on the server (oEmbed) and saved for 7 days.
* Progress: logged-in students carry on where they stopped ("Carrying on from 0:30"). The parts really played are saved (skipping ahead does not count), and at 90% watched "Mark complete" is highlighted with a short note. Saved on pause, at the end, every 15 seconds while playing, after a jump while paused and when the page is left.
* Adding videos: the Video links screen, the lesson screen and the CSV import accept vimeo.com/ID, unlisted vimeo.com/ID/HASH, player.vimeo.com/video/ID?h=HASH, showcase, channel, group and "manage" links, or a full embed code. The id and hash are read automatically, the field shows "Detected: Vimeo", and a pasted embed code is replaced with the plain link.
* AMK Settings → Video → Vimeo: optional access token (masked, administrators only, never sent to visitors) and "Check video", which reads the video's privacy, download and embed settings through the Vimeo API. It warns when downloads are on, the video is public, private or has a password, embedding is off or this website is not on the "Specific domains" list, Vimeo's buttons or logo are switched on, or the plan cannot hide them. Without a token it still checks that Vimeo allows the video on this website. The Video links screen shows each Vimeo lesson's status.
* If Vimeo cannot play a video (missing, private, password, a playback error, or no answer in 10 seconds) students see a clear message, and the reason is added to the video player list in AMK → Troubleshooting.
* Guide: docs/VIDEO-SETUP.md (new) and a "Vimeo videos" section on the How to use page cover the Vimeo settings to choose, Free vs paid plans, and how to set an embed preset so every upload gets them.
* Tests: server checks for link formats, the access matrix of the AJAX call, no id in any page, progress and Check video (663 checks). New tests/browser/vimeo.js runs on desktop Chrome, Android (Pixel 7) and iPhone 15 (WebKit), against a Vimeo stand-in (127 checks) and the real Vimeo player (92 checks). Screenshots are in docs/mobile-screenshots/player/vimeo/.

= 1.0.11 =
* Drive theatre on phones, landscape: Drive's controls were scattered: the seek bar ran along the top of the video, the play button sat in the middle of the bottom, the other buttons floated on the right, and the whole video went dark while the controls showed (reported with photos from an Android phone). Cause: Drive chooses its controls from the height of its own frame. On a touch screen a frame up to 480 px tall gets Drive's phone-landscape layout, and the theatre built the landscape frame 420 px tall. From 481 px Drive uses its normal layout: one row of buttons at the bottom (play, ±10 seconds, time, volume, captions, speed, settings, full screen), the seek bar just above it, and only the bottom strip shaded. The landscape frame is now built at least 484 px tall and scaled down to fit the screen. This also applies when the phone is turned while a video is open (the player is still not loaded again).
* Portrait is unchanged (its frame is already taller than 481 px).
* Tests: tests/browser/theatre.js now checks, in landscape, that Drive's buttons are in one row at the bottom, the seek bar is at the bottom and only the bottom strip is shaded. With the real Drive player these checks fail on 1.0.10 (seek bar at 22 of 420 px, the whole 420 px shaded) and pass on 1.0.11 (seek bar at 382 of 484 px, 110 px shaded).

= 1.0.10 =
* Drive theatre on phones, turning to landscape: the video restarted and the screen looked as if the page had reloaded (reported on an Android phone). Cause: since 1.0.8 the theatre loaded Drive's player again at the new size whenever the phone was turned, which started the video from the beginning and also ended full screen. Drive's player is now kept and only resized when the phone turns, so the video carries on where it was; Drive lays out its own controls again for the new shape.
* Android: Chrome can leave full screen while the phone turns. The theatre no longer closes then: it stays open and, in landscape only, shows a round Full screen button (48 px) under ✕ that brings full screen back. Leaving full screen without turning the phone (for example with the Back gesture) still closes the theatre, as before. iPhone has no full screen for web pages, so the button never shows there.
* Portrait is unchanged: the portrait screenshots of 1.0.9 and 1.0.10 (poster, open, Drive's controls, playing) were compared pixel by pixel on Android and iPhone, with no layout difference. Computers are unchanged (desktop 1440 px compared pixel by pixel again).
* Text updates: the newest pending version is now found by version order, so the 1.0.10 text updates count as newer than 1.0.9 (a plain string comparison would have put 1.0.9 first).

= 1.0.9 =
* Drive theatre on phones, portrait: Drive's play button, ±10 seconds and time row were cut off below the video (reported on an Android phone). Cause: in 1.0.8 the portrait video was a 16:9 box only about 230 px tall. Drive chooses its controls from the shape of its own frame: a wide frame gets the landscape layout (seek bar at the top, play row at the bottom), which needs 420 px of height, so in that box the play row fell below the frame. Drive's player is now given the whole screen below a 64 px top bar that holds ✕, the lesson title and the rotate hint. A tall frame gets Drive's own phone layout (big play button, ±10 seconds, time, then volume, captions, speed and settings), and all of it fits. While the video is paused, Drive's picture fills the frame; while it plays, Drive draws the video itself.
* Drive theatre, landscape: Drive's frame is built at least 420 px tall (scaled down to fit when the screen is shorter, as on most phones), so the play row at the bottom is no longer cut off either. ✕ now has its own 64 px strip on the left, so it no longer covers the start of Drive's seek bar.
* The rotate hint moved from the bottom of the screen (where it lay over Drive's controls) to the top bar, under the title.
* Computers, touch-screen laptops and desktop windows are unchanged: the inline Drive player keeps its own sizing. The test compares 1440 px desktop screenshots of 1.0.7 and 1.0.9 pixel by pixel. YouTube and the AMK player are unchanged.
* Tests: tests/browser/theatre.js now shows Drive's own controls (which Drive hides until the video is touched) and checks that every control lies inside the frame and none is under ✕, the title or the hint, in portrait and landscape and after turning the phone. On the 1.0.8 code this check fails in portrait, with the play button ending at 368 px in a 300 px frame, which matches the phone photo. The test's Android "turned" screenshots are now taken through CDP, because Playwright's own screenshot turned the emulated phone back.

= 1.0.8 =
* Mobile theatre mode for Google Drive lessons (AMK Settings → Video → "Mobile theatre mode for Drive", on by default). On phones and tablets (a touch screen up to 1024 px wide: both must be true) the Drive player is no longer squeezed into the page. The lesson shows a 16:9 poster instead: Drive's thumbnail of the video (or the course picture if there is none), a large gold play button, "Tap to watch" with the lesson length, and a soft dark gradient. The poster is a button with no Drive link, and it loads nothing from Drive until it is shown.
* A tap opens the video on a black layer over the whole screen (above the site header; the page behind cannot scroll). Google's Drive player is created only once the layer has its final size, so Drive builds it at full size. In portrait the video is the largest 16:9 that fits; in landscape it uses the whole screen inside the phone's safe area. On Android the layer also goes full screen (Fullscreen API). The iPhone has no full screen for page elements, so there the layer itself covers the screen.
* On the layer: a large ✕ (48 px) at the top left, the lesson title, and "Rotate your phone for full screen" in portrait (gone after 3 seconds). ✕, the phone's Back button and Esc close it. Closing removes the Drive player, which stops the video. The page returns to where it was, focus goes back to the play button, and "Mark complete / Next lesson" is scrolled into view. Turning the phone while the video is open reloads Drive once, after a 300 ms pause, so it lays itself out again.
* Accessibility: a dialog with aria-modal and labels; focus stays in the layer and the page behind is inert. Reduced motion is respected.
* Computers, touch-screen laptops and narrow desktop windows keep the Drive player on the page, exactly as before (the test compares 1440 px desktop screenshots of 1.0.7 and 1.0.8 pixel by pixel). YouTube and the AMK player are unchanged. If the AMK player has to switch to Drive's player, phones get the theatre for it too.
* Drive thumbnails are requested without a referrer: Google refuses thumbnail requests that come from another website.
* Tests: new tests/browser/theatre.js on Android Chromium (Pixel 7) and iPhone 15 WebKit, portrait and landscape, with the real Drive player and with a stand-in. It checks the poster; the tap, the layer and the frame size; the position of Drive's pop-out button and the video's bottom edge, measured from screenshot pixels; turning the phone; ✕, Back and Esc; that playback stops, focus returns and the page does not jump; and that computers are unchanged. Screenshots are in docs/mobile-screenshots/player/theatre/ in the source repository.

= 1.0.7 =
* New video provider "Google Drive (custom player)": with a Google Drive API key, Drive lessons play in an HTML5 video (`https://www.googleapis.com/drive/v3/files/{FILE_ID}?alt=media&key=…`, with `&resourceKey=` when the link has a resource key) in the AMK player. The poster is Drive's thumbnail of the video. `playsinline`, `controlsList="nodownload"`, and the right-click menu is switched off on the video. As before, the video address (and so the key) is printed only for people who may watch the lesson.
* AMK player: Plyr 3.8.5 (MIT), bundled in the plugin (no CDN): play, progress, current time and length, mute and volume, speed (0.5× to 2×) and full screen, in AMK navy and gold. Plyr's icons and blank video are loaded from the plugin, and its YouTube title lookup on noembed.com is replaced by the lesson title, so the player makes no requests of its own to other sites. On iPhone, full screen uses iOS's own video player.
* YouTube lessons use the same AMK player (Plyr, privacy-enhanced youtube-nocookie.com), so every lesson looks the same. This loads YouTube's player script from www.youtube.com.
* Automatic fallback: if the video reports an error (Google refused it: quota, key, sharing or downloads switched off; or a file type the browser cannot play), does not load within 8 seconds, or does not start within 8 seconds of pressing play — or YouTube reports an error or is not ready within 8 seconds — the lesson switches by itself to the Drive / YouTube player it used before. The reason and the device ("iPhone · Safari") are listed in AMK → Troubleshooting → "Video player" (last 100; no names or IP addresses; nonce, 20 reports an hour per visitor, access checked). If the player script is blocked, Drive videos still play with the browser's own controls.
* Touch screens: the control bar no longer disappears straight after a tap (Chrome sends "mouseleave" after a tap); it hides after 3 seconds.
* AMK Settings → Video (new tab): "AMK video player" On (recommended) / Off, "Google Drive API key" (administrators only, never shown again after saving) with step-by-step instructions to create the key in Google Cloud Console (enable the Drive API, create a key, restrict it to your website and to the Drive API only) and a "Test key" button that checks one lesson's video with Google. "Hide Drive pop-out button" and the Bunny Stream settings moved here.
* Video links: each lesson shows "Drive – custom player ✓", "Drive – fallback player" (with the reason) or "YouTube – AMK player ✓" after a quick check with Google (kept for 12 hours, "Check again" to repeat), and warns when a Drive file is not an MP4. A file that cannot use the AMK player for a lasting reason (downloads switched off, not shared, not a video, key problem) goes straight to the Drive player without trying.
* Theme button styles (for example Hello Elementor's crimson hover) no longer reach the player's buttons and menu.
* Tests: new tests/browser/custom-player.js on desktop Chromium, Android Chromium and iPhone 15 WebKit with a 20-second H.264/AAC MP4 served at the Drive API address (with byte ranges): the AMK player shows, plays, seeks by tapping the bar, changes speed, goes full screen, and falls back on a forced error (also with Google's real answer to an invalid key), on no answer after 8 seconds and on YouTube errors, each logged. Server tests cover the markup, settings, the log endpoint and the Google checks with mocked answers. Screenshots in docs/mobile-screenshots/player/ (custom-…) in the source repository.

= 1.0.6 =
* Lesson player (Google Drive): Drive builds its player at the size its frame has when it loads. The Drive frame is now written with its address in `data-src` and no `src`; amk.js sets `src` only once the player box has a real width (above 0 and the same on two frames in a row, watched with ResizeObserver and requestAnimationFrame). A stylesheet that arrives late, or a player that starts inside a hidden or zero-width tab, accordion or container, can no longer make Drive build its player at the wrong size.
* Lesson player (Google Drive): if the box later changes width by more than 80 px (phone turned, window resized, a closed tab or accordion opened), Drive is loaded again once, after a 0.4 second pause. It is never reloaded once someone has clicked or tapped into the player, or while it is full screen, so a playing video is never stopped.
* Lesson player (Google Drive) on phones: Drive never makes its player shorter than 300 px, so in a phone's 16:9 box (about 200 px tall) the bottom of the video was cut off and the play button sat low. In a box under 300 px tall the Drive frame is now built at a 16:9 size 300 px tall and scaled down to fit the box exactly, so the whole video shows, centred. Drive's own buttons look a little smaller there (about two thirds of their size on an iPhone). Full screen is not scaled.
* Lesson player: the size is written on the iframe itself (`position:absolute; inset:0; width:100%; height:100%; border:0`) and on its box (16:9), so it is right at the first paint with no stylesheet.
* Lesson player: `loading="lazy"` removed from the main player; the iframe has `data-no-lazy="1"`, `data-skip-lazy` and the `skip-lazy` / `no-lazyload` classes, so LiteSpeed Cache, WP Rocket, Jetpack, Autoptimize and hosting lazy-loaders leave it alone. Without JavaScript a `<noscript>` copy of the Drive player loads straight away. YouTube keeps loading straight away (it resizes itself).
* Tests: new tests/browser/player-visual.js checks what Drive actually draws, from screenshot pixels, on desktop Chromium (1440 px), Android Chromium and iPhone 15 WebKit, with the plugin's stylesheet delayed by 2 seconds and the player starting inside a hidden or zero-width container: Drive's pop-out button must be within 80 px of the box's top-right corner, the thumbnail/video must cover at least 90% of the box, and the bottom edge of Drive's player must be visible (nothing cut off). tests/browser/player.js also checks the reload rules and full screen.

= 1.0.5 =
* Lesson player: the video box is a 16:9 frame (with a padding-top fallback for old browsers) and the video fills it exactly, edge to edge, centred, with no gaps inside the rounded box. The sizing is now also written on the player itself, so a theme rule, a speed/cache plugin that removes "unused" CSS, or a lazy-load plugin can no longer shrink the video to the browser's default 300 × 150 in the top-left corner (tested: with 1.0.4 and the player CSS removed the video was 300 × 150; with 1.0.5 it fills the box).
* Lesson player: no tint, poster or fade over a playing video; the player background is black. The iframe allows autoplay, full screen, picture-in-picture and encrypted media, and has allowfullscreen, loading="lazy" and referrerpolicy="strict-origin-when-cross-origin".
* Google Drive pop-out cover: it now covers only the pop-out button (top right, 56 × 56 px, fully transparent) and never the play button, the progress bar or full screen. New setting AMK Settings → Settings → "Hide Drive pop-out button": On computers only (default) / On computers, tablets and phones / Never. On phones Drive's own mobile player puts its progress bar along the top, so the cover is off there by default.
* YouTube (recommended for free courses): plays from youtube-nocookie.com with rel=0, modestbranding=1 and playsinline=1 (plays inside the page on iPhone). Any YouTube link works: watch (also with extra parameters and on m.youtube.com), youtu.be, Shorts, embed, live and youtube-nocookie.com.
* Video links screen and lesson edit screen: the provider is detected from the pasted link (Google Drive, YouTube, Vimeo or Bunny) — the dropdown switches by itself and "Detected: YouTube" is shown under the link; the server does the same, so a YouTube link saved with "Google Drive" selected is stored as YouTube. The status column shows the saved provider.
* Lesson page on iPhone: the page now reaches the screen's safe area (viewport-fit=cover, lesson pages only) and keeps its content clear of the rounded corners and of Safari's bottom bar with env(safe-area-inset-*) padding.
* Tests: new browser test `tests/browser/player.js` — desktop Chromium, Android (Pixel 7, Chromium) and iPhone 15 (WebKit, Safari's engine), with the real Drive and YouTube players or with an offline stand-in. It checks 16:9, that the iframe fills the box exactly, that the player inside sees the same size, no tint or cover over the video, that taps on the centre and on the full-screen corner reach the player, the pop-out cover per setting, and the safe area; screenshots before and after play are in docs/mobile-screenshots/player/ in the source repository. Server tests cover every YouTube link format, provider detection and the player markup.

= 1.0.4 =
* New: three-level access control for courses and lessons, all decided by `amk_user_has_access()`. Priority: lesson setting → course setting → site setting.
* Site level (AMK Settings → Feature switches → Course access): "Free courses require login", ON by default. "Launch everything" does not change it.
* Course level: "Course type" (Free course / Paid course — students only) and "Login for this course" (Use site setting / Login required / No login needed) on the course edit screen, plus an Access column and Quick Edit in the Courses list. A paid course stays students only and cannot be set to "No login needed" (the option is disabled, and the server refuses it too).
* Lesson level: "Access" (Use course setting / No login needed (free preview) / Login required / Students only) on the lesson edit screen and as a dropdown column in AMK Learning → Video links, saved with "Save all". In a paid course only "No login needed" opens a lesson to more than students (a free preview); "Login required" there stays students only.
* Admin: the Courses, Lessons and Video links screens show the effective access of every item as a coloured badge ("Public", "Login", "Students") with the reason ("set on lesson", "from course", "set on course", "from site", "first lesson preview", "free preview, set on lesson"). The edit screens show it under the access fields.
* Website: course cards show "Free – no login", "Free with account" or "Students"; the lesson list and the lesson heading show "Free – no login", "Free with account", "Students" or "Free preview".
* Visitors watching a lesson that needs no login see the video and a small note "Log in to save your progress and notes". Mark complete and notes still need a log in (and the server still refuses them without one).
* The feature switches still apply on top: with Login switched OFF, visitors see "Opening soon" with your message and a Contact us button on lessons that need a log in, instead of a log-in button that cannot work. A free preview counts under the "Free courses" switch.
* Upgrade: existing courses are converted once — old "Public" → free course with "No login needed"; old "Free account" → free course with "Use site setting" (the same result while the site switch is ON). A course with no type saved stays students only.
* Fixed: after a Quick Edit in an AMK admin list (Courses, Lessons, Class groups…), the row lost its AMK columns until the page was reloaded.
* Tests: server tests now include an access matrix of 128 combinations (site ON/OFF × 4 course settings × 4 lesson settings × visitor / free user / student / admin), checking the rule, the label and the "why", and that a locked lesson's HTML never contains the video address; plus saving, Quick Edit, Video links, the site switch and the upgrade. New browser test `tests/browser/access-admin.js` (admin screens and what a visitor sees). The mobile audit has 4 new states (free preview as visitor and free user, Login OFF "Opening soon", Login OFF public lesson) and now also checks that the access labels are visible.

= 1.0.3 =
* Lesson page, locked and "video coming soon" states: the box no longer has a fixed 16:9 shape, so the lock icon (top) and the buttons (bottom) are no longer cut off on phones. The box grows with its text; icon, text and buttons are stacked, and the buttons are full width, at least 48 px tall, 12 px apart. Only the real video player keeps 16:9.
* Lesson page: on phones the page was about 30 px wider than the screen (it scrolled sideways) and had double side padding; the course bar now runs edge to edge with 20 px padding. "Course lessons" now sits straight under the video on phones and tablets as a fold-out section showing "1 of 3", and stays open beside the video on wide screens. Lesson buttons share the width and the lesson tabs fit the screen.
* Dashboard (free user, student and parent, overview and private folder): on phones and tablets the page was 860–1045 px wide (it scrolled sideways, also at 768 px). Fixed; the sidebar is now a top tab bar that scrolls sideways and brings the current tab into view. The "Enrolled · …" label wraps instead of pushing off the screen, the "Next live class" date badge keeps its shape, and the parent's course list has spacing between the course and its progress.
* Private folder: file names and tutor feedback are stacked in the file cards, and the file link is a full 44 px tap target.
* Headings scale smoothly with the screen (CSS clamp): page titles are 33–38 px on phones instead of 42 px.
* Top bar: on phones it now shows "07515 533822 · Email us" on one line with 44 px tap targets; the news line was meant to be hidden on phones but still showed (a CSS rule was beaten by a stronger one).
* FAQ accordions: long questions were cut off at 360–375 px because the theme stops buttons wrapping; they now wrap.
* Tap targets of at least 44 × 44 px: footer links, footer Terms/Privacy/Cookies, breadcrumbs, contact phone and email links, "Forgot password?", the consent and "Remember me" checkboxes (the whole label), the legal page contents list, the "Full terms" link and the reply-method choices on the contact form.
* "Coming soon" dialog (feature switches): its buttons had no styling (24 px tall). They are now 48 px, full width on phones, and the dialog scrolls inside itself on short screens.
* WooCommerce on phones: basket remove (×) and product links are 44 px tap targets; the order-received page no longer scrolls sideways with a long email address; notices with a button (e.g. "Confirm email address") show the text first and a full-width button below instead of squeezing the text; page titles line up with the content; links use the site's navy instead of the theme's pink.
* Buttons in a row share the width evenly on phones.
* Tests: new permanent mobile audit `tests/browser/mobile.js` (with test data from `tests/fixtures/mobile-states.php`). It opens 35 pages and states at 360, 375, 390, 414 and 768 px and fails on clipped content, horizontal scroll, anything off the screen, buttons on top of text, text sticking out of its box, small tap targets, form fields under 16 px, oversized headings, tables not stacked, text too close to the edge, stretched images, fixed bars covering the screen and a dialog that does not fit. 1.0.2: 355 problems, 0 of 35 states passing. 1.0.3: 0 problems, 35 of 35. Before/after screenshots at 390 px are in docs/mobile-screenshots/ in the source repository.

= 1.0.2 =
* Admin menus by category: the single "AMK" menu is replaced by AMK Learning (Courses, Lessons, Video links), AMK Classes (Class groups, Masterclasses, Timetable), AMK Students (Students, Student folders), AMK Content (Testimonials, FAQs, Legal text), AMK Inbox (Enquiries, Subscribers, with an unread count bubble) and AMK Settings (Overview, Setup, Settings, Feature switches, Site Manager, Email delivery, Troubleshooting, How to use). Each has its own icon and they sit together in the sidebar. Old admin links redirect to the new screens.
* New Students screen: list, search and filter accounts; enrol or unenrol by hand with an end date; choose class groups; link or unlink a parent by email; open the student's folder.
* New Timetable screen: weekly class groups (time, places, students, meeting link set or missing) and upcoming masterclasses (places left, product).
* New Legal text screen: edit Terms, Privacy and Cookies; the Legal page widgets use your text. "Reset to starter text" goes back to the original.
* New role "AMK Site Manager": WooCommerce Shop Manager capabilities plus manage_amk_learning, manage_amk_classes, manage_amk_students, manage_amk_content, manage_amk_inbox and manage_amk_settings. Every AMK screen now checks these capabilities instead of manage_options. Site Managers see only Dashboard, WooCommerce (Orders, Customers, Products, Reports, Coupons), the AMK menus and their Profile. Other screens are blocked by direct URL as well (they go to the AMK Overview with a notice). Update notices and other plugins' notices are hidden for them. They cannot create or promote users, or install or edit plugins and themes, and payment secret keys are only visible to administrators.
* AMK Settings → Site Manager (administrators only): switches, off by default, for Media Library, editing Pages with Elementor, approving testimonials and Email delivery settings, plus a "Create Site Manager user" button that sends the WordPress set-password email.
* Feature switches (AMK Settings → Feature switches): Login, Sign up, Student dashboard, Free courses, Paid courses / membership checkout, Resource purchases, Free resource downloads, Private folders, Masterclass booking, Newsletter, Contact form and Leave a review. When a feature is OFF the website still shows everything, but using it opens an accessible "Coming soon" dialog with your own message and a "Contact us" button. The server refuses it too: form and AJAX handlers, log in (including wp-login.php), registration (including WooCommerce), add to basket and checkout for the affected products, lesson pages and progress, folder uploads and files, downloads and direct links. Administrators and Site Managers can still use and test everything, with an admin-bar notice such as "Login is OFF for visitors". "Launch everything" turns every switch on. Everything is ON after updating.
* Tests: new server checks for the menus, old links, Students screen, Site Manager capabilities and blocked screens, and every feature switch ON and OFF for visitors, members and staff (including direct POSTs). New browser test `tests/browser/admin-roles.js` logs in as administrator, Site Manager, student and visitor.

= 1.0.1 =
* Student folders: the student is emailed when you add a file to their folder (new switch in AMK → Settings → Notifications, on by default).
* Log in: failed logins on wp-login.php now count towards the same lock as the site's log in form, and the lock is the same whether the person types their username or their email. A successful log in clears it.
* Masterclasses: booking closes when a masterclass starts (also for direct basket links), and it leaves the listings at the same moment. A masterclass with no capacity set has unlimited places instead of showing "Sold out".
* Dashboard: when a student is waiting on the dashboard before class, the page refreshes itself when the "Join class" button is due.
* Readme: button names now match the screens ("Build my website", "Delete sample content").
* Tests: new checks for parent accounts, the under-18 parent email, student folders and their emails, the lesson player (Drive /preview, pop-out cover, no video address for locked users), wp-admin blocking, the log in lock, the Animations switch in all 33 widgets, Hello Elementor buttons and inputs (hover and focus), masterclass places and dates, and the "Join class" button. Server checks 99 → 171, browser checks 47 → 64.

= 1.0.0 =
* First release.
