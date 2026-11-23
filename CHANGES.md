# Changelog — mod_moodlereader

## [0.1.6] - 2026-11-23

- The mreader.org connection request has an optional **Invitation code** field. mreader.org now checks
  each request automatically before a person reviews it, which needs the Moodle site to be reachable from
  the internet over https; a site that is not (an intranet Moodle, for example) asks mreader.org for an
  invitation code and enters it here.
- If mreader.org could not verify the site and did not keep the request, the connection page now says so
  and explains what to check before sending a new request.
- When mreader.org does not accept a request, the page shows mreader.org's own message.
- README: no longer lists view-as-student as missing; teachers already see a student's reading page.
