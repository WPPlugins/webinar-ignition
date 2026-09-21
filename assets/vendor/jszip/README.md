# JSZip — local bundle

- Version: 3.10.1
- Source: `jszip@3.10.1` from npm
- File: `jszip.min.js` (UMD build, sets `window.JSZip`)
- License: MIT (dual-licensed MIT/GPLv3; used under MIT) — see `LICENSE`

Bundled locally so the KI-Agent page never loads a CDN reference
(WordPress.org guideline #8). Lazy-loaded only when a `.docx/.pptx/.xlsx/.odt`
file is attached.
