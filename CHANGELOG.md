# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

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
