# Parsing, retention and storage

Select an application and open **Parsing & storage**. Readers can view current policies and statistics. Application administrators manage parser definitions, stream assignments and retention. Only instance administrators can register or switch storage destinations.

![Live parser preview, stream settings and storage statistics](images/pipeline.png)

## Stream settings

![Streams and actions](images/streams.png)

Open **Streams and settings**. Search by stream name. Each row shows the source, authentication, text parser and retention. Use **Integrations** for sender setup, **Edit** for source, retention, parsing and security, or **Test parser** to open the editor with this stream and its active parser. Key rotation, revocation and deletion are under **Keys and deletion**. Application administrators can switch to **Members** or **Retention and alerts** for application-wide settings.

## Stream format

Open **Streams and settings → Edit**, select a built-in text parser and click **Save**. For a Linux SSH source using journalctl short-iso, try Syslog. No library entry is required. Built-ins retain unmatched lines. New streams start in Automatic mode. Existing streams retain their previous configuration.

Automatic mode uses local signatures, reuses repeated results within each batch and stores a redacted copy for inspection. Its scores are heuristic, not probabilities. Laravel and Monolog share a signature, as do Nginx and Apache. Automatic mode uses Laravel and Nginx conventions for those pairs. Select the specific preset to override them. Unrecognized text is kept as unmatched. Native events bypass parsing.

## Visual parser

![Key-value mapping with two different HTTP requests](images/parser.png)

Open **Custom parsers and visual editor** only when a preset needs adjustment. Paste synthetic examples, open a UTF-8 file or load recent logs from the selected stream. Use **Test this log in the parser** from event details to check an older event without modifying history. If the original line is unavailable the editor uses the saved message. The editor sends samples to your instance for processing. Remove secrets first.

Choose **Source stream** in the editor independently of the native JSON rules. Changing it clears sample text and filters while keeping the draft parser. **Paste samples only** needs no stream. Expand **Select a log** to search retained messages by text, ID or level, filter by severity and period, and browse ten results per page. **Use this example** loads retained raw text or falls back to the stored message.

**Test last 100 text logs** tests the current draft against up to 100 recent text events on the selected source, independently of picker filters. It skips native JSON and reports matches divided by the total, exclusions and how often the original line was unavailable. No history is rewritten.

You can also paste text directly. For a line such as `time="2026-12-27T17:50:39Z" level=info msg="Request accepted" module=lapi`, click **Map key-value fields**. This replaces the draft expression with captures for recognized message, level, timestamp and environment keys. Other values stay variable. The generated template assumes the same key order and quoting. Test multiple lines before saving.

For manual setup, select a complete value on the first line and choose **Map selection**. Map fields in any order. Preview starts once the expression includes a message capture. For free text, unselected text remains literal, so map changing parts or select **Ignore**. Remove a mapping with its × button. Review the expression before saving. Named captures are highlighted on unmasked patterns. Click a result to inspect normalized fields or a failure. The preview checks at most 100 lines / 64 KiB. Timing is local parser time per sample. A warning appears when at least four of five recent persisted logs fail after at least twelve successes in the preceding fifteen.

## Custom definitions

1. Choose **New parser**, enter a name and select a format. The presets cover plain text, Laravel, Symfony/Monolog, PHP errors, common Apache and Nginx access logs, simple syslog, Python, Node.js, Docker JSON and custom JSON. They target common layouts and may need adjustment for your installation.
2. Select **Custom regex** to use a PCRE expression without delimiters. Use a named message capture. Paste sample lines in the preview to compare results. Use synthetic data when testing.
3. Use **Create and apply to** to assign a new parser directly to the named source without changing retention. Saving a new version of an existing definition affects all streams using it. To reuse a saved parser, open **Streams and settings → Edit** and choose your custom parser. Click **Save**. Repeat to reuse a definition across streams in this application.
4. Saved edits affect future incoming text immediately. Load a previous version and save to restore it. Copy the JSON definition to share it, or import it as a new draft. Existing events keep their original interpretation.

Example expression and input

```regex
^\[(?<timestamp>[^\]]+)\]\s+(?<environment>[\w-]+)\.(?<level>\w+):\s*(?<message>.+)$
```

```text
[2026-03-15 14:32:18] production.ERROR: Database connection failed
```

Level aliases such as WARN and FATAL are normalized. Missing levels use the configured default. Additional captures are stored under context. JSON paths use dotted keys such as data.message. A valid timestamp is displayed as source_time in context when it matches the configured PHP date format and time zone. Laravel defaults to Y-m-d H:i:s. For common access logs use d/M/Y:H:i:s O. Receipt time in UTC drives retention and dashboard calculations.

Exclusions run before custom masking and extraction. A nonmatching line either rejects the whole batch or is retained with a fallback message and raw text. Invalid expressions and execution-limit errors reject the request. Patterns are capped at 1,024 bytes with PCRE match and depth limits. Built-ins and new custom definitions retain masked source text by default. Existing custom definitions keep their saved setting. Text exceeding 4,000 message characters is preserved in context with a truncated searchable message. Built-in redaction is best effort. Remove credentials before shipping logs.

