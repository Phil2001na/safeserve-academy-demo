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
| `mu-plugin/course-rules.php` | What counts as done, one home for learners, quiz results with explanations, also embedded into the blueprints. See Course rules below. |
| `mu-plugin/learning.php` | The learning workspace (My learning), also embedded into the blueprints. |
| `mu-plugin/people.php` | Enrolment and log in by cellphone number, passwords staff can hand over, WhatsApp reminders, also embedded into the blueprints. See Staff area below. |
| `mu-plugin/weak-signal.php` | Keeps a learner's photos, note and quiz answers when the signal drops, also embedded into the blueprints. |
| `mu-plugin/record.php` | The completion record: staff confirm it, the learner opens, prints or shares it, also embedded into the blueprints. |
| `mu-plugin/lighter-pages.php` | Keeps learner pages under 500 KB and staff pages under 250 KB, also embedded into the blueprints. See Lighter pages below. |
| `media/` | Four lesson videos (MP4, 854x480) with WebVTT captions and posters; `media/staff/` holds five staff training videos (MP4, 1280x720) with captions and posters; `media/samples/` holds the sample learner work, with a source for every picture in `SOURCES.md`. |
| `build/` | Build sources: `build_blueprint.py`, the setup parts, CSS (`site.css`, `brand.css` and others), video scripts and renderers. `samples.json` holds the note, files and feedback of each sample submission. |

## Run it locally

```
cd media/..   # this folder
python3 -m http.server 8099   # or any static server that sends Access-Control-Allow-Origin: *
npx @wp-playground/cli@3.1.72 server --blueprint=blueprint.local.json --port=9400
```

Version 3.1.73 of the Playground tool crashes while building this demo, so the command names 3.1.72. The hosted preview is not affected.

Then open http://127.0.0.1:9400. Note: the media server must send a CORS header; `build/cors_server.py` does this.

## How the videos play inside Playground

The blueprint has one `writeFile` step per media file with a URL resource. Playground downloads each file at boot and writes it to `wp-content/uploads/safe-trade-media/`, so the videos, captions and posters are served by the Playground site itself. The hosted link therefore only works once the `media` folder is in the repository at the address used in `blueprint.json`.

## Logins (demo only)

See the Demo guide page on the site. Demo passwords are for this throwaway Playground site only.

## Rebuild after changes

Edit the parts in `build/` (never `setup.php` directly), then run `python3 build/build_blueprint.py local`. It regenerates `setup.php`, `blueprint.local.json` and `blueprint.json`.

## Pages

| Page | Who it is for |
|---|---|
| `/` Meno home | Everyone. Who Meno is, the SAFE TRADE button and contacts. The demo opens here. Learners who are logged in go straight on to My learning; "Meno home" in their menu opens this page. |
| `/safe-trade/` SAFE TRADE | Visitors see the course introduction and Log in. Learners who are logged in see My learning at the same address. Administrators see the introduction, with a link to a preview of My learning. |
| `/handover/` Handover pack | What Meno receives on 14 May 2027, and what does not exist yet. In the menu for staff and administrators, linked from the demo note for everyone else. |
| `/user-guide/` User guide | Meno's staff. The daily work in the staff area, readable on a phone and printable on A4. Linked from the handover pack. Update it (`$ss_guide_parts`) when a button or rule in the staff area changes. |

Anything marked "To come from Meno" or "Still to come" is a gap, not a fact: Meno's story and contact details, and the hosting and domain costs. The text is in `build/setup_body.php.part`. Old links to `/?learning=...` still work.

## Learning workspace

The demo opens on Meno home, logged in as administrator. Use **Demo guide** to try an enrolled account. Selma starts with 6 of 12 activities done, one assignment waiting to be marked and her next quiz in Module 3. Petrus has failed a quiz. Guests and learners awaiting enrolment see the public course introduction.

The workspace in `mu-plugin/learning.php` shows the signed-in learner's own progress, worked out by the course rules below. Resources links to the printable PDFs, captioned videos and lesson transcripts. Staff can link directly to a report section using its URL fragment.

To rebuild, run `python3 build/build_blueprint.py local` (no extra packages needed). Both blueprints embed the seven PHP plugins. Start the media server with `python build/cors_server.py` before using the local blueprint. The generated kitchen photograph in `build/assets/kitchen.jpg` is illustrative.

## Course rules

`mu-plugin/course-rules.php` decides these in one place, using Tutor LMS hooks only:

