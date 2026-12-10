<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A U.S. state or the District of Columbia, by postal code.
 */
enum UsState: string
{
    use HasOptions;

    /** Census FIPS codes, by postal code. */
    private const FIPS = [
        'AL' => '01', 'AK' => '02', 'AZ' => '04', 'AR' => '05', 'CA' => '06', 'CO' => '08', 'CT' => '09', 'DE' => '10',
        'DC' => '11', 'FL' => '12', 'GA' => '13', 'HI' => '15', 'ID' => '16', 'IL' => '17', 'IN' => '18', 'IA' => '19',
        'KS' => '20', 'KY' => '21', 'LA' => '22', 'ME' => '23', 'MD' => '24', 'MA' => '25', 'MI' => '26', 'MN' => '27',
        'MS' => '28', 'MO' => '29', 'MT' => '30', 'NE' => '31', 'NV' => '32', 'NH' => '33', 'NJ' => '34', 'NM' => '35',
        'NY' => '36', 'NC' => '37', 'ND' => '38', 'OH' => '39', 'OK' => '40', 'OR' => '41', 'PA' => '42', 'RI' => '44',
        'SC' => '45', 'SD' => '46', 'TN' => '47', 'TX' => '48', 'UT' => '49', 'VT' => '50', 'VA' => '51', 'WA' => '53',
        'WV' => '54', 'WI' => '55', 'WY' => '56',
    ];

    public function fips(): string
    {
        return self::FIPS[$this->value];
    }

    /**
     * The state with a Census FIPS code, or null for territories and unknown codes.
     */
    public static function fromFips(string $fips): ?self
    {
        $code = array_search($fips, self::FIPS, true);

        return $code === false ? null : self::from($code);
    }

    case Alabama = 'AL';
    case Alaska = 'AK';
    case Arizona = 'AZ';
    case Arkansas = 'AR';
    case California = 'CA';
    case Colorado = 'CO';
    case Connecticut = 'CT';
    case Delaware = 'DE';
    case DistrictOfColumbia = 'DC';
    case Florida = 'FL';
    case Georgia = 'GA';
    case Hawaii = 'HI';
    case Idaho = 'ID';
    case Illinois = 'IL';
    case Indiana = 'IN';
    case Iowa = 'IA';
    case Kansas = 'KS';
    case Kentucky = 'KY';
    case Louisiana = 'LA';
    case Maine = 'ME';
    case Maryland = 'MD';
    case Massachusetts = 'MA';
    case Michigan = 'MI';
    case Minnesota = 'MN';
    case Mississippi = 'MS';
    case Missouri = 'MO';
    case Montana = 'MT';
    case Nebraska = 'NE';
    case Nevada = 'NV';
    case NewHampshire = 'NH';
    case NewJersey = 'NJ';
    case NewMexico = 'NM';
    case NewYork = 'NY';
    case NorthCarolina = 'NC';
    case NorthDakota = 'ND';
    case Ohio = 'OH';
    case Oklahoma = 'OK';
    case Oregon = 'OR';
    case Pennsylvania = 'PA';
    case RhodeIsland = 'RI';
    case SouthCarolina = 'SC';
    case SouthDakota = 'SD';
    case Tennessee = 'TN';
    case Texas = 'TX';
    case Utah = 'UT';
    case Vermont = 'VT';
    case Virginia = 'VA';
    case Washington = 'WA';
    case WestVirginia = 'WV';
    case Wisconsin = 'WI';
    case Wyoming = 'WY';

    public function label(): string
    {
        return match ($this) {
            self::Alabama => 'Alabama',
            self::Alaska => 'Alaska',
            self::Arizona => 'Arizona',
            self::Arkansas => 'Arkansas',
            self::California => 'California',
            self::Colorado => 'Colorado',
            self::Connecticut => 'Connecticut',
            self::Delaware => 'Delaware',
            self::DistrictOfColumbia => 'District of Columbia',
            self::Florida => 'Florida',
            self::Georgia => 'Georgia',
            self::Hawaii => 'Hawaii',
            self::Idaho => 'Idaho',
            self::Illinois => 'Illinois',
            self::Indiana => 'Indiana',
            self::Iowa => 'Iowa',
            self::Kansas => 'Kansas',
            self::Kentucky => 'Kentucky',
            self::Louisiana => 'Louisiana',
            self::Maine => 'Maine',
            self::Maryland => 'Maryland',
            self::Massachusetts => 'Massachusetts',
            self::Michigan => 'Michigan',
            self::Minnesota => 'Minnesota',
            self::Mississippi => 'Mississippi',
            self::Missouri => 'Missouri',
            self::Montana => 'Montana',
            self::Nebraska => 'Nebraska',
            self::Nevada => 'Nevada',
            self::NewHampshire => 'New Hampshire',
            self::NewJersey => 'New Jersey',
            self::NewMexico => 'New Mexico',
            self::NewYork => 'New York',
            self::NorthCarolina => 'North Carolina',
            self::NorthDakota => 'North Dakota',
            self::Ohio => 'Ohio',
            self::Oklahoma => 'Oklahoma',
            self::Oregon => 'Oregon',
            self::Pennsylvania => 'Pennsylvania',
            self::RhodeIsland => 'Rhode Island',
            self::SouthCarolina => 'South Carolina',
            self::SouthDakota => 'South Dakota',
            self::Tennessee => 'Tennessee',
            self::Texas => 'Texas',
            self::Utah => 'Utah',
            self::Vermont => 'Vermont',
            self::Virginia => 'Virginia',
            self::Washington => 'Washington',
            self::WestVirginia => 'West Virginia',
            self::Wisconsin => 'Wisconsin',
            self::Wyoming => 'Wyoming',
        };
    }
}
