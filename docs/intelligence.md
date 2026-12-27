# Application intelligence

Open **Application → Intelligence**. Choose a signal or a recent event to investigate. You can also start in the event drawer with **Trace this event** or enter an event ID from the selected application. The URL keeps the selected event. The report runs locally when you load or refresh the page, with no external AI service, additional worker or new index.

![Correlated checkout errors](images/intelligence.png)

## Follow a request

Send the same unique `request_id` across services, or use `context.trace_id`, `tags.trace_id`, `context.correlation_id` or `tags.correlation_id` when indexed. OTLP trace IDs are mapped to request IDs. Use matching environment names. For account and IP matches, configure native field mappings and review [privacy settings](privacy.md).

The timeline includes the chosen event and at most 100 candidates in receipt order. It only reads applications you can currently access. The first matching reason is displayed.

| Evidence | Time around the selected event |
| --- | --- |
| Exact request, trace or correlation identifier | ±5 minutes |
| Exact indexed account or valid, complete IP | ±30 seconds |
| Nearby event, only when selected | ±2 seconds |

Choose **Matching IDs only** to exclude account, IP and time matches. The application count, receipt span and first error (error or higher) cover only the selected event and visible ID matches in its environment. With no ID, only the selected event remains in this mode.

The timeline uses UTC receipt times. Delayed ingestion can reorder events. Reused identifiers, NAT and shared accounts can produce unrelated matches. The timeline cannot prove causation. Avoid sending personal data in trace identifiers. Masked IPs and Logivelle account pseudonyms are excluded from identity matching. Existing history is not automatically anonymized.

## Investigate anomalies

The report covers one application. It compares the last ten minutes against the preceding hour, normalized to ten minutes. Hourly checks require 30 or more baseline events with at least one in the first ten minutes. Priority is a fixed review order, not a probability. Select a row to inspect a sample. A silent stream links to its last retained activity.

| Priority | Trigger |
| ---: | --- |
| 90 | Five or more error-or-higher events and at least three times the hourly reference |
| 85 | At least five errors from one incident at three times its preceding hourly rate, normalized to ten minutes (including a zero baseline) |
| 80 | No arrivals in ten minutes for a stream with 30 baseline events or more and activity in both the first and last ten minutes of that hour |
| 75 | At least triple the median volume for this UTC interval across the previous seven days. At least five days must have data and the median must reach ten |
| 72 | An incident opened in the window with an error or higher |
| 70 | An indexed exception class absent from the preceding hour |
| 65 | Volume at least three times the mean of the same ten-minute UTC interval one and two weeks earlier, with at least ten events in each interval |
| 40 | A country or ASN absent from the preceding hour, with prior data for that field |

Up to 30 signals and 30 recent events are shown. New-value checks require both windows to contain at most 2,000 events each. Larger windows still use database counts for volume, errors and silence. Missing fields, short retention or a changed GeoIP policy can remove context. These on-demand signals do not send alerts or block traffic. Configure monitors separately for notifications.

## Investigate a change

Open Intelligence and select an event. **Why this error?** lists up to five groups among the latest 100 other errors in the same environment and stream within five minutes either side. The same incident is grouped first by identity, other messages by a pattern replacing numbers and long hexadecimal IDs. Click a group to compare its newest example or enter another event ID from this application. The two columns show differing indexed values only, including facets. The archive is never opened.

Follow the incident link to inspect its history. When a deployment occurred in the preceding hour, the release link opens deployments. Counts cover the same incident's retained errors in the hour before deployment and from deployment through the selected timestamp. Zero before and a positive count after flag a possible regression. Unequal durations, retention, traffic and concurrent changes can explain the signal. Receipt times do not establish cause.

Pin up to ten events and click **Copy investigation link** on HTTPS. Bookmark or send the URL to another member. The folder lives in the URL, with IDs and the exact-match preference. It does not preserve expired data or confer access. Each viewer's cross-application timeline can differ with their permissions. Avoid posting internal identifiers publicly.
