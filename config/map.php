<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Home Region
    |--------------------------------------------------------------------------
    |
    | Where maps open, and what "back to the region" returns to, until a
    | member picks their own area. The default frames Metro Detroit: Wayne,
    | Oakland and Macomb counties. New businesses default to its state.
    |
    */

    'home' => [
        'name' => env('MAP_HOME_NAME', 'Metro Detroit'),
        'state' => env('MAP_HOME_STATE', 'MI'),
        'bounds' => [
            'south' => (float) env('MAP_HOME_SOUTH', 42.02),
            'west' => (float) env('MAP_HOME_WEST', -83.69),
            'north' => (float) env('MAP_HOME_NORTH', 42.90),
            'east' => (float) env('MAP_HOME_EAST', -82.70),
        ],
    ],

];
