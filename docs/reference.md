# CompliancePlus: reference

## Features

### Reports

- **Builder:** drag fields into columns and conditions, with a preview of real data. One row can be a learner, a learner in a course,
  an activity, a grade item, or a badge or certificate.
- **Fields:** profile and custom profile fields, course and category, enrolment, completion, grades, credentials, visits and
  estimated seat time
- **Ready-made reports:** course completion, expiring within 90 days, overdue, inactive learners, waiting for a grade, audit list,
  activities, gradebook, badges and certificates
- **Three places:** the whole site, a category or a course. A shared report shows each reader only the learners that person may see.
- **Export** as CSV, Excel, ODS, PDF, HTML and JSON

### Recertification

- A validity period for each course
- Columns for expiry date, days until expiration, overdue status and renewal within 30, 60 or 90 days

### Audit packets

- PDF and CSV files with identity, enrolment, completion, scores, attempts, seat time and grading times
- Checksums and a signature of your site, and a page that tells whether a file was changed

### Alerts, deliveries and webhooks

- Alerts for inactivity, late grading, missing completion, expiry and completion rate. Each finding is reported once.
- Scheduled deliveries, with a separate file for each recipient
- Signed JSON messages to other systems

### Client and department managers

- Give a person cohorts, and that person reports on their members only, in all courses

## Compatibility

| | |
| --- | --- |
| Component | `report_complianceplus` |
| Install path | `report/complianceplus` (`public/report/complianceplus` in Moodle 5.1 and later) |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Works with, optional | `mod_customcert`, `tool_certificate`, `tool_certledger` |
| Release | 1.0.0 (stable) |

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Session timeout in minutes | 30 | Longest pause that counts as learning time |
| Days of the log to read at the first run | 730 | How far back seat times go |
| Default validity in days | 0 (no expiry) | For courses without a period of their own |
| Grading is late after days | 7 | Start page and the report *Waiting for a grade* |
| Rows for a direct download | 5,000 | Larger exports are made in the background |
| Days until files are deleted | 30 | Packets, exports and deliveries |
| Days until entries in the audit trail are deleted | 2,555 | About seven years |
| Allowed hosts for webhooks | None | Webhooks are off without an entry |
| Show links to the project | On | A line below packets, alerts and settings |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `report/complianceplus:view` | Teachers, manager | Open reports |
| `report/complianceplus:viewalllearners` | Teachers, manager | See all learners of the courses, not only assigned cohorts |
| `report/complianceplus:build` | Editing teacher, manager | Create and share reports |
| `report/complianceplus:exportall` | Editing teacher, manager | Download reports and order audit packets |
| `report/complianceplus:schedule` | Manager | Alerts, deliveries and webhooks |
| `report/complianceplus:configure` | Manager | Validity periods, reports of others, assigned cohorts, audit trail |

## Security and privacy

- Rights are part of each database query. Separate groups, suspended enrolments, hidden courses and activities, hidden grades, blind
  marking and hidden identity fields are respected in tables, exports, packets, alerts and web services.
- Files belong to the person who ordered them. A recipient of a delivery gets a file of their own.
- Exports, packets, deliveries and downloads are recorded in the audit trail.
- Webhooks go only to allowed hosts over HTTPS, and hold only ids unless names are switched on for a webhook.
- The secret of a webhook is stored encrypted and shown once.
- The Privacy API covers export and deletion. After a deletion the audit trail stays, without the name.
- Seat time and activity are personal data. Tell learners that such reports are made.

## Backup and restore

A course backup holds the validity period and the shared reports of the course, except reports for one cohort. Alerts, deliveries,
packets and the audit trail are not part of it.

## Accessibility

The plugin is developed against WCAG 2.2 AA. Everything that can be dragged can also be done with buttons and the keyboard. Automated
checks with axe cover the main pages. They do not replace a review by people who use assistive technology.

## Known limitations

- Seat time is an estimate from the log and rather too low than too high.
- Moodle keeps one completion for each learner and course, so earlier rounds of a yearly course are not listed.
- The signature of a packet can only be checked on the site that made it. It is not a qualified electronic signature.
- Grading times are known for assignments.
- `mod_customcert` stores no expiry date, so its certificates have none in reports.
