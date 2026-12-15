# Mobile screenshots (v1.0.3)

Full-page screenshots at 390 px wide of every page and state checked by the mobile audit
(`amk-platform/tests/browser/mobile.js`).

- `before/`: version 1.0.2 (a clean test site upgraded by ZIP), before the mobile fixes.
- `after/`: version 1.0.3.

Audit result at 360, 375, 390, 414 and 768 px:

| Version | Pages/states passing | Problems |
|---------|----------------------|----------|
| 1.0.2   | 0 of 35              | 355      |
| 1.0.3   | 35 of 35             | 0        |

States: home, home with the mobile menu open, about, classes, courses, a course page; lesson as a visitor
(open lesson, free lesson locked, student lesson locked), as a free user (student lesson locked), as a student
(unlocked, "video coming soon"); resources with products and empty ("coming soon"); testimonials with items and
hidden; contact (FAQ tab, Terms tab); log in; sign up; dashboard for a free user, a student (overview, empty
private folder, folder with files and feedback) and a parent (overview, folder with files); basket; checkout;
My Account (dashboard, orders); order received; privacy policy; cookie policy; terms and conditions; and the
"coming soon" dialog of the feature switches.

Some 1.0.2 dashboard screenshots are wider than 390 px: those pages really were wider than the phone screen
(860–1045 px) and scrolled sideways.
