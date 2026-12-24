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
