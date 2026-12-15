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
| `media/` | Four lesson videos (MP4, 854x480) with WebVTT captions and posters; `media/staff/` holds five staff training videos (MP4, 1280x720) with captions and posters. |
| `build/` | Build sources: `build_blueprint.py`, the setup parts, CSS, video scripts and renderers. |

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

To rebuild, install Pillow in your Python environment and run `python build/build_blueprint.py local`. Both blueprints embed the two PHP plugins. Start the media server with `python build/cors_server.py` before using the local blueprint. The generated kitchen photograph in `build/assets/kitchen.jpg` is illustrative.
