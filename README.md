# CompliancePlus for Moodle

Reports on training without SQL. Build reports by dragging fields into place, see whose completion expires, order signed audit packets
as PDF and CSV, and get a message before something is late.

[![CI](https://github.com/Fliega/moodle-report_complianceplus/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-report_complianceplus/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-report_complianceplus?include_prereleases&label=release)](https://github.com/Fliega/moodle-report_complianceplus/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Guide](docs/GUIDE.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Start page with overdue and expiring completions and the ready-made reports](docs/screenshots/start.png)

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

## Screenshots

| Builder | Audit list |
| --- | --- |
| ![Report builder with fields on the left and chosen columns](docs/screenshots/builder.png) | ![Table with licence number, course, grade and seat time](docs/screenshots/audit-list.png) |

| Audit packets | Page of a packet |
| --- | --- |
| ![Form for a packet and finished packets with checksums](docs/screenshots/packets.png) | ![PDF page with the courses and activities of a learner](docs/screenshots/packet-pdf.png) |

| Alerts | Phone, dark mode |
| --- | --- |
| ![Alerts with their last result](docs/screenshots/alerts.png) | <img src="docs/screenshots/phone.png" alt="Start page on a phone in dark mode" width="270"> |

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

## Quality

Figures of version 1.0.0.

| What | How much |
| --- | --- |
| Unit tests | 69 tests with 3,517 checks, on Moodle 5.3 with PostgreSQL, MariaDB and MySQL, and on Moodle 4.5 with PostgreSQL |
| Browser tests | 12 scenarios with 191 steps, in Chrome on Moodle 4.5 and 5.3 and in Firefox on 5.3, with accessibility checks (axe) |
| Trial with a hospital | 240 learners, 12 courses, 1,680 enrolments, 40,824 log entries, seven people with different rights |
| Audit packet of the whole site | 1,680 learners in courses, nine PDF files, made in 9 seconds with 77 MB of memory |
| Changed packet | One changed character in a CSV file was found, and the file was named |
| Webhooks | HTTPS server that accepts, answers with 500, redirects, never answers, or has a certificate that is not trusted |
| Hostile names | HTML in names of people, courses, cohorts and reports: shown as text on all pages, in messages and in files |
| Appearance | All pages from 390 to 1920 pixels wide, light and dark mode, and right to left |

Not tested: sites with more than 240 learners, `mod_customcert` and `tool_certificate`, Safari, and screen readers with
real users. The figures do not replace a trial on your own site. How to repeat the tests is described in the
[test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-report_complianceplus/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to the install path above.
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Reports > CompliancePlus*. The [guide](docs/GUIDE.md#first-steps) has the first steps.

Cron has to run, and course completion has to be set up in the courses. Seat times need the standard log of Moodle.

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

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Connection to another system, or an export schema of your board:
  [custom integration](https://github.com/Fliega/moodle-report_complianceplus/issues/new?template=custom_integration.yml)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3](LICENSE) or later. Use at your
own risk.
