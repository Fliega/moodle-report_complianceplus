# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [1.0.2] - 2027-01-01

### Fixed

- A login that ended while somebody built a report opened the sign-in page, and the report was lost. The page now stays, says what has
  happened, and saves after a new login in another tab.
- A server that did not answer left the report builder, the start page and the list of files busy for ever.
- A second click on *Remove* in the report builder took away the next column or condition as well, two clicks on *Save* could make two reports,
  and two quick changes of the kind of rows could show the wrong fields.
- The page with the audit packets loaded again when a file was ready, also when somebody had just typed the title of the next one.
- Reports, packets and alerts named learners of hidden courses to people who may not see hidden courses.
- Course fields that only teachers may see were offered to everybody with reports.
- Rows and totals of grades that were hidden until a certain day stayed missing after that day.
- "After" a day left out or added an hour when the clocks changed, and could be a day off for people in another time zone.
- After a run that broke off, alerts and deliveries counted findings as sent that nobody had received.
- A pause that two people pressed at the same time switched the alert on again.
- Two people with the page of the validity periods open undid each other's changes.
- Deliveries that wait for cron counted against the limit of files a person may order.
- Names of reports, alerts, packets and courses were cut at a "<", as in "Risk p<0.05", also after a restore. The question before deleting shows them
  as they were typed.
- After a new login the form for a new delivery turned into the one for an alert.
- Failed deliveries showed technical messages. The details are in the log of the tasks.
- Deleting something a second time ended in an error page.
- "1 completions" and similar texts on the start page.

## [1.0.1] - 2026-12-31

### Fixed

- Percentage and maximum of a course or category total count against the work that was marked, as in the gradebook. The percentage was too low
  while work was still ungraded.
- "1 rows" above a report with one line reads "Rows: 1".

## [1.0.0] - 2026-12-31

First release.

### Added

- Report builder with drag and drop: profile, course, category, enrolment, completion, grades, badges, certificates, activity
- Nine ready-made reports, among them expiring and overdue completion, late grading and an audit list
- Start page with the figures that need attention
- Reports for the site, a category or a course, limited to the learners a person may see, also by assigned cohort
- Export as CSV, Excel, ODS, PDF, HTML and JSON; large exports are made in the background
- Audit packets: PDF and CSV files with identity, enrolment, completion, scores, attempts, seat time and grading times, with
  checksums and a signature, and a page that checks them
- Validity periods by course, with days until expiration, overdue status and 30/60/90-day windows
- Alerts for inactivity, late grading, missing completion, expiry and completion rate; scheduled deliveries
- Webhooks as signed JSON over HTTPS, only to hosts that an administrator allows
- Audit trail of exports, packets, deliveries, alerts and downloads
- Nine web services, a hook for further columns, backup and restore, privacy support

[1.0.0]: https://github.com/Fliega/moodle-report_complianceplus/releases/tag/v1.0.0
