# Application operations

Choose an application and open **Live Tail · Operations**. Each page uses the application's existing membership permissions. Times use UTC. No extra server or queue is required.

![Live Tail](images/live-tail.png)

## Search and correlation

The message field in the event list and Live Tail accepts text and filters together. All conditions must match. Use double quotes around values with spaces.

```text
level:error env:production status:500 timeout
request_id:checkout-101
stream:"Backend API" release:2.4.1 state:open
```

Level is an exact match. Status is an HTTP code. State is open, resolved or ignored. Other text searches the message. Use up to 500 characters and 32 terms. Live Tail polls every three seconds while visible. Pause holds the upper event ID, then Resume shows the latest 60 matching events. Use the paginated event log for older entries. Expiry and deletion still apply while paused.

Save the expression by name in Live Tail. Reusing the name updates your search. Sharing exposes the name and query to the application's members. Only the owner can change or remove it. Search text can appear in the URL, browser history and proxy logs. Never include secrets.

Send the same request_id across streams to correlate related events. Open an event and select **Related events**. The sender must propagate this value. Use up to 128 letters, digits, dots, underscores, colons or hyphens. The request ID, HTTP code and version are indexed on new events only. Compaction preserves these fields. Older events remain accessible without backfilling the indexes.

```bash
curl -fsS "$LOGIVELLE_URL/api/v1/events" \
  -H "Authorization: Bearer $LOGIVELLE_KEY" -H 'Content-Type: application/json' \
  -d '{"message":"Payment timeout","level":"error","environment":"production","request_id":"checkout-101","http_status":500,"release":"2.4.1"}'
```

## Monitors and rules

![Monitors](images/monitors.png)

Application and instance administrators create rules per stream. The scheduler evaluates them every minute. Allow a margin for scheduling delays. Other members can see the state.

- **Event threshold** counts retained events at or above the chosen level during the rolling window, optionally in one environment. Ten means at least ten, including repeated occurrences. Short retention can reduce counts.
- **Missing heartbeat** tracks explicit heartbeat requests. Regular log traffic does not count. The first deadline starts at monitor creation.
- **Cron job** expects a named check-in on the same stream. A failed result or an overdue success triggers the rule. Use a maximum interval slightly longer than the expected schedule. The last result at evaluation time wins.

```bash
curl -fsS -X POST "$LOGIVELLE_URL/api/v1/heartbeat" -H "Authorization: Bearer $LOGIVELLE_KEY"

# Create a Cron job monitor named nightly before sending check-ins.
curl -fsS "$LOGIVELLE_URL/api/v1/checkins" \
  -H "Authorization: Bearer $LOGIVELLE_KEY" -H 'Content-Type: application/json' \
  -d '{"name":"nightly","result":"ok"}'
```

Use failed instead of ok for unsuccessful runs. Both endpoints return HTTP 204. Unknown job names return 404.

Under **My profile → Notifications**, enable monitor alerts for each desired channel. Existing channels keep their current behavior until enabled. A change to firing or recovered queues one notification per opted-in channel. Pending notices for the same monitor and channel collapse to the latest state. Critical-only channels receive heartbeat and cron incidents plus rules whose minimum severity is critical or above. Other opted-in channels receive all rule transitions. The scheduler attempts up to 50 notices per minute and rechecks access. Failed deliveries are not retried. Names and the application link are sent externally. Keep sensitive data out of monitor names.

## Releases and deployments

![Deployments](images/releases.png)

Send a deployment marker from CI after deployment. The endpoint accepts ten markers per minute per stream and returns HTTP 201. Markers do not tag subsequent events automatically. Send release and environment on each event.

```bash
curl -fsS "$LOGIVELLE_URL/api/v1/deployments" \
  -H "Authorization: Bearer $LOGIVELLE_KEY" -H 'Content-Type: application/json' \
  -d '{"release":"2.4.1","environment":"production"}'
```

The scheduler removes markers older than 90 days daily. The timeline shows the latest 30. The 50 most recently active release and environment pairs show errors divided by retained events across application streams. This is a share of logs, not a request failure rate. Select a row to inspect the events.

## Storage volume

![Volumes](images/volumes.png)

Stream totals compare received bytes with stored payload bytes (pending JSON plus compressed blocks). This excludes indexes, SQLite free pages, filesystem overhead and external replicas. The 30, 60 and 90 day projections extrapolate the last seven days of retained input divided by seven. New installations and short retention periods can underestimate traffic. The projections estimate incoming data, not disk capacity.
