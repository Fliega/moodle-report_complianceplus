# Listing for the Moodle Marketplace

## Name

CompliancePlus: training reports and audit packets

## Short summary

Compliance reports for Moodle: see whose mandatory training has expired or will soon, build reports without SQL, send alerts and hand auditors a signed packet with PDF and CSV files. For hospitals, companies and training teams, Moodle 4.5 to 5.3.

## Description

`Report [report/complianceplus]`

Everybody has completed the fire safety course, but for whom is it still valid? CompliancePlus is a Moodle report for training managers, ward managers and compliance officers. It needs no other plugin.

**Highlights**

- **Overdue and soon due**: who has to repeat a course now, and who in the next 30, 60 or 90 days
- **Own validity**: 365 days for one course, two years for another
- **Report builder**: drag the fields you need into a table, without SQL
- **Nine ready reports**: overdue training, late grading, inactive learners and more
- **Own people only**: a ward manager sees the twelve people of the ward
- **Alerts and mail**: messages before a training runs out, and reports on fixed days
- **Audit packet**: a signed ZIP file with PDF and CSV; a later change is found
- **Works with**: **tool_certledger** and tool_certificate add their certificates with expiry dates, mod_customcert without one. All are optional

*Limits: Learning time is an estimate. Moodle keeps one completion per course, so earlier rounds are missing. The signature is not a qualified electronic one. Not yet tried in Safari.*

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
