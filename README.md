<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="CompliancePlus. A calendar on 12 January: fire safety expired on 5 January and is 7 days overdue, hand hygiene expires on 2 February and the ward manager has been told, two later dates are not urgent."></picture>

Moodle knows when somebody completed a course. It does not know that the certificate is only good for a year. With this report
plugin for Moodle 4.5 to 5.3 you enter 365 days once, and from then on you see who is late, who will be, and who has to be told.

<p align="center">
<a href="https://github.com/Fliega/moodle-report_complianceplus/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/GUIDE.md"><img src="docs/images/button-guide.svg" width="94" alt="Guide"></a>
<a href="docs/GUIDE.md#who-sees-whom"><img src="docs/images/button-people.svg" width="154" alt="Who sees whom"></a>
</p>

<img src="docs/screenshots/start.png" alt="Start page with 64 overdue completions, 72 that expire within 90 days, and nine ready-made reports">

### Three people ask for the same data

**The ward manager** wants their own staff only. Give them a cohort. A shared report then has 240 rows for you and 12 for them.

**The auditor** wants something to take away. Order a packet: PDF and CSV files with completions, scores and estimated learning
time, signed by your site. If one character is changed later, the check names the file.

**You** want none of this on a Monday morning. Set an alert for 30 days before the expiry, or let a report be sent on fixed days.
Each finding is reported once.

If the nine reports do not fit, drag the fields you need into a new one. No SQL.

<details>
<summary><b>What it cannot promise</b></summary>

<br>

- Learning time is an estimate from the log, and rather too low than too high.
- Moodle keeps one completion for each learner and course, so earlier rounds of a yearly course are not listed.
- The signature can only be checked on the site that made it. It is not a qualified electronic signature, and whether a packet
  meets the rules of your board is for you to decide.
- Certificates of `mod_customcert` have no expiry date in reports, because that plugin stores none.

</details>

<details>
<summary><b>Sending findings to another system</b></summary>

<br>

Webhooks send signed JSON over HTTPS, only to hosts that an administrator has allowed, and without names unless you switch
them on. There are also [web services](docs/GUIDE.md#web-services). For a schema of your own, use the form for a
[custom integration](https://github.com/Fliega/moodle-report_complianceplus/issues/new?template=custom_integration.yml).

</details>

**Install:** upload the ZIP under *Site administration > Plugins > Install plugins* (folder `report/complianceplus`, from Moodle 5.1
`public/report/complianceplus`). Cron and course completion have to be set up. Then follow the [first steps](docs/GUIDE.md#first-steps).

## Quality

<details>
<summary>Tried as a hospital with 240 learners and 1,680 enrolments. Not tried on larger sites, or with the two certificate plugins.</summary>

<br>

| What | How much (version 1.0.2; the rows marked * were measured with 1.0.0) |
|---|---|
| Unit tests | 90 tests with 3,655 checks, Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 22 scenarios with 364 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks; in Firefox with version 1.0.1 |
| JavaScript tests | 31 tests, also with a server that refuses, hangs or has ended the login |
| Trial with a hospital * | 240 learners, 12 courses, 1,680 enrolments, 40,824 log entries, seven people with different rights |
| Audit packet of the whole site * | nine PDF files for 1,680 enrolments, made in 9 seconds with 77 MB of memory |
| Changed packet * | one changed character in a CSV file was found, and the file was named |
| Webhooks * | server that accepts, answers with 500, redirects, never answers, or has a certificate that is not trusted |
| Hostile names * | HTML in names of people, courses, cohorts and reports: shown as text on all pages, in messages and in files |
| Appearance * | 390 to 1920 pixels wide, light and dark mode, right to left |

The two plugins are `mod_customcert` and `tool_certificate`. Also not tested: Safari, and screen readers with real users. The
[test plan](docs/TEST_PLAN.md) describes how to repeat it on your own site.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
