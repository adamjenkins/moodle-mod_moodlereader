# Moodle Reader (mod_moodlereader)

An activity module for extensive-reading programmes. Students read graded books
and take a short comprehension quiz — **chosen and marked by [mreader.org](https://mreader.org)
and shown in Moodle's own pages** — to confirm they have read each one. Words in passed
books count toward a reading goal that is reported to the Moodle gradebook.

This is a security-focused, single-purpose rebuild of the legacy `mod_reader`
plugin. It keeps the live mreader.org integration and drops the obsolete local
Moodle-quiz engine that `mod_reader` carried (dead since mreader.org took over the
quizzes in 2018).

## Requirements

- Moodle 5.2 – 5.3.
  CI-tested (GitHub Actions, moodle-plugin-ci) on MOODLE_502_STABLE and MOODLE_503_STABLE
  with PHP 8.3 and 8.4.
- mreader.org with API v2 and quizzes for Moodle to show (mreader.org v3.8 or later). If the
  connection page reports `http404` when a request is sent, the mreader.org instance does not
  offer API v2 yet; `503 not_configured` means v2 is deployed but not configured there. A server
  that can only show quizzes in its own pages is refused, and students are told quizzes are not
  available yet.
- An approved connection to mreader.org (see below). Cron must run, for the result,
  book-sync and connection-check tasks.

## Connecting to mreader.org

Site administration → Plugins → Activity modules → Moodle Reader → **mreader.org
connection** (for site administrators and managers). Fill in the institution and a contact,
check the list of what will be sent, and press **Send request**. mreader.org is free for schools and
universities; it is not available to individuals.

1. mreader.org first checks the request automatically: within about an hour it calls this
   site's `mod/moodlereader/siteproof.php`, which answers with a signature only this site's
   credential can make. That needs the site to be reachable from the internet over https
   (not in maintenance mode, not behind a password or an address allowlist). If every try
   fails, mreader.org does not keep the request, and the connection page says so and offers
   a new request.
2. A site that cannot be reached from the internet (an intranet Moodle, for example) asks
   mreader.org for an **invitation code** first and enters it in the request form. A request
   with a valid code goes straight to review, whatever the automatic check finds.
3. An mreader.org administrator confirms that the school exists and approves or declines the
   request; the page (and an email to the site administrators) shows the outcome.

Every refusal of a request (a used or expired code, too many requests, invalid details) gets
the same reply from mreader.org, which the page shows as it is. Until the site is approved, students see the books but no quiz button.
mreader.org can revoke a site's access at any time; the page then shows the reason.

- The connection uses the mreader.org **API v2**: every request is signed with a
  per-site secret (HMAC-SHA256, timestamp and nonce). The secret can be rotated from
  the connection page.
- **No student names, usernames, email addresses or Moodle user ids are ever sent.**
  Each student is known to mreader.org only by a random 8-character code and a random
  display name. With these it receives, for each student who takes a quiz, the language they
  use Moodle in, the books they take quizzes on, a reference for each attempt, their answers,
  the time they took, their score, and their answers to the short survey about the book.
- The score is fetched by this site directly from mreader.org with its own credential,
  never taken from the browser, and a task collects any result that was not collected when
  the quiz ended.
- If mod_reader is installed and registered with mreader.org, the request can ask
  mreader.org to link that registration's quiz history to the new connection (proved by
  a signature made with the old key; the key itself is never sent).
- A server whose clock is more than 300 seconds out is refused; the connection page shows
  the difference.
- When testing against a mreader.org instance on a private network address, Moodle's
  *cURL blocked hosts list* (`curlsecurityblockedhosts`) must allow it.

## What it does

- The student activity page shows a reading-progress bar, the student's current
  reading level, a **"books read this term"** cover gallery (covers fetched from
  mreader.org and cached), a reading report of this term's attempts, and a **book
  search** (title, language, publisher, series, genre, reading level; English is
  selected until the student picks another language). Search results appear
  only after a search and each carries a cover thumbnail and a "take the quiz"
  button; a book without a quiz tells the student to see their teacher for credit.
- Each passed book's word count contributes once to the gradebook grade. A book counts once
  for a student on the whole site and for life: a quiz taken in one course (or another edition of
  the same title) is not offered again in any other course, and resetting the course or deleting
  the activity or course does not free it. Which books are "the same" comes from mreader.org's own
  grouping, synced with the book list (from the mreader.org release after v3.8).
- **Site administrators and managers look after the site's catalogue** in Site administration → Plugins →
  Activity modules → Moodle Reader → **Manage books** (not from an activity): filter by several
  publishers, levels and languages at once, plus title, series and status, **sort by any column**,
  and enable or disable single books, the ticked books, or every book matching the filter; a
  disabled book is offered to no student. They can **edit a book's title, publisher, series, reading
  level and words for the site**; the change is kept through every sync, mreader.org's own value is
  shown beside it, and one button takes mreader.org's details again. They **sync** it from mreader.org, in the **languages they choose** (settings:
  "Languages to sync"; books with no language, such as those without a quiz, always come; books in a
  language no longer chosen are removed, or hidden once used). Teachers **message** students, set
  **per-student reading goals** and set **wait times between quizzes** (as mod_reader's quiz
  attempt rates): no more than a number of quizzes within a time, by default and for single reading
  levels, picked by the student's reading level or by the book's level.
