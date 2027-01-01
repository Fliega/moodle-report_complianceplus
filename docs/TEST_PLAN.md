# Test plan

How to repeat the tests of CompliancePlus, take over testing, or find the cause of a fault.

| Tester | Date | Plugin version | Moodle, PHP, database | Browser and device | Site |
| --- | --- | --- | --- | --- | --- |
| | | | | | |

Boxes in the repository stay empty. Copy the file and tick your own copy.

- [Setup](#setup)
- [Test data](#test-data)
- [Automatic tests](#automatic-tests)
- [Smoke test](#smoke-test)
- [Cases](#cases)
- [Trial with the hospital](#trial-with-the-hospital)
- [Figures](#figures)
- [Finding the cause of a fault](#finding-the-cause-of-a-fault)

## Setup

- Moodle 4.5 (lowest version) and 5.3 (highest version) with PHP 8.3, PostgreSQL 17; unit tests also on MariaDB and MySQL 8.4.
- Chrome and Firefox. Two windows with different users, a private window helps.
- Cron every minute, developer debugging on, standard log on.
- For webhooks: an HTTPS server with a valid certificate that can answer with a status of your choice.

## Test data

On an empty test site, never on one with real people:

```bash
php report/complianceplus/tests/manual/demo.php --password='<password of the test users>'
php report/complianceplus/cli/rebuild_usage.php --confirm
php admin/cli/scheduled_task.php --execute='\report_complianceplus\task\aggregate_usage_task'
```

| Who or what | Details |
| --- | --- |
| Mara Lindqvist (`teacher1`) | Editing teacher in *Infection control & hand hygiene*, *Fire safety* and *Basic life support* |
| Theo Okafor (`tutor1`) | Non-editing teacher in *Infection control & hand hygiene* (separate groups), group *Morning shift* |
| Dana Whitfield (`client1`) | Role *Client manager* without `viewalllearners`, cohort *North Clinic* |
| Ola Empty (`nobody1`) | Same role, no cohort |
| Ruth Castellanos (`manager1`) | Manager of the site |
| `learner1` to `learner240` | 80 in each of the cohorts *Lakeside Hospital*, *North Clinic* and *Harbour Care*, with licence numbers |
| Courses | 12 in two categories, 140 learners each, assignment *Case report* and quiz *Final test*. *Pain management* is hidden. |
| Names that cause trouble | *Safe medication <2 mg doses*, *Infection control & hand hygiene*, surnames `p<0.05`, `O'Neil & Sons` and 小龍 |

## Automatic tests

From the root of Moodle, with [PHPUnit](https://moodledev.io/general/development/tools/phpunit) and
[Behat](https://moodledev.io/general/development/tools/behat) set up:

```bash
vendor/bin/phpunit --testsuite report_complianceplus_testsuite
vendor/bin/phpunit --filter query_test report/complianceplus/tests/local/query_test.php
php admin/tool/behat/cli/run.php --tags=@report_complianceplus
```

The scripts of the pages are tested without Moodle, with Node.js 22.15 or later, in the folder of the plugin:

```bash
node --test 'tests/js/*.test.mjs'
node --test --test-name-pattern='login ends' tests/js/builder.test.mjs
```

| Tests | What they cover |
| --- | --- |
| `tests/local/query_test.php` | Who sees whom, hidden courses and grades, conditions, days and time zones, pages of long lists |
| `tests/local/schedule_test.php` | Alerts and deliveries: what is sent to whom, once, also after a run that broke off |
| `tests/local/packet_test.php`, `tests/local/definition_test.php` | Packets, signatures, exports and formulas in cells |
| `tests/external/external_test.php` | Web services: ids of others, typed texts |
| `tests/backup_test.php`, `tests/privacy/provider_test.php`, `tests/plugin_test.php` | Backup and restore, privacy, validity, cohorts of a person |
| `tests/js/builder.test.mjs`, `tests/js/pages.test.mjs` | Report builder, start page and list of files, with a server that refuses, hangs or has ended the login |
| `tests/behat/*.feature` | The pages in Chrome, by role, with two windows and after an ended login |

A pass ends with `OK (... tests, ... assertions)` and with all scenarios passed; a run with skipped tests is not a pass. Static
checks run with [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/), see `.github/workflows/ci.yml`.

Cases marked **(auto)** have an automatic test for the main path. Try them by hand too before a release.

## Smoke test

About 15 minutes.

- [ ] Ruth opens *Site administration > Reports > CompliancePlus*. The figures appear, and *Look at this first* names something.
- [ ] *Overdue* opens a list with days overdue.
- [ ] *New report*: drag *City* into the columns, save. The report opens with a column *City*.
- [ ] Download it as Excel and as PDF. 小龍 is readable in both.
- [ ] Order an audit packet. After cron it is *Ready*, and a message has arrived.
- [ ] *Check an audit packet* says *Unchanged* for it.
- [ ] Set the validity of *Ethics in nursing* to 365. Its learners get an expiry date.
- [ ] Create an alert for inactive learners with yourself as recipient. After cron a message arrives.
- [ ] Mara opens the course report: tabs for reports, packets and support only.
- [ ] Dana sees 80 learners, all of *North Clinic*. Ola sees none and is told why.
- [ ] A learner who opens `/report/complianceplus/index.php` is refused.

## Cases

### Reports

- [ ] **TP-01 (auto)** Drag a field into the columns, sort the columns by dragging, and do the same with the keyboard. The preview
  follows each time.
- [ ] **TP-02 (auto)** Save without a name, and with a condition without a value. The page says what is missing and keeps the entries.
- [ ] **TP-03 (auto)** Choose another kind of row with columns chosen. Columns that do not exist there disappear.
- [ ] **TP-04 (auto)** Interrupt the network in the builder and press *Save report*. An error appears. With the network back, saving works.
- [ ] **TP-05** Condition on each type of field: text, number, date, choice, cohort. Compare the number of rows with the participants page.
- [ ] **TP-06 (auto)** All formats of *Download*. A name or an own heading that starts with `=` must not run as a formula in Excel, and
  an own heading with an image tag must not become a picture in the HTML file.
- [ ] **TP-07 (auto)** Set *Rows for a direct download* to 10 and download again. The file appears under *My files*.
- [ ] **TP-08 (auto)** Mara shares a report in *Fire safety*. Others with access to the course see it, but cannot change it.
- [ ] **TP-09 (auto)** Delete a report that a delivery uses. The delivery is gone too.
- [ ] **TP-10** Delete a custom profile field that a report uses. The report opens and says that a field is missing.
- [ ] **TP-11 (auto)** Course names with `&`, `<` and an image tag with `onerror`. They are shown as typed, everywhere.
- [ ] **TP-12 (auto)** Mara builds the report *Nurses with p<0.05 & more* and logs out in a second window. *Save report* in the first
  one: the page stays and says that the login has ended. She logs in in the second window and saves again. The report is there, once.
- [ ] **TP-13 (auto)** Click *Remove* of a column twice, very quickly. Only this column goes. The same with a condition, and with two
  different conditions one after the other.
- [ ] **TP-14 (auto)** Stop the network after the click on *Save report*, wait two minutes. The button can be used again, and the text says that
  it is not known whether the report was saved.
- [ ] **TP-16 (auto)** Condition *Enrolled on, after* the last Saturday of March, as a person in Zurich and as one in Auckland. Somebody who was
  enrolled on Sunday at 00:30 of their own time is in the list, somebody enrolled on Saturday at 23:30 is not.
- [ ] **TP-93** Course with two tasks of 20 points, one marked with 15: the total shows 75 % and a maximum of 20, like the gradebook. *Automatic: test_total_with_missing_marks*

### Rights

- [ ] **TP-20 (auto)** Theo sees *Morning shift* only: table, figures, export and audit packet.
- [ ] **TP-21 (auto)** Take Theo out of the group. The report is empty.
- [ ] **TP-22 (auto)** Dana sees the cohort in all courses, also in the hidden course only if the role allows hidden courses.
- [ ] **TP-23 (auto)** Hide a grade, and open the gradebook report as a person without `moodle/grade:viewhidden`. The grade is empty.
- [ ] **TP-24 (auto)** Assignment with blind marking: submission and grading times of learners are not shown before identities are revealed.
- [ ] **TP-25 (auto)** Remove `moodle/site:viewuseridentity`. Email and ID number are no longer offered, and are empty in old reports.
- [ ] **TP-26** Call each address of a manager as Mara, Theo, Dana and a learner. Refused pages say so and show no data.
- [ ] **TP-27 (auto)** Copy the download address of a packet to another manager. The file is not found.
- [ ] **TP-28 (auto)** Take the right `exportall` away between order and cron. The packet fails with the reason.

- [ ] **TP-29 (auto)** Hide the course *Fire safety*. Dana, whose role does not allow hidden courses, finds its learners neither in reports nor
  in packets and alerts. With the right for hidden courses they are back.
- [ ] **TP-30 (auto)** A course field that only teachers may see: Mara can use it as a column, Theo is not offered it, and a shared report with
  that column is empty there for him.
- [ ] **TP-31 (auto)** Hide a grade until tomorrow. It is empty today and shown the day after.
- [ ] **TP-32 (auto)** As a learner, and as somebody who is not in the course, open the addresses of the tabs of a course and of the site. No page
  opens.

### Validity, packets and seat time

- [ ] **TP-39** Issue a certificate with `mod_customcert`, `tool_certificate` or `tool_certledger`. It is in the report *Badges and
  certificates*, with expiry if the plugin knows one. A revoked one of `tool_certledger` is not.
- [ ] **TP-40 (auto)** Validity empty, 0, 365, 4000 and `abc`. The last two are refused, the others give the right dates.
- [ ] **TP-41 (auto)** Completion 366 days ago with 365 days of validity is overdue. Completion 336 days ago is due within 30 days.
- [ ] **TP-42 (auto)** Packet for a period: completions on the first and last day are included.
- [ ] **TP-43 (auto)** Change one character in `learners.csv` and upload the ZIP file. *Changed*, with the name of the file.
- [ ] **TP-44 (auto)** Upload a file that has nothing to do with the plugin. *Not recognised*.
- [ ] **TP-45 (auto)** Order six packets before cron runs. The sixth is refused.
- [ ] **TP-46 (auto)** Two actions 29 minutes apart count, two actions 31 minutes apart do not (timeout of 30 minutes).
- [ ] **TP-47** Change the timeout and run `rebuild_usage.php --confirm`. The times change, and are not doubled.
- [ ] **TP-48** Switch the standard log off. The start page and the seat times stay usable.

- [ ] **TP-49 (auto)** Ruth has *Validity* open in two windows, sets *Pain management* to 730 in one and *Fire safety* to 365 in the
  other. Both are kept.
- [ ] **TP-50 (auto)** Order a packet and type the title of the next one while cron runs. The title stays, and the first packet says that it is
  finished.
- [ ] **TP-51 (auto)** Order a packet named `State board <2027> & more` for *Safe medication <2 mg doses*. Both names are complete in the list, in the
  message and on the cover.

### Alerts, deliveries and webhooks

- [ ] **TP-60 (auto)** An alert runs twice. The second message holds new findings only, or is not sent.
- [ ] **TP-61 (auto)** Dana and Ruth are recipients of the same alert. Dana's message names learners of *North Clinic* only.
- [ ] **TP-62 (auto)** Suspend the person who saved the alert. It is switched off and says why.
- [ ] **TP-63 (auto)** Own times such as `0 6 * * 1`, and nonsense such as `99 * * * *`. The second is refused.
- [ ] **TP-64 (auto)** Webhook to a host that is not allowed, and to `http://`. Both are refused.
- [ ] **TP-65** Server answers 200. The signature matches the calculation in the guide.
- [ ] **TP-66** Server answers 500, redirects to another address, or does not answer. The run is marked as failed and tried again.
- [ ] **TP-67** Certificate that is not trusted, or for another host. Nothing is sent.
- [ ] **TP-68 (auto)** Change the address of a webhook. A new secret is shown once.
- [ ] **TP-69** *Test webhook* sends the type `test`.

- [ ] **TP-70 (auto)** Stop cron with `kill -9` while it makes a delivery. The next run sends it, and nobody gets it twice.
- [ ] **TP-71 (auto)** Pause the same alert in two windows. It stays paused. Delete it in both: the second time nothing bad happens.
- [ ] **TP-72 (auto)** Alert for missing completion: a learner completes the course between two runs. The next message does not name them.
- [ ] **TP-73 (auto)** Open the form for a new delivery, wait until the login has ended, press *Save changes* and log in. It is still the form for a
  delivery, for the same course.

### Data and administration

- [ ] **TP-80 (auto)** Back up *Fire safety* and restore it as a new course. Validity and shared reports are there, once.
- [ ] **TP-81 (auto)** Restore on another site. Reports with conditions on custom profile fields are left out.
- [ ] **TP-82 (auto)** Export and delete the data of a learner and of Mara under *Privacy and policies*.
- [ ] **TP-83 (auto)** Delete a course, a category, a cohort and a user. No rows of them stay behind.
- [ ] **TP-84** Audit trail: each export, packet, download, delivery, alert and webhook has an entry.
- [ ] **TP-85** Uninstall. All tables and files are gone.

### Appearance

- [ ] **TP-90** Each page at 390, 768, 1366 and 1920 pixels. The page itself never scrolls to the side, only tables do.
- [ ] **TP-91** Dark mode in Moodle 5.3, and a language that is written from right to left.
- [ ] **TP-92** Builder, alerts and packets with the keyboard only.

## Trial with the hospital

The trial shows that the plugin works with the data of a whole organisation. Create the test data above.

1. As each of the seven people, open every tab for the site, a category and a course. Note refused pages and numbers of rows.
2. Ruth creates four alerts (14 days inactive, 7 days without grade, 30 days before expiry, completion rate of 80 percent) and a delivery,
   with Ruth, Dana and Ola as recipients, and one webhook. Run the tasks twice.
3. Order a packet for the whole site, check it, change one of its files, and check it again.
4. Rename a course, a cohort, a learner and a report to `Name <img src=x onerror=alert(1)>` and repeat step 1.
5. Cause the failures of TP-04, TP-66 and TP-67.

**Pass:** no PHP message and no error in the browser console, no learner is shown to somebody who may not see them, each finding
arrives once, the packet of the whole site is ready within a minute, and pages open within two seconds.

## Figures

Version 1.0.0, December 2026, Moodle 5.3 with PostgreSQL in a container on a laptop.

| What | Figure |
| --- | --- |
| Pages with 1,680 enrolments | 0.3 to 1.5 seconds |
| Seat times from 40,824 log entries | Less than a second for the hourly run |
| Packet with 1,680 learners in courses | 9.1 seconds, 77 MB of memory, nine PDF files |
| Alert *inactive*, 14 days | 995 findings sent to three recipients (428, 139 and 428) |

## Finding the cause of a fault

- *Alerts and deliveries* shows the last result. *Audit trail* shows each message with its HTTP status.
- *Site administration > Server > Tasks > Task logs*: tasks of `report_complianceplus` write what went wrong.
- Packets that stay on *Waiting*: ad hoc tasks do not run.
- A learner is missing: compare the rights with the table *Who sees whom* in the [guide](GUIDE.md#who-sees-whom).
- Tables: `report_complianceplus_sched` (`laststatus`, `failures`, `nextrun`), `report_complianceplus_packets` (`status`, `error`),
  `report_complianceplus_usage` (seat time by day), `report_complianceplus_hits` (findings already reported).

A bug report needs the versions of plugin, Moodle, PHP and database, the role of the person, the steps, and the message with developer
debugging. Leave out names of learners.
