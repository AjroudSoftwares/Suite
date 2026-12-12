# assets-src

Sources of the front-end files the bundle **vendors** under `assets/vendor/`. Apps never use this folder: they get
the built files, served by AssetMapper. Only maintainers rebuild them, with Node:

| Output | Rebuild |
|---|---|
| `assets/vendor/tiptap/tiptap.min.js` | `cd assets-src/tiptap && npm ci && npm run build`, then update `assets/vendor/tiptap/VERSION` |
| `assets/vendor/chartjs/chart.min.js` | `cd assets-src/chartjs && npm ci && npm run build`, then update `assets/vendor/chartjs/VERSION` |
| `assets/vendor/bootstrap/*.css` | Copy `dist/css/bootstrap(.rtl).min.css` from Bootstrap's release, removing the `sourceMappingURL` comment |

Versions are pinned exactly in `package.json` / `package-lock.json`. Pick releases at least two weeks old.
