# Advanced monitors

In an application, open **More tools → Monitors & rules**. Application and instance administrators can create rules and change notification settings. All application readers can review state and history.

![Visual condition builder](images/monitor-builder-fr.png)

## Example

Select an event threshold on the API stream. Set the window to 5 minutes, minimum count to 10 and minimum level to info. In **Build a condition**, add HTTP status 500 or higher, then add a message containing Timeout with AND. Check the expression in Advanced search before creating the rule. AND binds more tightly than OR. Stream, minimum level and environment constrain the entire expression.

Under **Thresholds and notifications** choose a multiplier of 3, escalation after 15 minutes and a 60-minute cooldown. You can also change these three options on existing monitors. Zero disables each option.

- The scheduler checks every minute. It counts matching events in the previous six complete windows, divides by six, multiplies and rounds up. The effective threshold is at least the configured minimum. An average of four produces a threshold of twelve. Missing history counts as zero, so choose a safe minimum. Per-country rules use a fixed threshold.
- Transitions generate inbox notices. Enable monitor alerts on personal channels for external delivery. An unresolved firing escalates once after the configured delay to all opted-in channels, including critical-only subscriptions. These also receive recovery. No automatic ticket is created.
- Repeated checks in the same state do not resend. Cooldown suppresses a new trigger within the interval since the last notified trigger and its corresponding recovery. Escalation can still occur if that new condition persists. Each channel queues only the most recent pending transition.
- **Maintenance** schedules one UTC interval per monitor. A new interval replaces the previous one. Checks pause from the start up to but excluding the end. Pending deliveries processed during maintenance are discarded. At the next check, normal lookback and elapsed escalation time apply, including time spent in maintenance. This does not mute other monitors, incidents or Log insights.
- **Alert history** keeps the latest 30 transitions per monitor, including limited notifications. Counts, effective thresholds and available baseline or heartbeat evidence explain each change. Removing a monitor removes its history. See [MCP](mcp.md) for read-only access.

## Incident notifications and maintenance

![Application grouping, escalation and maintenance controls](images/alert-controls.png)

In **More tools → Monitors & rules**, expand **Incident notifications and maintenance**. Example settings for a busy application are 10 minutes for grouping and 30 minutes for escalation. Both default to zero. Save them separately from scheduling maintenance.

- New or reopened incidents, including deployment regressions, enter the inbox. Repeated events on an open fingerprint do not create new alerts. A positive grouping interval (1–1,440 minutes) collects eligible incident notifications per subscription from the first incident. Later arrivals do not extend the deadline. The default uses the next scheduler pass and a five-minute cooldown between regular attempts.
- Escalation (1–43,200 minutes) applies to incidents opened or reopened after configuration. The scheduler checks up to 200 due incidents per minute. Open incidents still without an assignee generate one inbox escalation and advance pending delivery to the next pass, including critical-only subscriptions. Assign the issue or move it out of Open before the deadline. Changing the delay affects new deadlines. Zero disables escalation.
- Schedule multiple UTC intervals for one stream or the whole application. Start is inclusive and end is exclusive. During maintenance, incident inbox entries remain visible. Incident deliveries for affected streams, escalations due then and monitor checks are suppressed. Pending incident batches are filtered again at delivery. Maintenance does not pause ingestion or agent diagnostics. The separate application email respects maintenance at ingestion and keeps its own rate limit.

## Simulate a rule

Choose a stream and select **Event threshold** or **No incoming logs**. Click **Simulate** before creating the monitor. This runs the current condition on retained events without saving, sending or applying cooldown and maintenance. Run it again after changing the rule. It is a snapshot, not a replay of earlier notifications.

A silent stream is evaluated by the latest received event, independently of heartbeat traffic. The preview assumes the rule existed for the full selected gap. A newly created monitor waits a full gap before it can fire. Choose a gap longer than the normal delivery interval. Heartbeat and cron checks require live signals and have no event simulation.

## Personal delivery controls

![Personal quiet hours and delivery attempts](images/delivery-history.png)

Open **Inbox → Quiet hours** to silence personal channels daily in UTC, including across midnight. Inbox entries remain available. Delivery attempts during quiet hours are recorded and skipped without catch-up. Manual tests bypass quiet hours. The application-wide email address is independent.

**Delivery history** shows the last 50 personal attempts within 30 days for current subscriptions. Sent means the transport accepted delivery. Failed incident, monitor and test attempts can be retried once per failed row using the current channel configuration. Another failure creates a new row. The limit is five retries per user per minute. Membership is checked again. Agent diagnostics are not replayable. Removing a subscription also removes its history. A worker interruption after the provider accepts a message but before local completion can result in a duplicate.

## Resolve incidents in bulk

Open an application's **Incidents** tab and choose **Resolve all**. Application administrators and developers can use the same permissions as individual resolution. The global overview and reader accounts have no bulk action.

![Review the counts before resolving incidents](images/resolution.png)

- **Current filters · all pages** is selected by default. It includes incidents with an event matching the current search, period and filters, including results beyond the visible page.
- **Entire application · all time** ignores filters and includes eligible incidents across every active stream in this application.

Review the count and confirm. Open, in-progress and next-release incidents are eligible. Already resolved and ignored incidents remain unchanged. No logs are deleted and external tickets are untouched. Changes are processed in groups of 200 in one transaction. If the selection changes, reopen the dialog to review the new counts. Each incident records the actor and resolution in its history. A new qualifying occurrence can reopen it.
