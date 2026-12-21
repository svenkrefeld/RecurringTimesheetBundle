# RecurringTimesheetBundle

Kimai plugin for recurring timesheets. Mark a timesheet as *recurring*, choose an interval
(1–30 days, weeks, months or years) and let a daily cron job create the follow-up entries.

![Timesheet form with the recurring switch and the "Repeat every" row](.github/screenshots/form.png)

## How it works

* The timesheet edit form gets a **Recurring** switch and a **Repeat every** row with the amount (1–30) and the
  unit (days, weeks, months, years) side by side. They are stored as timesheet meta fields (`recurring` = `1`/`0`,
  `recurring_interval` = e.g. `2 week`); a hidden `recurring_series` meta field links all entries of one series.
  The **Repeat every** row is only shown while the switch is on (small inline script, no build step).
* `bin/console kimai:recurring-timesheet:run` finds the **latest entry of every series** and, as long as
  `latest.begin + interval` is today or earlier, creates a copy shifted by the interval (same duration, same
  project/activity/description/tags/meta fields, rates are recalculated). Missed days are caught up
  (max. 100 entries per series and run).
* Because the latest entry is always the template, editing it (description, duration, interval, …)
  changes all future entries. Unticking *Recurring* on the latest entry stops the series.
* Duplicating or restarting a recurring entry creates a plain, non-recurring entry (no forked series).
  Tick *Recurring* again on the duplicate to start a new series.
* Running entries (no end time) cannot be recurring.
* Month/year steps never overflow: Jan 31 + 1 month = Feb 28, Feb 29 + 1 year = Feb 28.

## Description of follow-up entries

Optional field "Description of follow-up entries". If set, every generated entry gets this text as description, with placeholders for the period of that entry (from its begin to the day before the next occurrence):

| Placeholder | Example (German user, "6 month" from 2026-07-01) |
|---|---|
| `{start}` | Juli 2026 |
| `{end}` | Dezember 2026 |
| `{start_date}` | 01.07.2026 |
| `{end_date}` | 31.12.2026 |
| `{month}` | Juli |
| `{year}` | 2026 |

Example: `{start} - {end}` gives "Juli 2026 - Dezember 2026", the next entry "Januar 2027 - Juni 2027". Line breaks are kept. Month names use the language of the entry's user. If the field is empty, the description is copied unchanged.

## Installation

This plugin is compatible with the following Kimai releases:

| Plugin version | Minimum Kimai version |
|----------------|-----------------------|
| 1.0            | 2.36.0                |

The most notable changes between the versions are listed in [CHANGELOG.md](CHANGELOG.md).

Download and extract the [latest release](https://github.com/svenkrefeld/RecurringTimesheetBundle/releases)
into `var/plugins/` (see the [plugin documentation](https://www.kimai.org/documentation/plugin-management.html)),
or clone the repository:

```bash
cd /path/to/kimai/var/plugins/
git clone https://github.com/svenkrefeld/RecurringTimesheetBundle.git
```

The file structure needs to look like this afterwards (the directory name must be exactly `RecurringTimesheetBundle`):

```
var/plugins/
├── RecurringTimesheetBundle
│   ├── RecurringTimesheetBundle.php
|   └ ... more files and directories follow here ...
```

Then rebuild the cache:

```bash
bin/console kimai:reload -n
```

No database migration is required (meta fields use the existing `kimai2_timesheet_meta` table).

## Cron job

Run the command once a day, ideally shortly after midnight:

```
5 0 * * * /usr/bin/php /path/to/kimai/bin/console kimai:recurring-timesheet:run --no-interaction
```

Options:

* `--dry-run` only reports what would be created
* `--date=YYYY-MM-DD` pretends today is the given date (testing)
* `-v` prints a table with every processed series

The command exits with a non-zero code if any series failed (e.g. lockdown period, deactivated project).
Failed series are retried on the next run.

## Development

Standalone, inside the plugin directory (Kimai is installed as dev dependency):

```bash
composer install
composer linting     # composer validate, code style, PHPStan level 9
composer test        # unit tests
```

Inside a Kimai checkout (`var/plugins/RecurringTimesheetBundle`), from the Kimai root:

```bash
vendor/bin/phpunit -c var/plugins/RecurringTimesheetBundle/phpunit.xml.dist               # unit tests
vendor/bin/phpunit -c var/plugins/RecurringTimesheetBundle/phpunit.integration.xml.dist   # + integration tests, needs the Kimai test database
vendor/bin/phpstan analyse -c var/plugins/RecurringTimesheetBundle/phpstan.neon
vendor/bin/phpstan analyse -c var/plugins/RecurringTimesheetBundle/phpstan.integration.neon      # tests/Integration only
vendor/bin/php-cs-fixer fix --config=var/plugins/RecurringTimesheetBundle/.php-cs-fixer.dist.php
```

The Kimai kernel does not load plugins in the `test` environment, therefore the integration tests boot
`tests/Integration/TestKernel.php`, which registers this bundle on top of the regular Kimai bundles.

## Notes and limitations

* Validation of the generated entries is the same as for manual entries: lockdown periods, deactivated
  customers/projects/activities or overlapping-entry rules can make a series fail. The failure is reported
  by the command and the series is retried on the next run. Only the "future times" rule is bypassed,
  because the daily run usually happens before the booking time of the day.
* Since every entry is a copy of the previous one, a monthly series started on the 31st drifts to the 28th
  after February and stays there.
* Meta fields `recurring`, `recurring_interval` and `recurring_series` are stored for every
  timesheet that was saved via the form (like all Kimai meta fields), the values are `0`/empty for
  non-recurring entries.

## License

This plugin is free software, licensed under the [GNU Affero General Public License v3.0 or later](LICENSE),
the same license as Kimai. You may use it privately and commercially and modify it; if you distribute it or
offer it as part of a network service, you have to provide the source code under the same license.