- **Reports** (modelled on mod_reader's): the *student summary* (levels, goal, passed,
  failed and cheated counts, average time and score, words this term and in all terms)
  and *student details* (every attempt with its result and running total), both
  downloadable, and quizzes and pass rates *by book*. In separate groups a teacher sees only
  their own groups' students in all three. Every list sorts by its column headings. From the summary a teacher can set current and stop levels and turn promotion
  on or off (when books are restricted by level), set goals, award credit for a book and
  message students; from the details, set attempts to
  passed or failed, mark or unmark them as cheated, delete or restore them. Every change
  regrades the student and is logged.
- **Quizzes in Moodle's own pages**, the only way they are shown: mreader.org chooses the
  questions and marks the answers; Moodle shows one question at a time in its own look, never
  stores the questions, and offers mreader.org's book survey at the end. The countdown runs by
  the clock while a question is on screen (closing or reloading the page does not stop it) and
  pauses only while the next question loads. A quiz still open when the activity closes is
  finished with the answers already given.
- **Safe Exam Browser** for the quizzes: required site-wide by an administrator, or per activity
  by teachers. It works at once with Moodle Reader's recommended settings, no template needed
  (students open them with a "Launch Safe Exam Browser" link). The configuration can also be
  one of the site's SEB templates (the ones quizzes use), be copied from a quiz in the same
  course that has one, or be SEB's own configuration, accepted by its Browser Exam Keys. Only
  the quizzes are locked. Needs core's `quizaccess_seb`.
- **Cheating detection** with a settings page per activity: three markers (same book
  from the same address or network, a quiz finished too quickly, many quizzes in a short
  time), each can be switched off and tuned. Addresses on an allow-list (the site's
  school addresses plus the activity's own) are never compared, for schools whose
  students share one public address. Flags are advisory until a teacher marks an attempt.
- **Appearance** settings let a teacher choose which sections of the activity page
  students see.
- **Reading levels**: when an activity restricts books to the level, students pass a set number of
  books at their level to move up, plus a few above and a few below: at the level just below
  (mod_reader's rule) or at **every level below**, each up to the same number (mreader.org's rule).
  The activity page draws a column per level with a square per book, and tells the student, with
  their old and new level side by side, when they move up.
- Per-user reading levels, a reading goal (default for everyone, overridable per
  student), availability window, and activity completion rules (pass a book /
  read N words).
- Full privacy provider, backup/restore, and events.

Not yet ported from the legacy plugin: student import/export. (Teachers can see a student's reading page without logging in as them.)

## Moving from mod_reader

Site administration → Plugins → Activity modules → Moodle Reader → **Import from
mod_reader** (for site administrators; without mod_reader's data on the site, the page says
there is nothing to import). The workflow is designed to run during a
semester break, while mod_reader stays in use:

1. **Preview** a course: what a sync would create or change, per activity and per kind of
   data. A preview writes nothing.
2. **Sync**: each mod_reader activity gets a **hidden** Moodle Reader copy directly after
   it, with its settings (including group mode, availability and completion), gradebook
   category and pass mark, books, students' attempts, reading levels and goals, and
   optionally the cheating log and teacher messages. Students' mreader.org identities are
   copied unchanged, so their history carries on.
3. **Preview and sync again** as often as you like. Each sync is idempotent: it adds what
   is new in mod_reader, updates what changed, removes what mod_reader no longer has, and
   leaves everything else alone. The preview shows the gradebook totals of the original
   and the copy side by side.
4. **Cut over** (a site administrator confirms it): a final sync runs, then each copy
   becomes visible exactly as its original is, and is no longer synced.

**mod_reader is never changed.** Its tables, activities and settings are only read. The
cutover does not hide or delete the old activities: do that yourself when you are ready.
Nothing is sent to mreader.org during an import.

The same workflow is available from the command line:

```
php mod/moodlereader/cli/import.php --list
php mod/moodlereader/cli/import.php --preview --course=ID
php mod/moodlereader/cli/import.php --sync --course=ID     # or --course=all
php mod/moodlereader/cli/import.php --cutover --course=ID --confirm
```

mod_reader's attempt-rate limits that make students wait, set for the whole activity, are
imported as wait times between quizzes.

Not imported, by design: attempt-rate limits for single groups or of other kinds, per-student
IP locks (not a feature of this plugin) and the local-quiz questions (the local quiz engine was
removed).

## Security

- Every request handler enforces the appropriate capability and, for state changes,
  `sesskey`.
- API v2 requests are signed (HMAC-SHA256 with timestamp and nonce); quiz results are
  fetched server-to-server and checked against the attempt's student and book.
- Book covers are served through the Files API (no direct dataroot access).
- Ships a complete privacy (GDPR) provider and PHPUnit tests, including the shared
  signature test vectors.

## Acknowledgements

This plugin stands on the work of Gordon Bateson, who created the original Reader
module for Moodle ([mod_reader](https://github.com/gbateson/moodle-mod_reader)). Over more
than twelve years, from 2013 to 2025, and more than five hundred commits, he built
it and took care of it, keeping it working through each new Moodle release for the schools
that depended on it. It was his module that brought mReader's extensive reading
quizzes to Moodle sites, and to their teachers and students, around the world.

Much of how this plugin works follows his design: the reading goal, the reading-level
rules and promotion, the progress bar, the cheating checks and the teachers' reports.
The files that adapt his code carry his copyright line, and the importer brings each
site's mod_reader history across so that none of it is lost. Thank you, Gordon.

## Licence

GNU GPL v3 or later.
