# SAFE TRADE learning platform: concept demo

A working concept of the SAFE TRADE learning platform for **Meno Safe & Sustainable Foods**, prepared by Cantex Digital Marketing Solutions for Meno's SAFE TRADE application. It runs free in WordPress Playground and uses only free software:

* WordPress (latest) with the **Astra** theme (free)
* **Tutor LMS** (free version from wordpress.org)
* A small Cantex extension (must use plugin `safe-trade-tools.php`) for assignment uploads and marking, time per module, the staff area, the CSV progress report, the course materials export and the staff training page

The lessons are sample content written from the World Health Organization's Five Keys to Safer Food. All learners are fictional demo accounts and are labelled as such. The Meno logo is taken from Meno's SAFE TRADE flyer. Every page footer reads: Demo built by Cantex Digital Marketing Solutions.

## Files

| Path | What it is |
|---|---|
| `blueprint.json` | Playground blueprint for the hosted demo. Media are fetched from this repository's `media` folder on raw.githubusercontent.com. |
| `blueprint.local.json` | Same blueprint, with media served from a local server at http://127.0.0.1:8099/media |
| `setup.php` | Generated setup script (content, users, demo data, worksheets, logos). Embedded into the blueprints. |
| `mu-plugin/safe-trade-tools.php` | The Cantex extension, also embedded into the blueprints. |
| `mu-plugin/learning.php` | The learning workspace (My learning), also embedded into the blueprints. |
| `mu-plugin/lighter-pages.php` | Keeps learner pages under 500 KB, also embedded into the blueprints. See Lighter pages below. |
| `media/` | Four lesson videos (MP4, 854x480) with WebVTT captions and posters; `media/staff/` holds five staff training videos (MP4, 1280x720) with captions and posters. |
| `build/` | Build sources: `build_blueprint.py`, the setup parts, CSS (`site.css`, `brand.css` and others), video scripts and renderers. |

## Run it locally

```
cd media/..   # this folder
python3 -m http.server 8099   # or any static server that sends Access-Control-Allow-Origin: *
npx @wp-playground/cli@latest server --blueprint=blueprint.local.json --port=9400
```

Then open http://127.0.0.1:9400. Note: the media server must send a CORS header; `build/cors_server.py` does this.

## How the videos play inside Playground

The blueprint has one `writeFile` step per media file with a URL resource. Playground downloads each file at boot and writes it to `wp-content/uploads/safe-trade-media/`, so the videos, captions and posters are served by the Playground site itself. The hosted link therefore only works once the `media` folder is in the repository at the address used in `blueprint.json`.

## Logins (demo only)

See the Demo guide page on the site. Demo passwords are for this throwaway Playground site only.

## Rebuild after changes

Edit the parts in `build/` (never `setup.php` directly), then run `python3 build/build_blueprint.py local`. It regenerates `setup.php`, `blueprint.local.json` and `blueprint.json`.

## Learning workspace

The demo opens in administrator preview. Use **Demo guide** to try an enrolled account. Selma starts with seven finished activities and her next quiz in Module 3. Guests and learners awaiting enrolment see the public course introduction.

The workspace in `mu-plugin/learning.php` reads the signed-in learner's records. Each lesson completion, submitted quiz attempt and assignment submission counts as one activity. This activity count is separate from passing a quiz, receiving feedback or earning course completion. Resources links to the printable PDFs, captioned videos and lesson transcripts. Staff can link directly to a report section using its URL fragment.

To rebuild, run `python3 build/build_blueprint.py local` (no extra packages needed). Both blueprints embed the three PHP plugins. Start the media server with `python build/cors_server.py` before using the local blueprint. The generated kitchen photograph in `build/assets/kitchen.jpg` is illustrative.

## Lighter pages

`mu-plugin/lighter-pages.php` makes the pages a learner opens smaller without changing any Tutor LMS or Astra file:

* It combines the CSS and keeps only the rules a page can use, saved in `wp-content/uploads/st-light/`.
* It leaves out scripts that learners never use (the TinyMCE editor, moment, React, drag and drop) and serves Tutor's own scripts without comments.
* It sends only the icons learner pages show. Any other icon still loads the full font.

Administrators and instructors always get the original pages, so **log in as a learner to see the lighter ones**. The demo opens as administrator. To switch it off, add `define( 'ST_LIGHT_PAGES', false );` to `wp-config.php`. After a Tutor LMS or Astra update, check a lesson, a quiz and an assignment as a learner. The saved files renew themselves when the originals change.

## Before merging back

`blueprint.json` downloads its videos, captions and posters from one repository and branch. On this branch that is `Phil2001na/safeserve-academy-demo` at `claude/determined-feynman-tsrh6i`, so the preview works. Change it before this work goes into another branch or repository, or the demo will lose its media once this branch is deleted:

1. In `build/build_blueprint.py`, set the defaults of `MEDIA_REPO` and `MEDIA_REF` to where the work is going. For the original repository's branch these were `hendrickantewa-hub/safeserve-academy-demo` and `brand-polish`. For its shared client link use `main`.
2. Run `python3 build/build_blueprint.py local` and commit `blueprint.json`, `blueprint.local.json` and `setup.php` together.
3. Check that `grep -c Phil2001na blueprint.json` prints 0.
4. Push the `media/` folder to that same branch too, because the posters changed. Then open the Playground link for that branch.
