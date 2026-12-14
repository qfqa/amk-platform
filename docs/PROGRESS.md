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

## In progress
- Nothing. Build complete.

## Notes
- git push to GitHub fails with 403 (Claude GitHub App not installed on qfqa/amk-platform); commits are local on branch claude/sweet-cray-wh3d7b.
