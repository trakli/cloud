<?php

namespace Trakli\Cloud\Support;

use Illuminate\Http\Request;

class PricingRegion
{
    public const FALLBACK = 'us';

    public static function for(Request $request): string
    {
        $country = strtoupper((string) $request->header('CF-IPCountry'));

        foreach ((array) config('cloudplans.region_countries', []) as $region => $countries) {
            if (in_array($country, (array) $countries, true) && isset(config('cloudplans.regions')[$region])) {
                return $region;
            }
        }

        return self::FALLBACK;
    }
}
