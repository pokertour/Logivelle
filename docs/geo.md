# GeoIP and geographic dashboards

GeoIP is off by default. It enriches new events after masking. Existing events keep their stored values until normal retention removes them. No additional service is needed. Lookups run locally, and the browser receives aggregates and local Natural Earth boundaries. No IP is sent to MaxMind. MapLibre loads only when a populated map is displayed.

![Country distribution with simulated events](images/geo-fr.png)

[Mobile example](images/geo-mobile-fr.png)

## Install databases

As an instance administrator, open **Administration → Maintenance → GeoIP**. Enable GeoIP and choose one of the following options.

- **Automatic** — use a MaxMind GeoLite2 account ID and download license key. Enable automatic updates and save. The scheduler requests City and ASN on its next pass and on Mondays at 03:20 UTC. Allow outbound HTTPS to MaxMind and its download hosts. Check the last result for each file on the same page. Credentials are encrypted with APP_KEY. A failed download leaves the existing file in place.
- **Offline** — leave updates unchecked. Download and unpack the GeoLite2 City and ASN databases yourself in accordance with MaxMind's terms. Transfer the MMDB files to the server and run the following from the Compose directory. The copied files must be readable by www-data.

```sh
for edition in City ASN; do
  file="GeoLite2-$edition.mmdb"
  docker compose cp "$file" "app:/tmp/$file"
  docker compose exec -T -u root app chown www-data:www-data "/tmp/$file"
  docker compose exec -T -u www-data app php artisan geo:import "/tmp/$file"
done
```

Docker persists the databases under /data/geo. Native installs default to storage/app/private/geo. LOGIVELLE_GEO_ROOT overrides the location. Use one shared private directory across replicas or update each replica. Allow room for the archive, staging files and previous database. Neither database ships in the image. City supplies the map, ASN supplies network information.

## Connect a stream

1. As an application administrator, open **Streams and settings**, edit the stream, and set **GeoIP source field** to a trusted value such as `context.ip`, `context.client.ip` or `tags.remote_addr`. Leave blank to disable. For parsed text, select the extracted field. Avoid trusting arbitrary forwarded headers.
2. Make sure your sender actually includes the address. For example, a JSON event can contain `{"message":"Login denied","level":"warning","context":{"ip":"…","reason":"bad_password"}}`. Replace the placeholder with a valid test IP. The minimal Laravel listener forwards no context by default. Explicitly include the approved address in the serialized event before signing.
3. Inspect **Fields** on a new log. Search with `geo.country_code:FR`, `geo.asn:AS16276` or `geo.private:true`. Non-global addresses are flagged and skipped. Invalid or missing addresses are ignored. Country, region, city, latitude, longitude, ASN and organization depend on database coverage.
4. Choose **Widget** and a GeoIP visualization. Save the dashboard to keep the widget. Click a country or an individual marker to filter by country. Click a cluster to zoom. The country list also works without WebGL.

The world map counts all mapped events. The security map counts warning and higher, including warnings unrelated to authentication. Use an additional query such as `context.reason:bad_password` to narrow the selection. Heatmaps and clustered markers group by coordinates and country and show the 500 busiest groups. Their lists summarize the displayed groups. Small territories may only appear in the list. Locations are estimates of network origin and may reflect proxies or VPNs. Apply appropriate access and retention policies.

## Alert examples

Under **Monitors and rules**, select an event threshold, a stream, a minimum level and a time window. Use **Per country** to exclude events without a country.

- More than 20 failed logins from one country in five minutes — set threshold 21, window 5, query `context.reason:bad_password` and group per country.
- Outside the allowed countries — set threshold 1, use `-geo.country_code:FR -geo.country_code:BE` with the relevant login filter and group per country.
- Previously unseen country — choose the 30-day comparison and threshold 1. This compares matching events in the selected window with retained matching events in the preceding 30 days. Short retention and initial setup can cause false positives.

Each rule has a single firing and recovery state across countries. Narrow the query and window on high-volume streams. Aggregations read the existing event index without a separate analytics database.

## Data sources

[GeoLite2 by MaxMind](https://www.maxmind.com) is subject to its own terms. The synthetic MMDB fixtures under tests/Fixtures/geo come from [MaxMind-DB test-data](https://github.com/maxmind/MaxMind-DB/tree/main/test-data) under the included MIT license. The local map uses [Natural Earth 1:110m countries](https://github.com/nvkelso/natural-earth-vector/blob/master/geojson/ne_110m_admin_0_countries.geojson), public domain, reduced to geometry and ISO codes.

## Check the active files

In Maintenance, **Check files** reopens each local MMDB and verifies its edition. The date shown for a ready database is its MaxMind build date. The automatic download timestamp is recorded separately. A failed update can leave an older database usable.

Run `docker compose exec -T -u www-data app php artisan geo:status` to compare the CLI paths and editions with the web panel. If they differ, check LOGIVELLE_GEO_ROOT, the shared volume and directory traversal permissions for the web and scheduler users. Keep files private. If a database is missing, save with automatic updates enabled to request another download or repeat the manual import.

The Docker image repairs ownership of the default private /data/geo directory and the two regular GeoLite2 databases on startup. It skips symbolic links, hard-linked files and custom paths. For custom mounts, grant the application user directory traversal and file read access, plus directory write access for updates. Always run imports and refreshes as www-data. If the panel reports access denied, check the volume from that same account with the command above.
