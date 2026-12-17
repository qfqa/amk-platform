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
