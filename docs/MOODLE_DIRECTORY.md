# Listing for the Moodle Marketplace

## Name

CompliancePlus: training reports and audit packets

## Short summary

Compliance reports without SQL: drag-and-drop report builder, recertification and expiry tracking, seat time, audit packets as PDF and CSV, alerts, scheduled reports and webhooks. For Moodle 4.5 to 5.3.

## Description

CompliancePlus answers the questions that come before every audit: who has completed the mandatory training, whose certificate runs out next month, how long did people learn, and can we prove it? Reports are put together by dragging fields, without SQL and without a spreadsheet beside Moodle.

It is made for hospitals, universities, training providers and companies that report on mandatory training, continuing education or accreditation. It works for the whole site, for a category or for a single course.

### Report builder

- Drag fields into columns and conditions, and see a preview with real data.
- Combine profile fields such as licence number or department with courses, enrolments, completion, grades, badges, certificates, visits and seat time.
- Start from nine ready-made reports, among them expiring within 90 days, overdue, inactive learners and waiting for a grade.
- Export as CSV, Excel, ODS, PDF, HTML or JSON.

### Recertification and expiry

- Set for each course how long a completion is valid.
- See days until expiration, overdue learners and renewals within 30, 60 or 90 days.

### Audit packets

- Order a ZIP file with PDF and CSV documents for a course, a category or the site.
- It holds identity and licence fields, enrolment and completion dates, scores, attempts, estimated seat time and grading times.
- Checksums and a signature of your site show later whether a file was changed.

### Alerts, scheduled reports and webhooks

- Get a message when learners are inactive, grading is late, a course is not completed, or a completion or certificate runs out.
- Send reports on fixed days. Each recipient gets only the learners that person may see.
- Send signed JSON messages to a CRM, HR system or automation tool.

### Department and client managers

Assign cohorts to a person, and that person reports on their members only. This suits department heads, coordinators and contacts at client companies.

### Roles and rights

Teachers can open reports of their courses. Editing teachers can also build, export and order packets. Managers set up alerts, validity periods and assigned cohorts. Learners have no access, except to the page that checks a packet. Separate groups, hidden grades, hidden activities and blind marking are respected.

### Outside services

None is needed. Webhooks are off until an administrator allows a host, and go only to allowed hosts over HTTPS.

### Privacy

The plugin stores estimated learning time by person, course and day, the reports, alerts and packets of staff, and an audit trail of exports. The Privacy API covers export and deletion. Files are deleted after 30 days. Webhooks hold only ids of learners and courses unless names are switched on. Tell learners that their activity is evaluated.

### Setting up

1. Install the plugin and make sure that cron runs and course completion is set up.
2. Open Site administration > Reports > CompliancePlus and enter validity periods.
3. Open a ready-made report, or copy it and adapt it.

### Limits

- Seat time is an estimate from the Moodle log, not a measurement.
- Moodle keeps one completion for each learner and course. Earlier rounds are not listed.
- The signature of a packet is checked on your site. It is not a qualified electronic signature. Whether a packet meets the rules of your board is for you to decide.

### Tests

Version 1.0.0 was checked with 69 unit tests on Moodle 4.5 and 5.3 (PostgreSQL, MariaDB and MySQL), 12 browser scenarios with accessibility checks, and a trial with 240 learners in 12 courses. These figures do not replace a trial on your own site.

## Tags

compliance, reporting, report builder, recertification, audit, course completion, seat time, continuing education

## Links

- Source code: https://fliega.github.io/#plugin=moodle-report_complianceplus
- Documentation: https://github.com/Fliega/moodle-report_complianceplus#readme
- Issue tracker: https://github.com/Fliega/moodle-report_complianceplus/issues
