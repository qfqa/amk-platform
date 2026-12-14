# AMK English Tutoring Platform — build plan (Step 1)

Plugin: **AMK English Tutoring Platform** · folder `amk-platform` · prefix `AMK_` / `amk_` · CSS `.amk` · text domain `amk-platform`
Credit: `Author: OROGO ADVERTISING` — "Designed & developed by OROGO ADVERTISING."

Source design: `amk-design-reference/` (style "A2 – Navy & Gold").

## 1. Page → section → widget → main controls

One widget per section. Header and Footer are their own widgets. Widgets are reused where the design repeats a section with different text.

| Page | Section | Widget (Elementor title) | Main controls |
|---|---|---|---|
| All | Top bar + header + menu | **AMK — Header** | top-bar on/off, label/text/link (defaults from Settings), phone/email from Settings, logo (letter / image), menu source (WP menu location `amk_header` → fallback repeater), login link + label, sign-up button + link, sticky, mobile menu |
| All | Footer | **AMK — Footer** | about text, socials (from Settings, hidden when empty), 2 link columns (WP menus `amk_footer_1` / `amk_footer_2` → fallback repeaters), contact column or newsletter column (switch), legal links, copyright (auto year), OROGO credit on/off |
| Home | Hero | **Home — Hero** | badge, title before / highlight / after, text, 2 buttons, 4 stats (repeater), main image, floating live card (image + label + LIVE), floating badge card (title/text), animations |
| Home | Feature strip | **Feature strip** | repeater (icon, title, text), overlap on/off |
| Home | Classes | **Class cards** | heading block, link, 2 class cards (repeater: image, tag, title, text, chips, link), masterclass card (auto from Masterclasses CPT, count, link) |
| Home | Student hub | **Student hub** | eyebrow, title, steps repeater, button, dashboard preview texts |
| Home | Resources | **Resources grid** (compact mode) | mode compact/full, count, filters on/off, button text/link — pulls REAL WooCommerce products |
| Home | About | **Tutor intro** | image, quote card, eyebrow, title, text, ticks repeater (with "hide when it contains [brackets]"), button |
| Home | Timetable | **Timetable** (home mode) | heading, link, show year-group column, include masterclasses, button labels — reads Class groups + Masterclasses |
| Home | Testimonials | **Testimonials showcase** | heading, count; hidden from visitors until an approved testimonial exists |
| Home | FAQ + contact | **FAQs with contact box** | eyebrow, title, text, FAQ group, count, contact box (from Settings), link |
| Home | CTA with photo | **CTA — Photo banner** | image, overlay, title, text, button (default = discovery-call CTA) |
| About | Hero | **Page hero** (light, with image + badge) | breadcrumb, eyebrow, title/highlight, text, buttons, chips, image, badge (hidden while it holds [brackets]) , style light/navy, align |
| About | My story | **Story — two columns** | eyebrow, title, paragraphs repeater (placeholder paragraphs hidden from visitors) |
| About | Stat cards | **Stat cards** | repeater (value, label, dark on/off); a card whose value/label holds `[brackets]` is hidden from visitors (shown in editor with a note) |
| About | How I teach | **Numbered cards** (style "big number") | eyebrow, title, cards repeater |
| About | For parents | **Image and text** | image, side, eyebrow, title, text, button |
| Classes | Hero | **Page hero** (light, chips) | as above |
| Classes | Class rows | **Class details** | rows repeater (image, tag, title, text, ticks, price, price note, button, second "Join now" button) |
| Classes | What to expect | **Numbered cards** (style "badge") | as above |
| Classes | Timetable | **Timetable** (full mode) | term name/dates from Settings, year-group column |
| Classes | Masterclasses | **Masterclasses** | heading, count — reads Masterclasses CPT (sold-out state, past hidden, Reserve → basket) |
| Classes | CTA | **CTA — Banner** (gold) | title, text, button, colour style gold/navy |
| Courses | Hero | **Page hero** (navy, info box) | info box shows the visitor's real plan (Free / Student / logged out) |
| Courses | Library | **Course library** | filters All/Free/Paid, count label, locked state — reads Courses CPT with real access + progress |
| Courses | Band | **Feature band** (light, with button) | items repeater, button |
| Lesson | Player | **Lesson player** (also used by the single course / lesson templates) | course/lesson chosen by URL; labels |
| Resources | Hero | **Page hero** (light, search box) | search box sends the query to the Resources grid |
| Resources | Grid | **Resources grid** (full mode) | filters Free/Premium + Subject + search (AJAX), "Show more" |
| Resources | Band | **Feature band** (navy) | items repeater |
| Testimonials | Hero | **Page hero** (centred) | |
| Testimonials | Featured | **Featured testimonial** | image, picks the featured approved testimonial |
| Testimonials | Grid | **Testimonials grid** | count, colour rotation |
| Testimonials | Leave a review | **Review form** | texts, Google review link (hidden when empty) |
| Contact | Hero | **Page hero** (navy) | |
| Contact | Form + aside | **Enquiry form** | form texts, recipient override, auto-reply, contact details box, discovery-call box (booking link from Settings → falls back to the form topic) |
| Contact | FAQs / Terms tabs | **Help tabs** | tab labels, FAQ group, terms source (Legal document "terms" preset or own sections), footnotes |
| Log in | Split screen | **Log in / Sign up** | image, panel texts, ticks, default tab |
| Dashboard | Hub | **Student dashboard** | labels, upgrade panel texts |
| Legal pages | Document | **Legal document** | preset privacy / cookies / terms, own sections repeater, in-page tabs, TOC, last updated, cookie register |
| Any | Booking | **Booking embed** | mode iframe/button, URL (Settings fallback), heights desktop/tablet/mobile, layout full / side panel, meeting format note |
| Any | Newsletter | **Newsletter** | heading, text, consent text |

