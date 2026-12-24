# Log insights

Open an application and choose **Log insights**. Refresh to recompute the last ten minutes in UTC. Expand a pattern and open a sample event for context. All calculations run locally on indexed data, including summaries for compressed events.

![Log insights](images/insights-fr.png)

## Automatic inbox notices

The existing scheduler checks every ten minutes. Keep it running. Each application can generate one notice per condition per hour. Notices retain the measured numbers. Opening an older notice shows the current window.

- The baseline is the preceding hour divided into six ten-minute intervals, including empty intervals. It requires a retained event in the oldest interval. A spike needs at least 30 events and three times the mean. A drop needs a mean of at least 30 and at most one quarter of that mean in the current window.
- Ten events with HTTP 401 or matching common English or French authentication failure messages trigger a warning. A single event counts once. IP counts use only the indexed IP field. Expired tokens, retries and log text can produce false positives. Confirm the cause before taking action.

## Investigation

- Error through emergency levels are counted. The top 50 issue fingerprints are grouped within a stream and environment by replacing numeric tokens, UUIDs and long hex IDs in messages. Open a group to review individual variants. First seen means no earlier retained error for the same fingerprint. Retention and deletion affect this result. Grouping never changes incident state.
- The five latest deployments from the last seven days compare error counts for the same stream and environment over equal windows of up to 30 minutes per side. Traffic changes and incomplete history can affect counts. A difference alone does not establish cause.
- Propagate a unique `request_id` to all services in a request. The latest 100 IDs in the selected application are matched across accessible streams for the same ten minutes. The report considers up to 500 source groups and displays up to 20 matches. Reused identifiers can produce unrelated matches.

[Mobile screenshot](images/insights-mobile-fr.png) · [Read-only MCP tools](mcp.md)
