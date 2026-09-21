# pdf.js (pdfjs-dist) — local bundle

- Version: 3.11.174 (legacy/UMD build)
- Source: `pdfjs-dist@3.11.174` from npm
- Files: `pdf.min.js` (legacy UMD build, sets `window.pdfjsLib`), `pdf.worker.min.js`
- License: Apache-2.0 — see `LICENSE`

Bundled locally so the KI-Agent page never loads a CDN reference
(WordPress.org guideline #8). Lazy-loaded only when a PDF is attached.
