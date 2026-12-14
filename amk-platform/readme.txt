=== AMK English Tutoring Platform ===
Contributors: orogoadvertising
Tags: tutoring, elementor, woocommerce, courses, gcse
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The complete website for AMK English Tutoring: live GCSE English classes, masterclasses, video courses, downloadable resources and a private student hub.

== Description ==

Designed & developed by OROGO ADVERTISING.

Everything the AMK English Tutoring website needs, built on free plugins:

* **One-click website setup** (AMK → Setup): pages built with Elementor, menus, photos, courses and lessons, class groups, masterclasses, FAQs, resources, legal pages and WooCommerce settings. Safe to run again.
* **"What's left to do" checklist** that ticks itself (Stripe, PayPal, video links, resource files, photos, legal approval, email delivery…).
* **33 Elementor widgets** (free Elementor) in the "AMK English Tutoring" category, each with simple content controls and an animation switch.
* **Student hub:** log in / create account (with parent or guardian email and consent for under-18s), dashboard, video courses with progress and notes, private folder for uploads with tutor feedback, parent accounts.
* **Access in one place:** free account, enrolled student (monthly membership or manual enrolment with an end date), admin.
* **Payments:** WooCommerce with Stripe (card, Apple Pay, Google Pay, Klarna for one-off purchases) and PayPal. Monthly membership with Subscriptions for WooCommerce (WP Swings) or built-in Stripe Billing.
* **Video links screen:** paste Google Drive links in any format for all 40 lessons, CSV import/export.
* **Forms:** enquiries (saved with status New / Replied / Closed), newsletter (CSV export), reviews (always held for approval). Spam protection without CAPTCHAs.
* **Branded emails** and an Email delivery page with a test button.
* **Testimonials** are hidden everywhere until you approve a real one. No invented reviews, ratings or statistics.
* British English, £ GBP, accessible, mobile-first, respects "reduce motion".

== Installation ==

1. Install and activate: Elementor, WooCommerce, WooCommerce Stripe Payment Gateway, WooCommerce PayPal Payments, Subscriptions for WooCommerce (WP Swings), and the Hello Elementor theme (all free).
2. Upload `amk-platform-v1.0.1.zip` in Plugins → Add New → Upload Plugin and activate it.
3. Go to **AMK → Setup** and click **Build my website**.
4. Work through **AMK → Overview → What's left to do**.
5. Payments: see `docs/SETUP-PAYMENTS.md`.

== Frequently Asked Questions ==

= Where do I change the phone number, email or prices? =
AMK → Settings. Every page reads from there.

= How do I add lesson videos? =
AMK → Video links. Paste the Google Drive share link of each video (sharing: "Anyone with the link – Viewer").

= How do I remove the sample content? =
AMK → Setup → "Sample content" → **Delete sample content**. It moves only the samples you never edited to the bin.

= Will updating the plugin overwrite my text? =
No. Text you changed in Elementor is never replaced. Only untouched default text can be refreshed, and you can undo that.

== Upgrade Notice ==

= 1.0.1 =
Masterclass booking now closes when a masterclass starts, failed logins on wp-login.php also count towards the lock, and students are emailed when you add a file to their folder. Update by uploading the new ZIP (Plugins → Add New → Upload Plugin → Replace current with uploaded). Your content and settings are kept.

== Changelog ==

= 1.0.1 =
* Student folders: the student is emailed when you add a file to their folder (new switch in AMK → Settings → Notifications, on by default).
* Log in: failed logins on wp-login.php now count towards the same lock as the site's log in form, and the lock is the same whether the person types their username or their email. A successful log in clears it.
* Masterclasses: booking closes when a masterclass starts (also for direct basket links), and it leaves the listings at the same moment. A masterclass with no capacity set has unlimited places instead of showing "Sold out".
* Dashboard: when a student is waiting on the dashboard before class, the page refreshes itself when the "Join class" button is due.
* Readme: button names now match the screens ("Build my website", "Delete sample content").
* Tests: new checks for parent accounts, the under-18 parent email, student folders and their emails, the lesson player (Drive /preview, pop-out cover, no video address for locked users), wp-admin blocking, the log in lock, the Animations switch in all 33 widgets, Hello Elementor buttons and inputs (hover and focus), masterclass places and dates, and the "Join class" button. Server checks 99 → 171, browser checks 47 → 64.

= 1.0.0 =
* First release.