## Send logs

All three endpoints use the existing Bearer stream key, 512 KiB body limit and application quota. Send 1–50 nonempty records of up to 64 KiB each. Native JSON at /api/v1/events and /api/v1/events/batch always bypasses the selected parser.

```bash
read -rsp 'Stream key: ' KEY
API=http://localhost:8080/api/v1
curl -H "Authorization: Bearer $KEY" -H 'Content-Type: text/plain' \
  --data-binary '[2026-03-15 14:32:18] production.ERROR: Database connection failed' "$API/logs"

curl -H "Authorization: Bearer $KEY" -H 'Content-Type: application/json' \
  -d '{"logs":["[2026-03-15 14:33:00] staging.INFO: Ready"]}' "$API/logs/batch"

# Use a separate stream with JSON parsing or no assigned parser.
read -rsp 'JSON stream key: ' JSON_KEY
printf '%s\n' '{"message":"Started","level":"info"}' '{"message":"Failed","level":"error"}' |
  curl -H "Authorization: Bearer $JSON_KEY" -H 'Content-Type: application/x-ndjson' \
  --data-binary @- "$API/logs/ndjson"
unset KEY JSON_KEY
```

Text requests split on newlines unless the multiline option is enabled. Batch strings remain separate even with embedded newlines. In legacy Default mode, NDJSON uses the JSON preset and other log routes use plain text. The response includes accepted and excluded counts. Each accepted retry creates another occurrence.

## Expiry and compression

Compose starts the scheduler automatically. For a source installation run the Laravel scheduler every minute. Every five minutes, the scheduler prunes expired events and compacts local details. A stream can override application retention with 1–87,600 hours. Clear the override to inherit 1–3,650 days. Changes apply to existing history. Expiration uses five-minute UTC buckets and occurs on the next successful cleanup after the whole bucket expires. A stopped scheduler leaves data in place.

Each compressed block contains up to 500 event payloads for one stream and one time bucket. The target is 2 MiB of normalized input per block. A JSON map associates event IDs with serialized payloads. Blocks use the database by default. Before replacing local details, Logivelle reads back the stored block and checks its SHA-256 digest and bytes. A failed transfer keeps the event details in SQL for retry. The searchable message is shared per issue after compaction. Time, level, environment and group metadata stay in SQL. Selecting an event reads only its block.

- **Received** counts HTTP body bytes for retained events since this upgrade, including batch framing. A request with accepted rows attributes its bytes across them. Fully excluded or invalid requests add zero. Legacy intake sizes are unknown.
- **JSON before compression** sums normalized payload bytes for compacted rows, including legacy records. **Compressed** sums actual stored object lengths. **Space saved** compares these two measurements. Small or unique logs can expand.
- Metrics exclude SQL rows, indexes, filesystem allocation, object-store metadata, backups and deleted object versions. SQLite normally reuses freed pages. Its file size may not decrease. Schedule an offline VACUUM with sufficient free disk space only if necessary.
- **Pending** counts uncompacted records. **Matched** and **Unmatched** cover parsed retained records only. Native events bypass these counters.

For maintenance, run `php artisan logivelle:compact --blocks=100` and `php artisan logivelle:prune`. The scheduled compactor processes at most 100 blocks per pass. Monitor the pending count and adjust frequency or run additional passes for backlogs. Avoid simultaneous maintenance runs. Back up SQL, APP_KEY and all external archive objects together.

## Register a destination

**Before upgrading an FTP installation** — Plain FTP is disabled by default, including access to historical objects. Keep the host allowlist and temporarily set LOGIVELLE_ALLOW_FTP=true if legacy archives still require FTP. Use FTPS or HTTPS S3 for new blocks and keep legacy access until those objects expire. Then remove the override.


In **Administration → Archive storage**, choose the application, select **New destination**, provide a name and run **Test and activate**. This performs a write, read and delete. Credentials are encrypted with APP_KEY. A successful switch affects subsequent compactions. Historical blocks keep their previous destination. Keep the old credentials, host, endpoint and mount available until expiration. Switching is not a historical migration.

| Driver | Server setup | Panel fields |
| --- | --- | --- |
| Local path | Precreate a writable subdirectory of LOGIVELLE_ARCHIVE_ROOT, default /data/archives in Docker or storage/app/archives from source. Keep it outside the web root. | Relative directory, e.g. team-a |
| NFS | Mount on the host first. Bind the volume into the container. Create a .logivelle-volume file on the mounted share to guard against missing mounts. | Relative directory containing that marker |
| S3 | Use AWS or set LOGIVELLE_S3_ENDPOINT for a trusted S3-compatible service with path-style access. | Bucket, region, access key and secret |
| FTP / FTPS | Set LOGIVELLE_FTP_HOSTS to a comma-separated allowlist and LOGIVELLE_FTP_PORT (default 21). Use a dedicated account. | Host, relative directory, username and password |

