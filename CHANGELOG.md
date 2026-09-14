## Version 1.0.0

Compatibility: requires minimum Kimai 2.36.0

- Initial release
- "Recurring" switch and "Repeat every" (1-30 days, weeks, months, years) in the timesheet form
- Command `kimai:recurring-timesheet:run` for the daily cron job, catches up missed occurrences
- The latest entry of a series is always the template for the next one
