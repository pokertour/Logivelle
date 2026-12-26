# Security investigation

Open **Application → Security investigation** to review recent activity. Map the IP and user fields in the stream's native JSON rules. For reliable login classification send `tags.auth` or `context.auth` with `success` or `failure`. HTTP 401 and common login messages are fallback signals. A 401 can represent an expired token.

![Synthetic HTTP scan timeline](images/investigation.png)

Filter by exact account or address, then select a signal to narrow the timeline. Counts describe matching events in the newest 2,000 candidates over 1, 6, 24 or 168 hours. Filters apply before detection. Narrowing the range can hide earlier activity. Timestamps use UTC receipt time.

- Possible HTTP scan flags each new distinct path from the tenth in a rolling 60 seconds for the same mapped IP or pseudonym and environment. Only HTTP 403 and 404 count. Send indexed `context.path` or `tags.route`. Query and fragment changes do not count. Shared proxies and broken links can cause false positives.
- Possible brute force flags the fifth and subsequent failures within ten minutes for one IP or account in one environment.
- Impossible travel compares consecutive successful sign-ins for one account and environment, from distinct IPs, at least 500 km apart and above 900 km/h. This requires retained GeoIP coordinates. VPNs, delayed events and inaccurate locations can cause false positives.
- Application or instance administrators manage the watchlist. Enter the indexed IP or its current ip_ token, a two-letter country code or an ASN. Entries are stored as entered after normalization. Country and ASN matches require corresponding GeoIP fields.

The scheduled insights scan checks the last 24 hours for signals in the latest ten minutes. Inbox notifications are limited to one per application and signal per hour. No account or IP is automatically blocked. Masked, removed and rotated identities reduce detection accuracy. See [privacy controls](privacy.md).

## Following a suspicious sign-in

**Success after failures** marks the first success after at least five failures on that account in the same environment in ten minutes. A success resets its account failure counter. **Multiple accounts targeted** starts at five distinct accounts failing from one IP in that environment over ten minutes. Both use the same bounded timeline and notification limits as the other signals. An account filter can hide a multi-account pattern.

## Optional offline IP reputation

Set `LOGIVELLE_REPUTATION_FILE=/data/reputation.csv` in the web and scheduler environments. Mount a trusted provider export read-only at that path. Convert the provider's scores to integer risk scores on a 0–100 scale. Use one public IPv4 or IPv6 and its score per line, separated by a comma, without quotes or a header. Do not use CIDRs. Replace the file atomically at least daily.

Logivelle reads up to 50,000 lines locally per report. Scores of 80 or higher flag a high-risk IP. Duplicate IPs use the highest score. Missing, unreadable or older-than-24-hour files yield no scores. No IP leaves the instance. Private addresses and pseudonyms are not looked up. A missing match is not evidence that an address is safe. This version does not fetch or refresh provider exports.