33 widgets in category **"AMK English Tutoring"**.

## 2. Links, buttons, forms, phone, email, embeds

| Item | Goes to |
|---|---|
| Logo | Home page |
| Menu: Home, About, Classes, Courses, Resources, Testimonials, Contact | matching pages (WP menu "AMK Main menu") |
| "Student log in" | Log in page (logged in → "My dashboard") |
| "Sign up free" | Log in page `?tab=signup` (logged in → hidden) |
| Phone `07515 533822` | `tel:+447515533822` everywhere |
| Email | `mailto:` the Settings email (⚠️ `@gmail.co.uk` must be confirmed — it is a setting) |
| "Book a free 15-min discovery call" / "Book my free call" / "Pick a time" | Settings → booking link if set, otherwise `/contact/?enquiry=discovery-call#enquiry-form` |
| "View classes & timetable", "See classes", "See my classes" | Classes page (`#timetable` for timetable links) |
| "Enquire about a place" (class cards) | `/contact/?enquiry=language-class` / `literature-class` |
| "Request a place" (timetable) | `/contact/?enquiry=class-{id}#enquiry-form` (class group topic pre-selected) |
| "Join waitlist" | same, topic "Waitlist: {class}" |
| "Reserve" (masterclass) | adds the masterclass WooCommerce product to the basket → checkout; sold out → hidden, "Sold out" badge |
| "Join now" (membership) | `?amk_join=1` → basket + checkout (WP Swings driver) or Stripe Checkout (Stripe Billing driver) |
| "Start course" / "Continue" | course URL (`/course/{slug}/`) → lesson player |
| "Unlock with enrolment" | Classes page |
| Resource "Download" (free) | logged-in free account → protected direct download (setting) ; otherwise £0 quick checkout (email only) |
| Resource "Add to basket" / "Buy now" | `?add-to-cart={id}` → Basket |
| "Browse all resources" | Resources page |
| "Read more about me" / "Ask me a question" | About / Contact |
| "Send an enquiry →" | Contact `#enquiry-form` |
| "All FAQs, terms & conditions →" | Contact `#faqs` |
| "Create my free account" / "Create free account" | Log in page `?tab=signup` |
| "My dashboard" | Dashboard page |
| "FAQs & Terms" | Contact `#faqs` |
| "Privacy" / "Terms" (footer) | Privacy Policy / Terms & Conditions pages |
| "Review us on Google" | Settings → Google review link (hidden when empty) |
| Social icons | Settings links, new tab, `rel="noopener"`, hidden when empty |
| "Join class" (dashboard) | class group meeting link (Google Meet), shown only to that group, only from X min before start |
| "Manage subscription" | WooCommerce My Account → Subscriptions (WPS) or Stripe customer portal |
| "Log out" | `wp_logout_url()` → home |
| Forms | Enquiry, Newsletter (footer + widget), Leave a review, Log in, Register, Private-folder upload, Lesson notes, Admin feedback |
| Embeds | Lesson video (Google Drive `/preview`, YouTube nocookie, Vimeo, Bunny Stream with token), Booking iframe (Calendly / Microsoft Bookings) |

