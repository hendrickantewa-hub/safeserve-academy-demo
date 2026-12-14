# SafeServe Academy: WordPress learning site demo

**[Open the live demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/hendrickantewa-hub/safeserve-academy-demo/main/blueprint.json)**

https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/hendrickantewa-hub/safeserve-academy-demo/main/blueprint.json

A demo online learning site for **SafeServe Academy**, a fictional training brand for small food businesses in Namibia. It runs free in WordPress Playground and uses only free software from wordpress.org:

* **Astra** theme (free, mobile first)
* **Tutor LMS** plugin (free, slug `tutor`)

Every page footer reads: *Demo built by Cantex Digital Marketing Solutions*. SafeServe Academy is not a real company and the site does not represent any client.

## Files

| File | What it does |
|---|---|
| `blueprint.json` | WordPress Playground blueprint. Logs in as admin, installs and activates Astra and Tutor LMS from wordpress.org, writes the setup script into Playground, runs it, then opens the home page. |
| `setup.php` | Creates all the demo content with WordPress and Tutor LMS functions and data structures. It also writes a small must use plugin, `wp-content/mu-plugins/safeserve-demo-tools.php`, for the browser tab titles and the learner progress export (see below). This is the readable source of the setup script. |
| `README.md` | This guide. |

## How the setup script is loaded (and why)

The blueprint uses **`writeFile` with the full contents of `setup.php` embedded as a string**, written to `/tmp/safeserve-setup.php`. A `runPHP` step then loads WordPress (`/wordpress/wp-load.php`) and requires that file.

Why this approach rather than a URL resource:

1. **One self contained file.** `blueprint.json` works on its own. Locally, online by link, or pasted into Playground, nothing else has to be hosted or found.
2. **No hosting or CORS dependency.** A URL resource only works once `setup.php` is online with the right CORS header, and the link breaks if that file moves. A local "bundled" file needs an extra consent flag (`--blueprint-may-read-adjacent-files`) on the command line and a ZIP bundle on the web.
3. **No version drift.** The setup that runs is always the one inside the blueprint you launched.
4. `/tmp` is outside the website folder, so the script can never be opened from a browser.

