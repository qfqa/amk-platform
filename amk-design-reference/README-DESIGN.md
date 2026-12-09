# AMK English Tutoring — design reference

This folder is the approved design for the AMK English Tutoring website. Use it as the visual and content source when building the Elementor plugin.

## Pages (approved style: "A2 – Navy & Gold")

| File | Page |
|---|---|
| pages/Home.dc.html | Home |
| pages/About.dc.html | About |
| pages/Classes.dc.html | Classes & Timetable (incl. masterclasses) |
| pages/Courses.dc.html | Course library (free + paid courses) |
| pages/Lesson.dc.html | Single course / lesson player |
| pages/Resources.dc.html | Resources shop (free + premium downloads) |
| pages/Testimonials.dc.html | Testimonials + "Leave a review" form |
| pages/Contact.dc.html | Contact form, FAQs and Terms & Conditions (tabs) |
| pages/Login.dc.html | Log in / Create free account |
| pages/Dashboard.dc.html | Student dashboard + private folder |
| components/Header.dc.html | Site header (top bar + menu) |
| components/Footer.dc.html | Site footer |

Images used in the design are in `images/` (free Pexels photos supplied by the agency). The tutor's own photo will replace `teacher-video-call.jpg` where the design says "Andrea".

## How to read the `.dc.html` files

They are design-tool files, not production code. Read them for layout, spacing, colours, fonts, copy and behaviour:

- All styling is inline `style="…"`; shared rules (fonts, animations, breakpoints) are in the `<helmet><style>` block at the top.
- `{{name}}` is a value filled in by the small script at the bottom of each file (`renderVals()`); the script also holds list data (courses, resources, FAQs) and the behaviour of tabs, filters and accordions.
- `<sc-for list="{{items}}">` repeats its content for each item; `<sc-if value="{{x}}">` shows content conditionally.
- `<dc-import name="Header">` / `name="Footer"` places the shared header / footer component.
- Links like `About.dc.html` mean "link to the About page".

## Design tokens

- Navy `#12233F`, deep navy `#0B1830`, navy-2 `#1B2F52`, line on navy `#2A3B5C`
- Gold `#F2B035`, gold text `#B7791F`, cream `#FDF1D8`, brown-on-cream `#7A4A00`
- Light background `#F5F6FA`, soft blue `#EAF0FB`, border `#E6E9F0`, input border `#CBD2E0`
- Body text `#3F4A5E`, muted text `#5A6478`, light text on navy `#C9D3E6`
- Teal (success / free) `#0F766E`, teal soft `#E2F3F1`, teal text `#0B5B55`
- Fonts: Fraunces (headings, 500–700, italic accent) and Inter (body, 400–700)
- Radius: 10–12px buttons/inputs, 20–24px cards, 28–32px large panels and images
- Container: max-width 1312px, side padding 64px desktop / 20px mobile
- Animations: hero rise-in (staggered), floating hero cards, pulsing LIVE dot, card hover lift + image zoom, scroll reveal (CSS `animation-timeline: view()` with fallback), all disabled under `prefers-reduced-motion`.

Everything in `[square brackets]` is a placeholder waiting for the client (prices, session length, timetable, bio, testimonials, legal text).
