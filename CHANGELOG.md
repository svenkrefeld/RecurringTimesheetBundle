## Version 1.1.0

- New optional field "Description of follow-up entries" with placeholders `{start}`, `{end}`, `{start_date}`, `{end_date}`, `{month}`, `{year}` for the period of each generated entry, e.g. `{start} - {end}` → "Juli 2026 - Dezember 2026"

## Version 1.0.1

- Fix: the cron job failed with "You are not allowed to create this timesheet record", because the command runs without a logged-in user. Entries are now created as the owner of the series, with the owner's permissions.
- `--dry-run` now also checks the create permission

## Version 1.0.0

Compatibility: requires minimum Kimai 2.36.0

- Initial release
- "Recurring" switch and "Repeat every" (1-30 days, weeks, months, years) in the timesheet form
- Command `kimai:recurring-timesheet:run` for the daily cron job, catches up missed occurrences
- The latest entry of a series is always the template for the next one
