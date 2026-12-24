# Composer editor

ProseMirror edits the shared post and comment body. The existing textarea
remains the Markdown form field and fallback. The server serves the checked-in
bundle without Node.js, a CDN or any build step at deployment.

To rebuild from this directory, run `npm ci` and `npm run build`. Commit the
updated JavaScript and license notices in `public/assets/vendor/composer`.
