# Route events from a single input

One Docker container can send application messages, failures and scheduler output over one authenticated agent route. An instance administrator assigns the source to a stream. An application administrator or instance administrator then opens **Streams and settings → Stream routing** and selects that input. No collector changes are needed. File, journald, syslog, native API and OTLP events share this server-side step.

## Example

1. Select the input stream. For the example below, configure its parser as JSON. Create Schedule, Errors and General using the new stream box. Creating a destination immediately adds a stream to this application. It issues no new key.
2. Add the rules in the order shown. Use the drag handle or arrow buttons to change priority. Choose **All conditions** for AND or **Any condition** for OR.
3. Select **Input parser** and paste the sample lines. Check the three destinations, then publish. Draft changes are discarded when changing input or leaving the page.

| Priority | Field | Comparison | Value | Destination |
| --- | --- | --- | --- | --- |
| 1 | context.channel | Equals | schedule | Schedule |
| 2 | level | At least | error | Errors |
| 3 | level | Equals | info | General |

```jsonl
{"level":"error","message":"Backup failed","channel":"schedule"}
{"level":"error","message":"Timeout"}
{"level":"info","message":"Ready"}
```

The failed backup goes only to Schedule. Move Errors first to prioritize severity instead. Debug and warning events stay in the input in this example. **Keep a copy in the input stream** stores a second event there. This can produce separate incidents and alerts. Incoming bytes and the ingestion quota count the original once. Storage includes both copies.

![Testing three ordered routing rules](images/routing.png)

## Choose the right fields

- Use the input parser for agent lines. Parsed JSON and Monolog channel fields appear in `context.channel`. Use **Native JSON** for direct event payloads, with `channel` inside `context` or `tags`. The shortcut `channel` checks context first and then tags.
- For unstructured logs use `message` with Contains or Regex, for example `(?i)\bschedule(?:d|r)?\b`. Plain text defaults to info. Extract severity with a parser before using At least. Level order is debug, info, notice, warning, error, critical, alert, emergency.
- Dot paths address scalar values. Equals and Contains are case sensitive. Regex uses a pattern without delimiters, with bounded PCRE work and the first 8192 bytes of the value. Missing fields do not match. Limit each input to 16 rules, each with up to five conditions and 200 characters per comparison value.
- Test up to five sample lines. Use synthetic data. Preview runs the selected parser and privacy settings without writing events. Agent metadata, network attributes and GeoIP enrichment are absent from this simulation.

## Publication and recovery

Rules run after input authentication, parsing, field cleanup and privacy processing. The first matching rule wins. A destination cannot trigger another routing pass. Only active streams in the same application with standard authentication, unrestricted networks and both input types are offered. If the destination disappears or becomes restricted, the original stream retains the event. Destination privacy applies before storage, together with destination native rules for native events. The destination uses its own retention, incident grouping and alert settings. Archive placement remains an application setting.

Existing events stay in place. Each publication creates an encrypted version and resets its counters. Open version history for the latest 20 revisions and their counts. Reload for current totals. Load an older version as a draft and publish to restore it. Publish an empty list to stop routing. If another administrator has published since you opened the editor, reload before editing again.

No additional process is required. Each routed batch reads the configuration and destinations, then updates a per-version counter row inside the event transaction. Concurrent batches on a busy input may contend on this row. Managed delivery retries with the same receipt do not increment counts twice.

## Suggest routes from retained events

Open **Suggest routes → Analyze sample** on the input stream. Logivelle reads up to 1,000 most recently received events still stored in that stream, including compressed payloads. Archive reads may contact your configured storage. No AI service receives data. An event matches the first applicable category below.

| Proposed stream | Signal |
| --- | --- |
| Errors | Error level or higher |
| Scheduler | Schedule, scheduler or cron channel, or a scheduler keyword in the message |
| HTTP | Structured HTTP status or an HTTP method followed by a path |
| Application | Remaining info events |

Other and unavailable events receive no proposed rule. An existing published route may already have moved events away from this input. Review the sample before acting. With an empty rule editor, **Create streams and draft** creates missing streams immediately and reuses matching eligible names in this application. It leaves rules unpublished. Change priorities and destinations, try a few real formats with synthetic values and publish when ready.

## Exclude noise before storage

All exclusions start disabled. Under **Exclude noise**, select known health URLs, favicon requests or debug messages, or enter a bounded message regex. Set the percentage of structured HTTP 200 events to keep from 0 to 100. At 10%, each eligible event has a one-in-ten chance of retention. This is not a fixed batch proportion. Preview shows the probability.

Publish with the routing rules. The policy runs after the input parser, masking and native transformations, before routing. Structured error or higher severity, original error severity, exception objects and HTTP 5xx are protected by this filter. Use a parser that identifies severity and status. An unstructured message containing the word “error” is not a severity field. Earlier parser exclusions still apply.

Excluded events count toward ingestion quotas. They have no stored payload and cannot be recovered from Logivelle. The version history shows the number skipped by this policy and estimated incoming bytes avoided, apportioned across the batch. These bytes are not a measurement of compressed disk savings. Agent retries reusing a delivery receipt keep the original sampling decision.

![Local suggestions, filter controls and historical simulation](images/routing.png)

## Reprocess history

**Back up first.** Applying a simulation changes retained events in place. Choose a UTC interval of up to 500 events, then select an operation.

- **Reparse raw lines** runs the current input parser on retained, masked raw lines. Unavailable archives, native JSON, missing raw lines and parser failures are skipped.
- **Route stored events** evaluates published routing against existing structured events, including native events. It does not require the raw line.
- **Reparse then route** runs the parser first and routes successful results.

Choose **Simulate**. Check destination counts, estimated output JSON size, skipped events and retention policies. **Apply in background** confirms the simulation for up to 30 minutes. Draft edits have no effect. Progress is visible on the input stream. The scheduler processes one batch of up to 50 events per minute across the instance. It rechecks administrator access and the routing version. Missing events and changed results are skipped. A failed operation may have already committed earlier batches. Review before retrying.

Event IDs and receipt times remain unchanged. Reprocessing does not sample, delete excluded lines, duplicate copy rules, update live routing counters or publish incident notifications. Newly created historical issue groups start resolved. Live monitors may subsequently observe changed aggregates. Destination retention can expire moved events on the next cleanup. Existing shared archive blocks may retain earlier bytes until normal collection. Reprocessing is not a secure erasure procedure. Simulation metadata is removed after 24 hours of inactivity for completed, failed or unsubmitted plans.