`setup.php` stays the file you edit. After changing it, copy it back into the blueprint with [jq](https://jqlang.org):

```bash
jq --rawfile php setup.php '(.steps[] | select(.step == "writeFile") | .data) = $php' blueprint.json > blueprint.tmp && mv blueprint.tmp blueprint.json
```

`setup.php` also works on a normal fresh WordPress site (with Astra and Tutor LMS active) using WP-CLI: `wp eval-file setup.php`.

**Safe to run once:** the script saves a `safeserve_demo_installed` option when it finishes. If it runs again on the same site it prints a message and changes nothing.

## Launch it locally

You need Node.js (a current LTS version, 20 or newer) and an internet connection (Playground downloads WordPress, Astra and Tutor LMS).

```bash
cd folder-with-the-files
npx @wp-playground/cli@latest server --blueprint=blueprint.json
```

When the terminal shows `Ready! WordPress is running on http://127.0.0.1:9400`, open that address. The first start takes a minute or two. Stop the server with Ctrl+C. Each start builds a fresh site.

## Launch it online (once the files are hosted)

`blueprint.json` is hosted in this public repository (it is the only file Playground needs). Use one of these.

**Option A: `?blueprint-url=` (recommended).** Put `blueprint.json` somewhere public that returns the raw JSON with the header `Access-Control-Allow-Origin: *`. A public GitHub repository works if you use the `raw.githubusercontent.com` address, not the normal `github.com/.../blob/...` page:

```
https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/hendrickantewa-hub/safeserve-academy-demo/main/blueprint.json
```

**Option B: blueprint in the `#` fragment.** Here the part after `#` is the blueprint JSON itself (not a link to it), either URL encoded or Base64 encoded. Because `setup.php` is embedded, this link is long (around 80 KB), so it is fine for a button on your own site but not for typing or messaging. Make a Base64 link with:

```bash
node -e "const fs=require('fs');const j=JSON.stringify(JSON.parse(fs.readFileSync('blueprint.json','utf8')));console.log('https://playground.wordpress.net/#'+Buffer.from(j,'utf8').toString('base64'))" > playground-link.txt
```

Playground sites in the browser are temporary. Refreshing or closing the tab starts again from the blueprint.

## Logins

| Role | Username | Password | Notes |
|---|---|---|---|
| Administrator (course team) | `admin` | `password` | Playground default. You are logged in as admin automatically. Shown on the site as "SafeServe Academy Team". |
| Demo learner | `selma` | `SafeServe2026!` | About halfway through the course (5 of 9 items, 56%). Passed the Module 1 and Module 2 quizzes. |
| Demo learner | `petrus` | `SafeServe2026!` | Just started (2 of 9 items, 22%). One Module 1 quiz attempt below the pass mark, so he can retry. |

To see the site as a learner: log out (top right of the admin bar), then log in at `/wp-login.php` with a learner account. Registration is open, so visitors can also create their own learner account on the **Student Registration** page.

## What each page shows

| Page | Address | What it shows |
|---|---|---|
| Home (front page) | `/` | Hero with the SafeServe promise, buttons to the course and learner dashboard, four module cards, "How it works", and a fictional brand notice. |
| Course | `/courses/running-a-safe-and-successful-food-business/` | Tutor LMS course page: description, what you will learn, requirements, the 4 module curriculum and the enrol or continue button. Learners see their progress bar. |
| About | `/about/` | Who SafeServe Academy is for, what the course includes, and an "About this demo" section naming Cantex Digital Marketing Solutions and stating that the brand is fictional. |
| Contact | `/contact/` | Placeholder contact details (`learn@safeserve.example`, a reserved demo address), a note that messages are not monitored, and a line about building a site like this. |
| Learner dashboard | `/dashboard/` | Tutor LMS dashboard. Learners see enrolled, active and completed courses, progress and a "Continue learning" card. Admin sees the instructor view. |
| Student Registration | `/student-registration/` | Tutor LMS sign up form for new learners. |

Menu: Home, Course, About, Contact, Learner dashboard.

Tutor LMS 4 may also create Cart and Checkout pages for its built in shop. They are not in the menu and the demo course is free.

## Course content

**Running a Safe and Successful Food Business** (free, beginner level, category "Food business")

| Module | Items |
|---|---|
| 1. Food safety and hygiene (fully worked) | Lesson "Food safety and hygiene basics" with a 16:9 video placeholder, a captions note and a written summary of the video, based on the WHO Five Keys to Safer Food. Downloadable worksheet (PDF in the Media Library, linked in the lesson and listed under the lesson's attached files). 5 question quiz (70% to pass, 3 tries). Assignment "Your kitchen hygiene check" with a marking guide. |
| 2. Storage and cold chain | Short lesson and a 3 question quiz |
| 3. Trading, pricing and record keeping | Short lesson (with a clearly labelled example calculation) and a 3 question quiz |
| 4. Customer service and compliance | Short lesson and a 3 question quiz |

The content is general guidance for a demo. It uses no statistics, testimonials or client claims, and tells learners to follow their local authority's current rules.

To swap the video placeholder for a real video: Tutor LMS > Courses > edit the course > open the lesson, set a video source (YouTube, Vimeo or an uploaded file with a `.vtt` caption track), and delete the placeholder block from the lesson text.

## Viewing learner progress (free Tutor LMS)

* **As a learner:** log in as `selma` or `petrus` and open **Learner dashboard**. The course card shows lessons completed and percentage. The course page and the lesson sidebar show a tick next to each finished item.
* **As admin, all quiz results:** wp-admin > **Tutor LMS > Quiz Attempts**. Lists every attempt with learner, quiz, marks, percentage and Pass or Fail. Filter by course or date, and click **Details** to see each answer. The same list is in the front end dashboard under **Quiz Attempts** when logged in as admin.
* **As admin, learner list:** wp-admin > **Tutor LMS > Students** lists learners with email, registration date and number of courses taken.

## Exporting a report: Export learner progress

The demo adds its own free export, built only on data that free Tutor LMS saves (enrolments, completed lessons and quiz attempts). No Pro features are used.

**How to use it**

1. Log in as `admin`.
2. In wp-admin, go to **Tutor LMS > Export learner progress** (at the bottom of the Tutor LMS menu). If Tutor LMS is ever switched off, the page moves to **Tools > Export learner progress**.
3. The page shows a preview table of every row. Click **Download CSV**.
4. A file such as `safeserve_learner_progress_2026_12_15.csv` downloads. Open it in Excel, Google Sheets or LibreOffice.

**What is in the CSV:** one row per learner per course, with these columns:

| Column | Where it comes from |
|---|---|
| Learner name | The learner's display name |
| Username | WordPress username |
| Email | WordPress email address |
| Course | Course title |
| Enrolled date | Date of the Tutor LMS enrolment record |
| Lessons completed | Lessons in the course that the learner has marked complete |
| Total lessons | Published lessons in the course |
| Percent complete | The same figure Tutor LMS shows the learner. Like Tutor, it counts lessons and quizzes together, so it is not simply lessons completed divided by total lessons. |
| Quizzes attempted | Quizzes in the course with at least one finished attempt |
| Quizzes passed | Quizzes with at least one attempt at or above the pass mark |
| Last activity | The latest of: enrolment, a lesson marked complete, or a quiz attempt |

Dates are written as year/month/day and time (for example `2026/12/10 23:18`) in the site time zone, so they sort correctly and spreadsheets read them as dates. With the demo data the file has two rows: Selma (3 of 5 lessons, 56%, 2 quizzes attempted, 2 passed) and Petrus (1 of 5 lessons, 22%, 1 attempted, 0 passed). The exact dates depend on the day you launch the site.

**Security:** only administrators (the `manage_options` capability) can see the page or download the file. The download checks a WordPress security token (nonce), so a link from another site cannot trigger it. Learners and instructors get a "not allowed" message. Cells that start with `=`, `+`, `-` or `@` get an apostrophe in front so a spreadsheet will not run them as formulas.

**Limits:** it shows progress, not answers. For each learner's answers, open **Tutor LMS > Quiz Attempts > Details**, and use the browser's **Print > Save as PDF** if you need that as a report.

## What needs Tutor LMS Pro

Nothing in this demo needs Pro. These are the Pro features a client might ask about:

| Feature | Free version | Tutor LMS Pro |
|---|---|---|
| Assignments with file upload and grading | Not available. The demo delivers the assignment as a lesson: learners submit by email or in the course Q&A tab, then click Mark as Complete. | **Assignments** addon. `setup.php` detects it: if it is active when the script runs, the assignment is created as a native Tutor assignment (10 marks, pass at 6, up to 5 files) instead of a lesson. |
| Per student progress reports and analytics, with export | Quiz Attempts list, Students list, and the demo's own **Export learner progress** CSV (see above). The **Details** button on the Students list appears only with Pro. | **Reports** addon and frontend Analytics: charts, course and earnings reports, per student detail pages and Pro's own data export. |
| Certificates on completion | Not available | **Certificate** addon |
| Gradebook | Not available | **Gradebook** addon |
| Enrolling learners by hand from wp-admin | Not available (the demo enrols learners in code) | **Enrollment** addon |
| Quiz export and import | Not available | **Quiz Export/Import** addon |

## Notes

* **Tested:** the first version of the full blueprint passed with Astra 4.14.4, Tutor LMS 4.2.4 and WordPress 7.2. The title separator and export were then tested in the Playground CLI with WordPress 7.2 and Tutor LMS 4.2.4 (without Astra, because wordpress.org was not reachable from the test machine): the tab titles on 23 front end, learner and admin pages, the CSV download, learner access (refused) and a bad security token (refused). The script checks for older Tutor LMS function names and falls back where it can.
* **Footer:** the text is set in Astra's footer copyright setting (Appearance > Customize > Footer Builder > Copyright). Tutor's full screen lesson and quiz views may use their own layout, so the theme footer can be hidden there.
* **Browser tab titles:** WordPress, Astra and Tutor LMS normally put a dash between the page name and the site name. The must use plugin changes this to `|` on every page, for example `Food safety and hygiene basics | SafeServe Academy`. It covers Astra pages, Tutor LMS course, lesson, quiz and dashboard pages, wp-admin and the login page (`Dashboard ‹ SafeServe Academy | WordPress`). It uses the `document_title_separator` filter, replaces Tutor's own `%1$s - %2$s` title pattern, and does a final clean up of any title that still contains a dash separator. To undo it, delete `wp-content/mu-plugins/safeserve-demo-tools.php` (this also removes the export page).
* **Relabelled Tutor LMS text:** the must use plugin also changes Tutor LMS's own labels "Course Title (a-z)" and "Course Title (z-a)" in the course sort menu to "Course Title (a to z)" and "Course Title (z to a)", and "E-Mail" on the student registration form to "Email".
* **No dashes in visible text:** all titles, content, quiz text, menu labels, user names, the footer, the browser tab titles, the export page and the CSV were scanned and contain no dash or hyphen characters. Dashes only appear in code, CSS and URLs. Button and label text that Tutor LMS or Astra print themselves comes from those products and can change when they update.
* **Branding:** green, cream and warm orange, applied through Appearance > Customize > Additional CSS. The course cover image is drawn by the script, so no stock or third party images are used.
