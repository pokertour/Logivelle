# Application intelligence

Open **Application → Intelligence**. Choose a signal or a recent event to investigate. You can also start in the event drawer with **Trace this event** or enter an event ID from the selected application. The URL keeps the selected event. The report runs locally when you load or refresh the page, with no external AI service, additional worker or new index.

![Checkout and Identity events linked to a timed-out payment](images/intelligence.png)

## Follow a request

Send the same unique `request_id` across services, or use `context.trace_id` or `tags.trace_id` when indexed. OTLP trace IDs are mapped to request IDs. Use matching environment names. For account and IP matches, configure native field mappings and review [privacy settings](privacy.md).

The timeline includes the chosen event and at most 100 candidates in receipt order. It only reads applications you can currently access. The first matching reason is displayed.

| Evidence | Time around the selected event |
| --- | --- |
| Exact request or trace identifier | ±5 minutes |
| Exact indexed account or valid, complete IP | ±30 seconds |
| Nearby event, only when selected | ±2 seconds |

The timeline uses UTC receipt times. Delayed ingestion can reorder events. Reused identifiers, NAT and shared accounts can produce unrelated matches. The timeline cannot prove causation. Avoid sending personal data in trace identifiers. Masked IPs and Logivelle account pseudonyms are excluded from identity matching. Existing history is not automatically anonymized.

## Investigate anomalies

The report covers one application. It compares the last ten minutes against the preceding hour, normalized to ten minutes. Hourly checks require 30 or more baseline events with at least one in the first ten minutes. Priority is a fixed review order, not a probability. Select a row to inspect a sample. A silent stream links to its last retained activity.

| Priority | Trigger |
| ---: | --- |
| 90 | Five or more error-or-higher events and at least three times the hourly reference |
| 80 | No arrivals in ten minutes for a stream with 30 baseline events or more and activity in both the first and last ten minutes of that hour |
| 70 | An indexed exception class absent from the preceding hour |
| 65 | Volume at least three times the mean of the same ten-minute UTC interval one and two weeks earlier, with at least ten events in each interval |
| 40 | A country or ASN absent from the preceding hour, with prior data for that field |

Up to 30 signals and 30 recent events are shown. New-value checks require both windows to contain at most 2,000 events each. Larger windows still use database counts for volume, errors and silence. Missing fields, short retention or a changed GeoIP policy can remove context. These on-demand signals do not send alerts or block traffic. Configure monitors separately for notifications.
