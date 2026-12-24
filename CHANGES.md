# Changelog — mod_moodlereader

## [0.1.7] - 2026-12-24

- **Messages:** a teacher must now choose who gets a message. "Everyone" was chosen from the start, so a message meant
  for one student could go to the whole class. The menu can be searched by name and lists every student; it stopped at
  250 before.
- **Report by book in separate groups:** it counted students outside the teacher's groups. It now counts only the
  students the teacher can see, and has the group menu.
- **Privacy text corrected.** The connection page, the README and the privacy registry now list everything
  mreader.org receives about a student: also the session language, a reference for each attempt, the answers, the time
  taken and the survey answers. What is sent has not changed.
- **Sortable lists.** Click a heading to sort a student's reading records, messages, flagged attempts, the report by
  book, reading goals, the course's list of activities and the book search results.
- The connection request form lists every site detail it sends.
- Clearer wording for the Safe Exam Browser settings (the settings themselves are unchanged), and two help texts no
  longer point to pages that do not exist.

## [0.1.6] - 2026-11-23

- The mreader.org connection request has an optional **Invitation code** field. mreader.org now checks
  each request automatically before a person reviews it, which needs the Moodle site to be reachable from
  the internet over https; a site that is not (an intranet Moodle, for example) asks mreader.org for an
  invitation code and enters it here.
- If mreader.org could not verify the site and did not keep the request, the connection page now says so
  and explains what to check before sending a new request.
- When mreader.org does not accept a request, the page shows mreader.org's own message.
- README: no longer lists view-as-student as missing; teachers already see a student's reading page.
