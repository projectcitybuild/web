<?php

namespace App\Domains\Analytics\Services;

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;

class GeoIpCountryLookup
{
    public function lookup(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        $reader = new Reader(config('services.geoip.country_database'));

        try {
            $countryCode = $reader->country($ip)->country->isoCode;
        } catch (AddressNotFoundException) {
            return null;
        } finally {
            $reader->close();
        }

        return is_string($countryCode) && preg_match('/^[A-Z]{2}$/D', $countryCode) === 1
            ? $countryCode
            : null;
    }
}
