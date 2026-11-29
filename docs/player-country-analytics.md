# Player country analytics

Player country activity is collected from connection authorization onward. Existing cumulative IP counters are not daily history and are not backfilled into this dataset.

## Install GeoLite2 Country

The application reads a local MaxMind GeoLite2 Country MMDB file. It does not call an external GeoIP service, store coordinates, or need a public web-accessible database file.

1. Create a MaxMind account and generate a license key for GeoIP Update.
2. Install MaxMind's `geoipupdate` utility on each application host (or the shared host that supplies the database).
3. Configure GeoIP Update outside the repository. Keep the license key in the host's secret management and restrict the configuration file to the deployment administrator:

   ```text
   AccountID YOUR_MAXMIND_ACCOUNT_ID
   LicenseKey YOUR_MAXMIND_LICENSE_KEY
   EditionIDs GeoLite2-Country
   DatabaseDirectory /var/lib/GeoIP
   ```

4. Create the database directory, run `geoipupdate`, and ensure the PHP application user can read the resulting `GeoLite2-Country.mmdb`:

   ```sh
   sudo install -d -m 0750 -o www-data -g www-data /var/lib/GeoIP
   sudo geoipupdate
   ```

5. Set `GEOIP_COUNTRY_DATABASE=/var/lib/GeoIP/GeoLite2-Country.mmdb` in the application environment and refresh cached configuration with `php artisan config:cache`.
6. Schedule `geoipupdate` to run regularly (MaxMind recommends at least weekly) so the country database stays current.

The default path is `storage/app/geoip/GeoLite2-Country.mmdb`. The MMDB file is ignored by Git; do not commit or serve it as a public asset. A missing, invalid, private, reserved, or unresolved address is omitted from country activity and does not prevent player authentication.

## API

`GET /v3/analytics/player-countries` on the API host returns one assigned country per player with country activity in the trailing 90 UTC calendar days. `total_players` is the number of players whose `last_connected_at` falls in that period; `players_with_country` is the subset represented in the country distribution. The earliest date is the earliest country activity date in the period.

Example:

```json
{
  "period_days": 90,
  "total_players": 120,
  "players_with_country": 113,
  "earliest_activity_date": "2026-09-01",
  "countries": [
    {
      "country_code": "CA",
      "players": 19
    },
    {
      "country_code": "US",
      "players": 94
    }
  ]
}
```

No player identifiers, IP addresses, or individual activity records are returned. Existing IP counters are intentionally not used to invent historical daily activity.
