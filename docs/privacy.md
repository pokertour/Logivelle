# Privacy controls

Start in **Administration → Privacy** before sending events. On a new instance the empty overview links here. Choose Standard, Privacy preset or Custom. Review the example, select the locks you need and save. Changes are audited. No additional service or environment variable is required.

![Privacy settings and synthetic preview](images/privacy.png)

## Decide who can change each setting

Instance administrators set defaults and lock individual values. A lock enforces that exact value, including Original if selected. Application administrators open **Application → Privacy** and select either application defaults or one stream. Each control can inherit its parent. Save before switching streams. Readers and developers cannot edit these policies. The preview uses synthetic JSON and separate demonstration keys. It skips log parsing and GeoIP lookups. A selected stream applies its native mappings. Do not paste production data into the preview.

Standard preserves existing behavior, including the built-in secret filter. Privacy preset pseudonymizes IP addresses, email addresses and structured user identifiers, limits local GeoIP enrichment to country, drops the extra raw copy and restricts MCP. Rotation and extra field exclusions are opt-in. The preset does not turn on GeoIP or enable raw capture on a parser.

## What changes at ingestion

- Logivelle parses the event and cleans secrets. It evaluates native mappings and optional local GeoIP enrichment before transforming values for grouping, indexing and archiving. GeoIP precision caps Logivelle enrichment only. Country, region and city omit coordinates and ASN details. Disabled skips lookup. Coordinates retains all available enrichment.
- IP masking retains an IPv4 /24 or IPv6 /48 prefix. Email masking writes a generic marker. Removal replaces recognized values with a marker and drops the corresponding IP or user index. Detection scans ordinary address literals in text and nested JSON. Encoded data, nonstandard formats, unrelated identifiers and usernames embedded in prose can escape detection. Test each source and redact sensitive data at the source.
- Structured user protection covers user, user_id, userid, username, account, account_id and the mapped native user path. Custom exclusions accept comma-separated paths such as `context.phone, tags.device`. Exclude sensitive fields explicitly. User protection or populated exclusions also suppress the parser's extra raw copy. Discarding that copy does not remove a message containing the original line.
- Pseudonyms use HMAC-SHA-256 with keys derived from APP_KEY by application, purpose and UTC period. Tokens retain 96 bits. Keep APP_KEY private and backed up. Monthly, quarterly and yearly changes derive a new period key. They break correlation across periods and do not destroy historical keys. Update watchlists when identifiers change.
- Storage policies apply to newly received events. Existing archives, exports, backups, agent buffers, audit records, watchlist entries and proxy logs are not rewritten. Set stream retention and review external copies separately. Avoid entering original IPs in watchlists when pseudonyms are required.

## Protect AI access separately

Set **MCP access** to Pseudonymized or Masked, then lock it to enforce the setting. The strictest effective application or stream setting applies to the whole application, including historical events. Pseudonymized returns separate tokens for indexed identities. Masked returns a constant marker. Both restrict queries and omit free text. Read the [MCP tool restrictions](mcp.md#protected-applications) before enabling this mode.

Pseudonymized values remain personal data. These controls support data minimization. Evaluate your lawful basis, retention, access, deletion procedures and processor arrangements separately.
