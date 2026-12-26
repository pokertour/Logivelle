# Activity reports

Open **Monitoring → Reports** or search for Reports with Ctrl K or Cmd K. Everyone sees only the applications they can currently access.

![Daily report with an application comparison and ranked issue groups](images/reports.png)

## Review a period

Choose a day, week or month. The default is the last complete week. Weeks start on Monday at 00:00 UTC. Months follow calendar boundaries. The arrows move through closed periods. Turn on comparison to see the absolute change from the preceding period of the same kind. A positive change of three means three more, not three percent.

- Events counts retained logs by receipt time, including the start and excluding the next period boundary. Deleting streams and applications are excluded.
- Errors counts events at error level and above. Incidents counts distinct issue groups with at least one event meeting the current application threshold, regardless of resolution state. This is not a count of newly opened tickets.
- The first ranking shows up to ten applications, or ten streams when an application is selected, ordered by errors. The two shorter lists rank up to five issue groups by qualifying occurrences. Select an ID to investigate with your existing permissions.

Use **HTML** or **PDF** to download the selected report. These self-contained files contain names, identifiers and counts, without message text, addresses from log fields or raw payloads. Treat them as private. Reports are calculated on demand. Retention, threshold changes or access changes can affect subsequent downloads.

## Schedule personal delivery

1. Configure a personal notification channel for the application. An existing channel keeps its usual alert settings.
2. Select that application in Reports, choose the frequency and comparison setting, then scroll to **Scheduled reports**.
3. Choose a channel and a UTC hour. Save once per channel and frequency. Saving the same pair again updates it. The list shows the next delivery and a delta symbol for comparisons. Remove a schedule to stop future sends.

Daily runs every day, weekly runs on Monday and monthly runs on the first. The next future time is used. Even when previewing an older date the schedule always sends the most recent complete period. Scheduling across all applications is deliberately unavailable to prevent one channel receiving another application's numbers.

Email, Telegram and ntfy receive aggregate counts and an authenticated report link. The files are downloaded inside Logivelle. Web Push only announces availability. Select the notification to open the period. The current user's language and daily quiet hours apply. Check **Inbox → Delivery history** for attempts or retry a failed transport. A retry recalculates the original period using current access and retained data.

## Operations

Run migrations and keep the standard scheduler active. Every minute it claims up to 25 due schedules and advances each deadline before sending. Overdue runs collapse to the most recent complete period. A stopped worker after claiming may skip a delivery. There is no automatic replay. Membership is checked again on delivery. Removing the underlying subscription removes its schedules. No additional service, browser process or stored report archive is required.
