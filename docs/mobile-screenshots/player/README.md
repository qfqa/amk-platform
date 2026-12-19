# Lesson player screenshots (v1.0.5)

Made by `amk-platform/tests/browser/player.js` on the test site, before and after pressing play:

| Device | Engine |
|---|---|
| desktop-chromium | Chromium, 1440 × 900 |
| android-chromium | Chromium, Pixel 7 emulation |
| iphone15-webkit | WebKit 26.6 (Safari's engine), iPhone 15 emulation |

- `real-…`: the real Google Drive player (a public free-preview video from the live site) and the real
  YouTube player (youtube-nocookie.com, Blender's public "Big Buck Bunny" video).
  The test machine cannot reach Google's video stream servers (googlevideo.com), so Drive shows
  "Unable to load video" and YouTube stops at its loading spinner after play. The players, their size,
  their buttons and the taps reaching them are real.
- `standin-…`: Drive and YouTube replaced by a local stand-in page with the same button positions
  (labelled "TEST STAND-IN" in the picture), so the layout and tap checks also run without internet.

What the test checks on every device: the box is 16:9 and centred, the iframe fills it exactly, the
player inside sees the same size, no tint or cover over the video, a tap on the centre and on the
full-screen corner reaches the player, Drive's pop-out corner is covered only with a mouse (setting
"Hide Drive pop-out button" = "On computers only"), and phones use the safe area (viewport-fit=cover).

Emulation is not a real iPhone: iOS's own video layer, full screen and Safari's toolbar are not part of
it. See the 1.0.5 changelog for what still has to be checked on a real phone.

# AMK player screenshots (v1.0.7): `custom-…`

Made by `amk-platform/tests/browser/custom-player.js` with `AMK_REAL=1` on the test site (desktop 1440 × 900,
Pixel 7 emulation in Chromium, iPhone 15 emulation in WebKit).

- `custom-<device>-drive-ready-real.png`, `…-drive-playing-real.png`, `…-drive-fullscreen-real.png`: a Drive lesson in
  the AMK player (Plyr). There is no real Google Drive API key here, so the browser's request to the Drive API
  address of the test file is answered by the test with a generated 20-second MP4 (colour bars with a counter);
  the poster is a frame of that MP4. "Playing" shows the control bar after a seek to the middle and speed 1.5×.
  On the iPhone emulation, full screen asks iOS for its own video player, which WebKit on Linux does not have, so
  that picture shows the page.
- `custom-<device>-drive-fallback-error-real.png`: the forced error. The lesson points at the public free-preview
  video from the live site and the browser asks the real Drive API with the test (invalid) key; Google refuses,
  and the lesson switches by itself to the real Drive player.
- `custom-<device>-drive-fallback-timeout-real.png`: the Drive API never answers; after 8 seconds the Drive player
  takes over (a test file id, so Drive's own page says the file does not exist).
- `custom-<device>-youtube-real.png`: a YouTube lesson in the same AMK player (real YouTube, youtube-nocookie.com).
- `custom-admin-…`: AMK → Troubleshooting log, the Video links status and "Test key" (Google's real answer to the
  test key), and the key instructions on AMK Settings → Video.

# Mobile theatre screenshots (v1.0.8, layout v1.0.9, turning v1.0.10, landscape controls v1.0.11): `theatre/`

Made by `amk-platform/tests/browser/theatre.js` on the test site: Pixel 7 emulation in Chromium and iPhone 15
emulation in WebKit, each in portrait and landscape.

- `theatre/theatre-<device>-<orientation>-….png`: the real Google Drive player (`AMK_REAL=1`, the public
  free-preview video). `theatre/standin/`: the same run with Drive replaced by the local stand-in ("TEST STAND-IN"
  stripes; its thumbnail is a test picture).
  1. `-1-poster`: the lesson page with the poster (Drive's thumbnail, gold play button, "Tap to watch · 12:30").
  2. `-2-open`: straight after the tap: black layer, ✕, title, the Drive player at full size (in portrait the
     rotate hint, which goes after 3 seconds). Portrait: Drive fills the screen below a 64 px top bar (✕, title,
     hint). Landscape: Drive fills the screen right of a 64 px strip for ✕.
  2b. `-2b-controls`: the same, with Drive's own controls shown (Drive hides them until the video is touched).
     The test checks that every control lies inside the frame and none is under ✕, the title or the hint.
     Landscape (since 1.0.11): Drive's frame is built at least 484 px tall, so Drive shows its normal controls
     (one row at the bottom, seek bar just above it, only the bottom strip shaded) instead of its phone-landscape
     layout (seek bar along the top, buttons scattered, the whole video dimmed).
  3. `-3-playing`: after pressing play inside Drive. The test machine cannot reach Google's video stream servers,
     so the real Drive player stops at its loading spinner; the player, its size and its buttons are real.
  4. `-4-markers`: the pixel check. Drive's page is painted magenta, its pop-out button green and the bottom edge
     of its player cyan, then counted from the screenshot.
  5. `-5-turned`: the phone turned while the video is open. Since 1.0.10 the same Drive player is kept and only
     resized (it used to be loaded again, which restarted the video). `-5b-turned-controls`: Drive's controls
     after turning.
  5c. `-5c-fullscreen-button` (Android, since 1.0.10): in landscape, when the phone has left full screen (Chrome
     can do this while turning), the layer stays open and a round Full screen button appears under ✕. It is never
     shown in portrait, so the portrait layout is the same as 1.0.9.
  6. `-6-closed`: after ✕, back on the lesson, with "Next lesson" in view.
- `theatre-desktop-1440-before.png` (1.0.7) and `theatre-desktop-1440-after.png` (1.0.9): the same lesson on a
  1440 × 900 desktop, before and after this version, with the `.json` beside each (box and frame size, classes,
  loading). The test compares them pixel by pixel: with the stand-in (`standin/`) no pixel may differ; with the
  real Drive player, under 1 % (Drive's own loading animation). The theatre is only for a touch screen up to
  1024 px wide, so computers, touch-screen laptops and narrow desktop windows do not change.
- `theatre-android-pixel7-poster-course-picture.png`: no Drive thumbnail, so the course picture is used.

- `theatre-1.0.8-bug-android-portrait-controls.png`: the 1.0.8 layout, for comparison. Its portrait video was a
  16:9 box (Drive built at 533 × 300 and scaled down). That shape is wide, so Drive used its landscape controls,
  which need 420 px of height, and its play row was cut off at the bottom. This is the bug reported from a real
  Android phone, fixed in 1.0.9.

Since 1.0.9, Drive gets a tall frame in portrait, so it shows its own phone controls at full size. In landscape
it is built at least 420 px tall and scaled down to the screen (about 98 % on a Pixel 7, 94 % on an iPhone 15),
so its controls are drawn very slightly smaller. Emulation is not a real phone: Safari's toolbars, the iPhone's notch area and Android's
real Back gesture still need a check on real phones.


## Vimeo (v1.1.0): `vimeo/`

Made by `amk-platform/tests/browser/vimeo.js` (desktop Chrome 1440 px, Android Pixel 7, iPhone 15 WebKit).

- `vimeo/`: the real Vimeo player (public video vimeo.com/76979871, an Enterprise account).
  - Screens:
    - `1-ready`: AMK controls, Vimeo thumbnail as poster, no title.
    - `3-speed-menu`
    - `4-fullscreen`
    - `6-mark-complete`: highlighted from saved progress.
    - `7-error`: missing video.
    - `locked`: the lock card for a visitor.
  - Vimeo refused to stream the video to the automated test browser (its own player reports a PlaybackError, also without the AMK player), so `2-playback-error` shows the AMK player's message.
  - Playing has to be checked on a real phone.
- `vimeo/standin/`: Vimeo's player script and page replaced by a labelled stand-in ("TEST STAND-IN for Vimeo's player"), so playing, seeking, resume and the 90% "Mark complete" highlight are shown too (`2-playing`, `5-resumed`, `6-mark-complete`).
  - The stand-in draws a title, a vimeo.com link and a control bar where Vimeo's own player has them.
  - None of them shows in the screenshots: Plyr crops them out of view and the shield covers the rest.
- On phones the controls take two rows:
  - top: time · progress bar · total time;
  - bottom: −10 s, play, +10 s, mute, captions, settings, full screen.
- The volume slider is hidden on phones (the device buttons set the volume); mute stays.
