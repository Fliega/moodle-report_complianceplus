# Guide

- [First steps](#first-steps)
- [Who sees whom](#who-sees-whom)
- [Reports](#reports)
- [Validity and renewal](#validity-and-renewal)
- [Audit packets](#audit-packets)
- [Alerts and deliveries](#alerts-and-deliveries)
- [Webhooks](#webhooks)
- [Seat time](#seat-time)
- [Web services](#web-services)
- [Further columns from another plugin](#further-columns-from-another-plugin)
- [Questions](#questions)

## First steps

1. Open *Site administration > Reports > CompliancePlus*. In a course it is under *Reports*, in a category in the menu of the
   category.
2. Enter validity periods under *Validity periods*, for example 365 days for a yearly course.
3. Open a ready-made report, such as *Expiring within 90 days*. *Copy* opens it in the builder.
4. Give external or departmental managers their cohorts under *Assigned cohorts*.

Cron has to run. It calculates seat times, makes packets and sends alerts. After the installation, seat times appear with the
first run of the task *Calculate estimated times in courses*, which starts once an hour.

## Who sees whom

A report shows only learners that its reader may see. The same shared report can therefore have 240 rows for one person and 12 for
another.

| Right | Effect |
| --- | --- |
| `report/complianceplus:view` | Open reports in this place |
| `report/complianceplus:viewalllearners` | See all learners of the courses. Without it only members of assigned cohorts are shown. |
| *Assigned cohorts* | Learners of these cohorts are shown in every course where the person has `view` |
| `moodle/site:accessallgroups` | Without it and with separate groups, only learners of the own groups |
| `moodle/course:viewhiddenuserfields`, `moodle/site:viewuseridentity` | Needed for the columns with such data |
| `moodle/grade:viewall`, `moodle/grade:viewhidden` | Needed for grades and hidden grades |
| `moodle/course:viewhiddencourses` | Needed for the learners of hidden courses |
| `moodle/course:update` | Needed for course fields that only teachers may see |

**A manager for one client or department:**

1. Create a role without archetype. Allow `report/complianceplus:view`, and as needed `build`, `exportall` and `schedule`. Do not
   allow `viewalllearners`.
2. Assign the role in the category of the department, or for the site.
3. Put the learners into a cohort, and choose person and cohort under *Assigned cohorts*.

Somebody without an assigned cohort sees no learners.

## Reports

*New report* opens the builder.

1. Choose what one row stands for: a learner, a learner in a course, an activity, a grade item, or a badge or certificate. This
   decides which fields are offered.
2. Drag fields into the columns, or select them. The arrows move a column, also with the keyboard. A column can have a heading of
   its own.
3. Add conditions. All of them must match, or any.
4. The preview shows the first ten rows with real data.
5. *Share with everybody who can open reports here* shares columns and conditions, never the data that you see.

A report belongs to the place where it was made. A report of the site can be opened in each course and shows only that course there.

*Download* offers the formats that are switched on in Moodle. Beyond the limit in the settings (5,000 rows), the file is made in the
background and appears under *Audit packets > My files*.

Certificates are found if `mod_customcert` or `tool_certificate` is installed. Expiry dates come from `tool_certificate` and badges.

## Validity and renewal

*Validity periods* sets how many days a completion counts. Empty means the default of the site, 0 means no expiry. From this come the
columns *Expires on*, *Days until expiration*, *Overdue* and *Renewal window* (30, 60 or 90 days).

Moodle keeps one completion for each learner and course. When a learner takes the course again, reset the completion, or use a new
course, so that the new date counts.

## Audit packets

A packet is a ZIP file for an auditor or an accreditation body. It has

- `packet-01.pdf` and further ones with a section for each learner and course: identity and profile fields, enrolment, completion,
  scores, attempts, estimated seat time and expiry
- `learners.csv`, `activities.csv`, `grading.csv` and `credentials.csv` with the same data for a spreadsheet
- `manifest.json` with the SHA-256 checksum of each file and a signature of your site

Order it under *Audit packets* for a course, a category or the site, for a period and a cohort if needed. You get a message when it is
ready. Only you can download it, and it is deleted after 30 days. The checksums stay.

**Checking:** *Check an audit packet* is open to everybody with an account. It says whether a packet, or a single file from it, is what
the site has made, and names changed files. The uploaded file is not stored.

The signature uses a secret key of your site. It proves to somebody who asks your site that nothing was changed. It is not a
qualified electronic signature, and it cannot be checked without your site. Whether a packet meets the rules of a certain board is
for you to decide.

## Alerts and deliveries

| Tell when | Meaning |
| --- | --- |
| Learner is inactive | No visit to a course for the given number of days |
| Course is not completed after enrolment | Enrolled for the given number of days without completion |
| Submission waits for a grade | Assignment handed in, no grade for the given number of days |
| Completion or certificate expires | Within the given number of days |
| Completion rate of a course is reached | Share of the learners in percent |

Each finding is reported once to each recipient. Recipients get only learners they may see. A delivery sends a report on fixed days
as a file, made separately for each recipient.

An alert or delivery runs with the rights of the person who saved it last. If this person loses the right, it is switched off. The page
shows the result of the last run.

## Webhooks

Webhooks are off until an administrator enters hosts under *Allowed hosts for webhooks*. They go only to these hosts and only over
HTTPS with a valid certificate. Redirections are not followed. The restrictions for addresses and ports in the security settings of
Moodle apply too.

When a webhook address is saved, a signing secret is shown once. *Test webhook* sends a message of the type `test`.

```http
POST /in HTTP/1.1
Content-Type: application/json
X-CompliancePlus-Delivery: c3a987f9-2d9f-4947-95bc-a9346b261a09
X-CompliancePlus-Signature: t=1798704586,v1=5f1c...
```

```json
{
  "id": "c3a987f9-2d9f-4947-95bc-a9346b261a09",
  "type": "threshold.triggered",
  "time": "2026-12-31T08:09:46Z",
  "site": "https://moodle.example.com",
  "schedule": {"id": 6, "name": "Renewals"},
  "context": {"id": 1, "level": 10, "instanceid": 0},
  "data": {
    "rule": {"kind": "expiry", "limit": 30},
    "part": 1,
    "parts": 1,
    "total": 158,
    "findings": [{"id": "dff2c16f623f9d15e9b3f68e89aae39cc033bbd9", "userid": 83, "courseid": 6}]
  }
}
```

- `rule.kind` is `inactive`, `notcompleted`, `grading`, `expiry` or `completionrate`.
- More than 500 findings are sent in parts.
- Names and dates are sent only if *Send names and values to the webhook* is chosen. They are then in `values` of each finding.
- `report.delivered` tells that a delivery was sent, with `reportid` and `recipients`, without the report itself.

**Checking the signature:** calculate the HMAC-SHA256 of `<t>.<body>` with the secret, and compare it with `v1`. Refuse messages whose
time is more than five minutes away from yours.

```php
preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $_SERVER['HTTP_X_COMPLIANCEPLUS_SIGNATURE'] ?? '', $match) || exit;
$body = file_get_contents('php://input');
$valid = hash_equals(hash_hmac('sha256', "$match[1].$body", $secret), $match[2]) && abs(time() - (int) $match[1]) < 300;
```

Answer with a status from 200 to 299 within 15 seconds. Otherwise the message is sent again after 10, 20 and 40 minutes. A repeated
message can contain findings you already have: `id` of a finding stays the same, so use it to recognise them.

## Seat time

Moodle does not measure how long somebody learns. The plugin estimates it from the log: pauses between two actions of a learner in a
course are added up, as long as they are not longer than the session timeout (30 minutes). The time after the last action of a session
is unknown and is not counted. Reading without a click for longer than the timeout is not counted either.

The estimate is a careful minimum. State the timeout when you pass the numbers on; packets do so on the first page. After a change
of the timeout, run

```bash
php report/complianceplus/cli/rebuild_usage.php --confirm
```

Days whose log entries Moodle has already deleted cannot be calculated again.

## Web services

All functions check the same rights as the pages. Create a service with the functions you need under *Site administration > Server >
Web services > External services*.

| Function | Purpose |
| --- | --- |
| `report_complianceplus_get_overview` | Figures of the start page |
| `report_complianceplus_list_reports` | Saved and ready-made reports |
| `report_complianceplus_get_report_data` | Rows of a report, up to 500 for each page |
| `report_complianceplus_list_fields` | Fields for the builder |
| `report_complianceplus_preview_report` | First rows of a definition |
| `report_complianceplus_save_report`, `report_complianceplus_delete_report` | Change reports |
| `report_complianceplus_request_packet` | Order an audit packet |
| `report_complianceplus_get_packet` | State, checksum and address of the packet |

## Further columns from another plugin

A plugin can add columns through the hook `\report_complianceplus\hook\collect_fields`. The column brings its own SQL expression, so
the plugin is responsible for showing only what the reader may see. See the comments in `classes/hook/collect_fields.php` and
`classes/local/field.php`.

## Questions

**A manager sees no learners.** The person has `view`, but neither `viewalllearners` nor an assigned cohort.

**Seat times are empty.** Look at the bottom of the start page. If it says that times were not calculated yet, cron does not run, or
the standard log is switched off.

**A learner is missing.** Suspended enrolments need `moodle/course:viewsuspendedusers`. With separate groups, the reader has to be in
a group with the learner. Learners of a hidden course are shown only to people who may see hidden courses.

**A webhook fails with HTTP 0.** The host cannot be reached, its certificate is not valid, or the security settings of Moodle block
the address or port.
