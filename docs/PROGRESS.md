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

## In progress
- Nothing. v1.0.1 complete.

## Notes
- git push to GitHub fails with 403 (Claude GitHub App not installed on qfqa/amk-platform); commits are local on branch claude/sweet-cray-wh3d7b.
