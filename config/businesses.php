<?php

declare(strict_types=1);

/*
 * Screening businesses against fraud-vector patterns, county by county. The datasets are read as
 * streams and screened in memory; only businesses that match a rule are stored.
 *
 * php artisan aletheia:screen-businesses --area=macomb
 */
return [

    // Counties to screen, by key. `ppp_county` is the county name as the PPP data spells it.
    'areas' => [
        'macomb' => [
            'name' => 'Macomb',
            'state' => 'MI',
            'state_fips' => '26',
            'county_fips' => '099',
            'ppp_county' => 'MACOMB',
        ],
    ],

    'ppp' => [
        // SBA's loan-level PPP data. The up-to-$150k files are sorted by state: Michigan's loans
        // are only in these two, plus the $150k-and-up file. Other states need other files.
        'files' => [
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_150k_plus_240930.csv',
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_6_240930.csv',
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_7_240930.csv',
        ],

        // People rather than registered businesses, usually at a home address: never screened.
        'individual_types' => [
            'Sole Proprietorship',
            'Self-Employed Individuals',
            'Independent Contractors',
            'Qualified Joint-Venture (spouses)',
        ],
    ],

    'usaspending' => [
        'url' => 'https://api.usaspending.gov/api/v2',
        // How far back federal contracts and grants count.
        'years' => 5,
    ],

    'geocoder_url' => 'https://geocoding.geo.census.gov/geocoder/locations/addressbatch',

    'county_outline_url' => 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/State_County/MapServer/1/query',

];
