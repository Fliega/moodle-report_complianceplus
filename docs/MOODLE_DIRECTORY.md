# Listing for the Moodle Marketplace

## Name

CompliancePlus: training reports and audit packets

## Short summary

Compliance reports for Moodle: see whose mandatory training has expired or will soon, build reports without SQL, send alerts and hand auditors a signed packet with PDF and CSV files. For hospitals, companies and training teams, Moodle 4.5 to 5.3.

## Description

All nurses on the ward have completed the fire safety course. Moodle says so, with a green tick for each of them. For some of them the tick is fourteen months old, and the training is valid for one year.

Moodle does not know the second part. CompliancePlus is a report plugin that does. You tell it how long a course is valid, and it shows who is late, who will be soon, and who has to be told. It is made for people who answer for mandatory training: training managers, ward managers, compliance officers.

**What day is it?**

Say it is 12 January 2027. You entered 365 days for both of these courses.

Ana completed fire safety on 5 January 2026. It ran out on 5 January, so she is 7 days overdue. She completed hand hygiene on 2 February 2026. That runs out on 2 February, in 21 days. You set an alert for 30 days before, so her manager got a message on 3 January and does not get the same one again.

The start page shows the same for everybody: how many are overdue, and how many run out in the next 90 days.

**A report for the ward manager**

The ward manager should see their own twelve people and nobody else. Put these people into a cohort and assign it. The same report then has 240 rows for you and 12 for them. For this they need a role that may open reports but not see all learners; the guide explains how to make one.

There are nine finished reports, for example for overdue training or work that waits for a grade. If none fits, drag the fields you need into a new one, such as department, licence number or last visit. It can be sent on fixed days, and each person gets only the learners they may see.

**And when the auditor comes?**

Order an audit packet for a course, a category or the site. You get a ZIP file with PDF and CSV files: completions, scores, attempts and estimated learning time. Your site signs it. If somebody changes one character later, the check on your site says which file it was.

This is not a qualified electronic signature, and nobody can check it without your site. Your auditor decides if that is enough, so ask before you need it.

**Two things Moodle does not record**

Moodle does not measure how long somebody learns. The plugin estimates it from the log, and the result is rather too low than too high. Moodle also keeps only one completion for each person and course. If a course is repeated every year, last year's round is not in the list. Keep the packets if you need the history.

**Do you use certificates?**

You do not need a certificate plugin. Badges of Moodle are included. If tool_certificate or tool_certledger is installed, the certificates appear in reports with their expiry date. Those of mod_customcert appear without one, because that plugin stores none. It does not matter which plugin you install first. I have not tried it with real data from tool_certificate or mod_customcert.

**The first half hour**

Cron has to run, and completion has to be switched on in the courses. After the installation, open Site administration > Reports > CompliancePlus and enter the validity periods. Then open the report "Expiring within 90 days". Learning times follow when the hourly task has run for the first time.

I tried it as a hospital with 240 learners and 1680 enrolments, in Chrome and Firefox. Larger sites, Safari and screen readers are not tried.

**Tell your learners**

The plugin keeps estimated learning times for each person, and a record of who exported what. People should know that such reports exist. The Privacy API exports and deletes the data, and files are deleted after 30 days. Nothing goes to another system unless an administrator allows a webhook to a certain server. Then it sends ids, and names only if you switch them on.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. CompliancePlus. A calendar on 12 January: fire safety expired on 5 January and is 7 days overdue, hand hygiene expires on 2 February and the ward manager has been told, two later dates are not urgent.
2. The start page: 1620 enrolments, 64 overdue, 72 that expire within 90 days, and ready-made reports for the usual questions.
3. The report builder: choose what a row stands for, pick the fields from a list and put the columns in order.
4. The audit list: completed courses with licence number, dates, grade, result and seat time, to download as a file.
5. Audit packets: a ZIP file with PDF and CSV documents and checksums, for a chosen group and period.
6. Alerts and deliveries: rules that tell people about expired certificates, inactive learners or late marking, with the last run.

## Tags

compliance, reporting, report builder, recertification, audit, course completion, seat time, continuing education

## Links

- Source code: https://fliega.github.io/#plugin=moodle-report_complianceplus
- Documentation: https://github.com/Fliega/moodle-report_complianceplus#readme
- Issue tracker: https://github.com/Fliega/moodle-report_complianceplus/issues
