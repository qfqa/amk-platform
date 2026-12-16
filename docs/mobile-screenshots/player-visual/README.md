# Lesson player — visual test screenshots (1.0.6)

Made with `amk-platform/tests/browser/player-visual.js` on 16 December 2026, with the public test video
`https://drive.google.com/file/d/1iKIcn_gEK9tABW4n_4X_rtjvyQaOsSSl/view`. Each run compares 1.0.5 and 1.0.6.

- `live-before-after.jpg`: the live lesson page https://amkenglishtutoring.co.uk/lesson/how-paper-1-works/.
  - Left half: as it is now, on 1.0.5.
  - Right half: the same page with the 1.0.6 player markup and amk.js swapped in by the test browser. 1.0.6 is not installed on the live site.
  - On Android and iPhone, 1.0.5 cuts the bottom of the video off. Drive never makes its player shorter than 300 px, and the box is about 200 px tall.
- `standin-before-after.jpg`: the stand-in player, which lays itself out once, like the reported bug. The plugin's stylesheet arrives 2 seconds late and the player starts inside a hidden container.
  - With 1.0.5 the player is built at 0 px and stays empty (magenta), or its bottom is cut off.
  - With 1.0.6 it fills the box.
- `real-v105-…` / `real-v106-…`: the real Google Drive player in the same "late stylesheet + hidden container" case.
  - `1-before-play` is what a visitor sees.
  - `3-markers` is the measuring shot:
    - green: a square drawn where Drive laid out its pop-out button;
    - cyan: the bottom edge of Drive's player;
    - magenta: anything the video does not cover.
- `standin-v105-…` / `standin-v106-…`: the measuring shots for the stand-in.

Pass rules, counted from screenshot pixels:
- the green square's top-right corner is within 80 px of the box's top-right corner;
- at least 90% of the box is not magenta;
- the cyan line is visible along the bottom of the box.

Results: real Drive 1.0.5 30/36 (all six phone runs cut off), 1.0.6 36/36; stand-in 1.0.5 18/36, 1.0.6 36/36.

After play, the screenshots taken here show Drive's loading circle instead of the video. That is because the test machine cannot reach Google's video servers (`*.c.drive.google.com`), not because of the plugin.