## 3. Decisions taken (sensible defaults, no blocking questions)

1. **Email** `amkenglishtutoring@gmail.co.uk` is stored as a setting, flagged on the "What's left to do" list ("confirm — Gmail addresses normally end in @gmail.com").
2. **Booking link**: none yet → discovery-call buttons open the Contact form with the topic pre-selected; the Booking embed widget shows an editor-only placeholder.
3. **Plugin folder** is `amk-platform` (project details override the generic `{slug}-widgets` name). ZIP: `amk-platform-v1.0.0.zip`.
4. **Elementor structure**: pages are built with classic section → column → widget data (works in Elementor 3.18 → 4.x), Elementor Canvas template, column gap "no", so each AMK widget controls its own full-width layout.
5. **Checkout pages** are created with the classic `[woocommerce_cart]` / `[woocommerce_checkout]` shortcodes because the free WP Swings subscription plugin and the "email-only free checkout" field filter need the classic checkout. Block checkout is still styled if the owner switches.
6. **Subscription driver 1** (default) = WP Swings "Subscriptions for WooCommerce" 2.1.x. Hooks verified in its source: `wps_sfw_order_status_changed`, `wps_wsp_after_subscription_active`, `wps_sfw_subscription_cancel`, `wps_sfw_cancel_susbcription`, `wps_sfw_expire_subscription_scheduler`, `wps_sfw_subscription_active_renewal`, `wps_sfw_after_renewal_payment`, `wps_sfw_recurring_payment_failed`. Several gateway-level status changes in WPS update `wps_subscription_status` **without** firing a hook, so the driver also listens to `updated_post_meta` / order saves and a **daily + login-time reconciliation** re-checks every student.
7. **Driver 2** = built-in Stripe Billing (Checkout in subscription mode, signed webhooks, customer portal).
8. **PayPal**: subscription baskets show only `wps_paypal` (WP Swings PayPal, supports renewals); one-off baskets show WooCommerce PayPal Payments (`ppcp-gateway`), falling back to `wps_paypal` if PayPal Payments is not active. Klarna is removed from subscription baskets (both the `stripe_klarna` gateway and the `klarna` method inside Stripe's payment element). Stripe is forced to save the card for subscription baskets so WP Swings can renew.
9. **Lesson files** (view-only PDFs and worksheets) are uploaded through the lesson screen into protected storage (`uploads/amk-private/…`), never the public Media Library, and served only through the access-checked endpoint.
10. **Free resources**: default = quick £0 checkout with email only (works for guests); setting allows direct download for logged-in free accounts.
11. **Under-18 consent**: every student registration requires a parent/guardian email + consent tick; consent wording, date and a hashed IP are stored; the parent gets a confirmation email; parents who register with that email are linked automatically.
12. **Times** use the WordPress timezone (setup sets `Europe/London`).
13. **Testing**: the build is tested on a real local WordPress 7.2 + Elementor 4.4 + WooCommerce 11.3 + WP Swings 2.1 + Hello Elementor install (stronger than stubs), with WP-CLI server tests and Playwright browser tests.

## 4. Build order (one go, commit per module)

1. Foundation + settings → 2. Header/Footer + page widgets + animations → 3. Forms, newsletter, legal, booking → 4. WooCommerce resources, masterclasses, styled checkout, gateway rules → 5. Roles, access, subscription drivers, manual enrolment → 6. Courses, lessons, Drive video, progress, login/register → 7. Dashboard, private folders, feedback, parent link, notifications → 8. Admin screens, Video links, How to use, one-click Full website setup → 9. Full test suite + clean-install test → 10. ZIP, readme, docs, report.
