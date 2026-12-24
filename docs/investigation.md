# Security investigation

Open **Application → Security investigation** to review recent activity. Map the IP and user fields in the stream's native JSON rules. For reliable login classification send `tags.auth` or `context.auth` with `success` or `failure`. HTTP 401 and common login messages are fallback signals. A 401 can represent an expired token.

![Synthetic login timeline](images/investigation.png)

Filter by exact account or address, then select a signal to narrow the timeline. Counts describe matching events in the newest 2,000 candidates over 1, 6, 24 or 168 hours. Filters apply before detection. Narrowing the range can hide earlier activity. Timestamps use UTC receipt time.

- Possible brute force flags the fifth and subsequent failures within ten minutes for one IP or account in one environment.
- Impossible travel compares consecutive successful sign-ins for one account and environment, from distinct IPs, at least 500 km apart and above 900 km/h. This requires retained GeoIP coordinates. VPNs, delayed events and inaccurate locations can cause false positives.
- Application or instance administrators manage the watchlist. Enter the indexed IP or its current ip_ token, a two-letter country code or an ASN. Entries are stored as entered after normalization. Country and ASN matches require corresponding GeoIP fields.

The scheduled insights scan checks the last 24 hours for signals in the latest ten minutes. Inbox notifications are limited to one per application and signal per hour. No account or IP is automatically blocked. Masked, removed and rotated identities reduce detection accuracy. See [privacy controls](privacy.md).
