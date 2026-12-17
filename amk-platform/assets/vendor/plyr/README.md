# Plyr 3.8.5 (bundled)

- Source: the `plyr` package on npm, version 3.8.5 (https://github.com/sampotts/plyr).
- Licence: MIT — see `LICENSE.md` (Copyright Sam Potts).
- Files taken from the package: `dist/plyr.min.js`, `dist/plyr.css`, `dist/plyr.svg`.
- Change made: the last line of `plyr.min.js` (`//# sourceMappingURL=…`) was removed, because the map file is not shipped.
- `blank.mp4` is our own 16×16 silent clip (made with ffmpeg). Plyr needs it to stop a video cleanly; the plugin points Plyr to this
  local copy so nothing is loaded from cdn.plyr.io.
- The plugin also sets Plyr's `iconUrl` to the local `plyr.svg` and replaces the YouTube title lookup (noembed.com) with a local
  `data:` address, so Plyr makes no requests of its own to other websites.
