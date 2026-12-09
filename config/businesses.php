<?php

declare(strict_types=1);

/*
 * Screening businesses against fraud-vector patterns, county by county. The datasets are read as
 * streams and screened in memory; only businesses that match a rule are stored.
 *
 * php artisan aletheia:screen-businesses --area=wayne --area=oakland
 */
return [

    // Counties to screen, by key: Metro Detroit's three. `ppp_county` is the county name as the
    // PPP data spells it.
    'areas' => [
        'macomb' => [
            'name' => 'Macomb',
            'state' => 'MI',
            'state_fips' => '26',
            'county_fips' => '099',
            'ppp_county' => 'MACOMB',
        ],
        'oakland' => [
            'name' => 'Oakland',
            'state' => 'MI',
            'state_fips' => '26',
            'county_fips' => '125',
            'ppp_county' => 'OAKLAND',
        ],
        'wayne' => [
            'name' => 'Wayne',
            'state' => 'MI',
            'state_fips' => '26',
            'county_fips' => '163',
            'ppp_county' => 'WAYNE',
        ],
    ],

    'ppp' => [
        // SBA's final loan-level PPP files (2024-09-30), each with the first and last state code it
        // holds. The up-to-$150k files are sorted by state; the $150k-and-up file holds every state.
        'files' => [
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_150k_plus_240930.csv' => null,
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_1_240930.csv' => ['', 'CA'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_2_240930.csv' => ['CA', 'CT'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_3_240930.csv' => ['CT', 'FL'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_4_240930.csv' => ['FL', 'ID'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_5_240930.csv' => ['ID', 'KY'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_6_240930.csv' => ['KY', 'MI'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_7_240930.csv' => ['MI', 'ND'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_8_240930.csv' => ['ND', 'NY'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_9_240930.csv' => ['NY', 'OR'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_10_240930.csv' => ['OR', 'TX'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_11_240930.csv' => ['TX', 'VA'],
            'https://data.sba.gov/sites/default/files/distribution/SBA-OCA-2022-07-001/public_up_to_150k_12_240930.csv' => ['VA', 'WY'],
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

    // One address at a time, for businesses added by hand.
    'geocoder_address_url' => 'https://geocoding.geo.census.gov/geocoder/locations/address',

    'county_outline_url' => 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/State_County/MapServer/1/query',

];