* **Done.** A lesson is done when it is marked complete, a quiz when it is passed, an assignment when staff mark it at or above the pass mark. Work waiting to be marked is shown as "Awaiting review" and does not count yet. My learning, the course page, the lesson list, the staff reports and the CSV export all use this same count (`st_progress_of()`).
* **Finishing.** There is no Mark as Complete on assignments and no Complete Course button. The course completes itself when all 12 activities are done, and reopens if staff lower a mark below the pass mark.
* **Quizzes.** Learners can try as often as they like, because a quiz must be passed to finish. To limit the tries again, set `attempts_allowed` in `build/helpers.php.part`; staff then need a way to give a learner more tries.
* **One home.** Learners always return to My learning. Tutor's own dashboard sends learners to My learning and staff to the staff area; administrators and instructors keep it. My account has the password change and Log out. Discussions, Announcements and public sign-up are off: staff enrol the learners.

## Staff area

Made for a phone first. The overview starts with who needs attention, and each line opens that assignment or learner.

* **Cellphone numbers.** A learner can be enrolled with a cellphone number, an email address or both, and can log in with either or with the username. Numbers without a country code are read as Namibian.
* **Edit number.** Staff can correct a learner's number. The account stays the same, so progress and password are kept; a number already in use is refused.
* **Marking.** The form shows the business name and the marking points. The points are read from the list under "How it is marked" on the task's own page, so edit them there and keep that heading. Feedback is required below the pass mark.
* **Passwords.** Staff see a new password once and can pass it on from the phone's own share menu. Staff can also give an enrolled learner a new password, because many learners have no email address for a reset link.
* **WhatsApp.** The buttons open WhatsApp on the staff member's phone with a message ready to send. The platform sends nothing itself, and there is no cost or account to set up.

* **Completion record.** When a learner has passed everything, staff confirm it under that learner. The learner can then print the record or share it as a picture, which the phone draws itself. In the seeded data Hilma has a confirmed record and Martha is waiting. The line "Sample record from a concept demo" in `record.php` must come out for the live platform.

## When the signal drops

* An assignment is sent without leaving the page. If the signal drops, the photos and note stay, the page says so, and it sends again by itself when the phone is back online. Work that arrives twice is kept once.
* Quiz answers and a half-written note are kept on the phone until they are sent, so a refresh does not lose them.

## On the live host

The demo server sends every file uncompressed and does not let the phone keep any of them. A normal host does better, so ask for two things: **gzip or Brotli compression** and **browser caching** for `wp-content` and `wp-includes`. Apache hosts get both for the small files automatically (`uploads/st-light/.htaccess`); nginx needs them in its settings.

Measured as a learner on slow 3G (400 kbit/s, 400 ms), in the demo and through a stand-in for a normal host:

| Page | Demo | Normal host |
|---|---|---|
| First lesson | 471 KB, text after 8.4 s | 131 KB, text after 2.9 s |
| Its quiz | 440 KB, 7.2 s | 27 KB, 2.5 s |
| Its assignment | 466 KB, 7.5 s | 38 KB, 2.8 s |
| Next lesson | 472 KB, 8.1 s | 26 KB, 1.9 s |
| My learning again | 124 KB, 4.5 s | 6 KB, 1.6 s |

## Staff training videos

`build/record.mjs` records them from a fresh local demo and `build/render_staff_videos.py` adds the captions (the first lines of each file say how). Record again after a change to the staff area. Video 2 (Add or update a lesson) was not recorded again because that screen did not change.

## Lighter pages

`mu-plugin/lighter-pages.php` makes the learner and staff pages smaller without changing any Tutor LMS or Astra file:

* It combines the CSS and keeps only the rules a page can use, saved in `wp-content/uploads/st-light/`.
* It leaves out scripts that learners never use (the TinyMCE editor, moment, React, drag and drop) and serves Tutor's own scripts without comments.
* It sends only the icons learner pages show. Any other icon still loads the full font.

Administrators and instructors always get the original pages, so **log in as a learner or as staff to see the lighter ones**. The demo opens as administrator. To switch it off, add `define( 'ST_LIGHT_PAGES', false );` to `wp-config.php`. After a Tutor LMS or Astra update, check a lesson, a quiz and an assignment as a learner. The saved files renew themselves when the originals change.

## Before merging back

`blueprint.json` downloads its videos, captions and posters from one repository and branch. On this branch that is `Phil2001na/safeserve-academy-demo` at `claude/determined-feynman-tsrh6i`, so the preview works. Change it before this work goes into another branch or repository, or the demo will lose its media once this branch is deleted:

1. In `build/build_blueprint.py`, set the defaults of `MEDIA_REPO` and `MEDIA_REF` to where the work is going. For the original repository's branch these were `hendrickantewa-hub/safeserve-academy-demo` and `brand-polish`. For its shared client link use `main`.
2. Run `python3 build/build_blueprint.py local` and commit `blueprint.json`, `blueprint.local.json` and `setup.php` together.
3. Check that `grep -c Phil2001na blueprint.json` prints 0.
4. Push the `media/` folder to that same branch too, because the posters changed. Then open the Playground link for that branch.
