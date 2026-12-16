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
