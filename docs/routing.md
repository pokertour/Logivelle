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