For a pre-mounted writable share at /mnt/team-a, create the marker on the share and add this entry under `services.app.volumes` in [compose.yaml](../compose.yaml), alongside the existing data volume. Recreate the app container with `docker compose up -d --wait`. Select **NFS** and enter **team-a**.

```yaml
- type: bind
  source: /mnt/team-a
  target: /data/archives/team-a
  bind:
    create_host_path: false
```

The scheduler and web process must see the same path and credentials. Use durable volumes, dedicated private buckets and minimal read/write/delete permissions under logivelle/. Raw FTP exposes both credentials and logs. Prefer private storage or HTTPS S3. Gzip is compression, not encryption. Configure encryption at rest on the target. An unavailable target prevents archived detail access but leaves search and summaries available. External deletion failures are tracked and retried. Configure object version expiration separately for versioned buckets.

## Raw inspection

The inspector opens over Overview, application logs, incidents and Live Tail. **Event overview** highlights key fields. **Fields** lists the first 150 flattened paths and includes the full normalized JSON. Click a filter button to narrow results to one indexed value. **Raw** shows the input record after masking and before field extraction. A record means one line or one multiline item, not the whole HTTP request. JSON may be reserialized for redaction. /events bypasses text parsing. Its Raw tab reconstructs stored JSON with the original level and all masks applied. Excluded events are never stored.

The retained source is part of the payload and follows its compression, archive and expiry policy. It increases storage and may contain private information. Remove secrets at the sender. Custom parser authors can disable raw retention for ordinary matches. Older events without saved source cannot be reconstructed.

## Native JSON rules

Select a stream in Parsing & storage. Its text parser handles /logs. Native JSON sent to /events is already structured. Mixed streams accept both. Totals cover retained events including older rows of unknown format. They do not prove which historical parser version ran.

Expand Native JSON rules. Enter context.ip for IP, context.attempted_email for User or context.reason for Category. These are optional examples. Use exact dot paths under context or tags. Mask sensitive paths before indexing. Masks replace only the selected value, not copies elsewhere. For example, set warning when context.reason equals bad_password. Matching is case-sensitive and the first match wins. Changes affect future native events only, including incident grouping and alerting. Existing rows are not backfilled.

Only map values you intend to retain in SQL outside the compressed payload. Mapped scalar values are limited to 255 characters. IPs must be valid. The inspector can display familiar context values without indexing them. Only filter buttons indicate searchable values.

## Archive compression

![Archive compression settings](images/archive-compression.png)

Instance administrators select an application in **Administration → Archive storage**. New blocks default to Zstandard level 3. Choose gzip level 6 if older readers are required. The panel counts referenced, ready blocks and actual stored bytes by codec. A missing codec has no active blocks. Uncompressed JSON and total savings remain available under **Parsing & storage**.

The Docker image includes the Zstandard CLI. On a manual install, install `/usr/bin/zstd` and enable PHP `proc_open` on every worker, scheduler and web host. The app runs a short-lived single-threaded process using pipes, with a 15-second timeout and an 8 MiB decoded block limit. If the executable or proc_open is unavailable, new blocks use gzip. Existing Zstandard blocks still need the decoder. A runtime encoding failure retains uncompressed events for retry.

### Convert existing blocks

1. Back up the database, APP_KEY and external archives. Confirm both readers work on every host and verify archives before switching. Keep the old destinations accessible.
2. Select the target format, check **Also convert existing blocks in the background** and apply. Leaving the box clear only changes future writes.
3. The scheduler processes up to ten blocks across the instance per five-minute compaction run. It writes a new object in the original destination, checks its SHA-256 digest and decoded bytes, then atomically switches event references. Old objects are collected on subsequent cleanup. Allow space for both copies and budget for external reads, writes and deletes.
4. **Stop conversion** leaves completed replacements in place. A failure pauses the affected application. Verify the block and its storage, repair the cause, then submit the conversion again. Already converted blocks are skipped.

### Rollback

A stopped batch can leave both formats in use. To reverse it, select gzip and enable conversion again. Before deploying a gzip-only version, stop ingestion, finish conversion for every application, run cleanup with `php artisan logivelle:compact` and verify no Zstandard rows remain in log_blocks. The migration refuses rollback if any remain. Restore backups containing Zstandard with version 0.32.2 or later and the decoder installed.

## Search compressed payloads

![Archive search in Storage volume](images/volumes.png)

Open **Storage volume**, enter at least three characters and search. Logivelle reads five retained blocks in descending block ID order per request and checks their integrity before decompression. Matching is a case-insensitive substring of the stored JSON, including field names and JSON escapes. Up to 50 matching event IDs appear per scan. Open an ID for details. **Scan older blocks** continues with the next five blocks. Missing or damaged blocks are counted separately. Archived blocks can be created out of event order during repacking.

This can incur remote storage reads. Use the indexed explorer first for routine queries and pending events. Expired events are excluded even when the underlying block still exists.
