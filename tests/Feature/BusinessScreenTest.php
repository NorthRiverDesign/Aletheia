<?php

use App\Enums\AnalysisStatus;
use App\Enums\BusinessOrigin;
use App\Enums\ScreeningRule;
use App\Enums\UsState;
use App\Jobs\ScreenCounty;
use App\Models\Business;
use App\Models\DeepDive;
use App\Models\ScreenedArea;
use App\Models\ScreeningRun;
use App\Models\Target;
use App\Models\User;
use App\Models\Vote;
use App\Services\Businesses\BusinessScreen;
use App\Services\Businesses\DatasetUnreadable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const PPP_HEADER = 'LoanNumber,DateApproved,SBAOfficeCode,ProcessingMethod,BorrowerName,BorrowerAddress,BorrowerCity,BorrowerState,BorrowerZip,LoanStatusDate,LoanStatus,Term,SBAGuarantyPercentage,InitialApprovalAmount,CurrentApprovalAmount,UndisbursedAmount,FranchiseName,ServicingLenderLocationID,ServicingLenderName,ServicingLenderAddress,ServicingLenderCity,ServicingLenderState,ServicingLenderZip,RuralUrbanIndicator,HubzoneIndicator,LMIIndicator,BusinessAgeDescription,ProjectCity,ProjectCountyName,ProjectState,ProjectZip,CD,JobsReported,NAICSCode,Race,Ethnicity,UTILITIES_PROCEED,PAYROLL_PROCEED,MORTGAGE_INTEREST_PROCEED,RENT_PROCEED,REFINANCE_EIDL_PROCEED,HEALTH_CARE_PROCEED,DEBT_INTEREST_PROCEED,BusinessType,OriginatingLenderLocationID,OriginatingLender,OriginatingLenderCity,OriginatingLenderState,Gender,Veteran,NonProfit,ForgivenessAmount,ForgivenessDate';

beforeEach(function () {
    $this->area = config('businesses.areas.macomb');
});

function pppRow(array $overrides = []): array
{
    return [
        'LoanNumber' => fake()->unique()->numerify('##########'),
        'DateApproved' => '05/01/2020',
        'ProcessingMethod' => 'PPP',
        'BorrowerName' => 'Steady Tool LLC',
        'BorrowerAddress' => '5 Elm St',
        'BorrowerCity' => 'Warren',
        'BorrowerState' => 'MI',
        'BorrowerZip' => '48093-1234',
        'CurrentApprovalAmount' => '50000.00',
        'ServicingLenderName' => 'Example Bank',
        'ProjectCountyName' => 'MACOMB',
        'ProjectState' => 'MI',
        'JobsReported' => '10',
        'NAICSCode' => '332710',
        'BusinessType' => 'Limited  Liability Company(LLC)',
        'ForgivenessAmount' => '50412.33',
        ...$overrides,
    ];
}

/**
 * A PPP file in the dataset's own Windows-1252 encoding. It is a temporary file that PHP deletes
 * when the test run ends.
 */
function pppFile(array $rows, string $header = PPP_HEADER): string
{
    static $open = [];

    $columns = explode(',', $header);
    $lines = [$header];

    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn (string $column) => '"'.str_replace('"', '""', $row[$column] ?? '').'"', $columns));
    }

    $file = tmpfile();
    fwrite($file, mb_convert_encoding(implode("\r\n", $lines)."\r\n", 'Windows-1252', 'UTF-8'));
    fflush($file);
    $open[] = $file;

    return stream_get_meta_data($file)['uri'];
}

/**
 * USAspending, the Census geocoder and TIGERweb, answering from the given recipients. Streets
 * listed in $unmatched get no map point.
 */
function fakeScreeningServices(array $recipients = [], array $unmatched = [], ?string $geocoderBody = null): void
{
    Http::preventStrayRequests();

    Http::fake([
        'api.usaspending.gov/api/v2/search/*' => function (Request $request) use ($recipients) {
            $kind = in_array('A', $request['filters']['award_type_codes'], true) ? 'contracts' : 'grants';

            return Http::response([
                'results' => array_values(array_map(
                    fn (array $recipient) => ['amount' => $recipient['amount'], 'recipient_id' => $recipient['id'], 'name' => $recipient['name'], 'uei' => null],
                    array_filter($recipients, fn (array $recipient) => $recipient['kind'] === $kind),
                )),
                'page_metadata' => ['hasNext' => false],
            ]);
        },
        'api.usaspending.gov/api/v2/recipient/*' => function (Request $request) use ($recipients) {
            $recipient = collect($recipients)->firstWhere('id', basename(rtrim((string) parse_url($request->url(), PHP_URL_PATH), '/')));

            return Http::response(['location' => ['address_line1' => $recipient['street'], 'city_name' => 'STERLING HEIGHTS', 'zip' => '48310']]);
        },
        'geocoding.geo.census.gov/*' => function (Request $request) use ($unmatched, $geocoderBody) {
            if ($geocoderBody !== null) {
                return Http::response($geocoderBody);
            }

            $upload = collect($request->data())->firstWhere('name', 'addressFile')['contents'];
            $answers = [];

            foreach (array_filter(explode("\n", trim($upload))) as $i => $line) {
                [$id, $street] = str_getcsv($line, ',', '"', '');
                $answers[] = in_array($street, $unmatched, true)
                    ? "\"{$id}\",\"{$street}\",\"No_Match\""
                    : "\"{$id}\",\"{$street}\",\"Match\",\"Exact\",\"{$street}\",\"-82.9{$i},42.6{$i}\",\"1\",\"L\"";
            }

            return Http::response(implode("\n", $answers));
        },
        'tigerweb.geo.census.gov/*' => Http::response(['extent' => ['xmin' => -83.102891, 'ymin' => 42.447055, 'xmax' => -82.705966, 'ymax' => 42.897541]]),
    ]);
}

function macombRecipients(): array
{
    return [
        ['id' => 'aaa-C', 'name' => 'Front One LLC', 'street' => '9 Industrial Dr', 'kind' => 'contracts', 'amount' => 125000.55],
        ['id' => 'bbb-C', 'name' => 'Front Two LLC', 'street' => '9 Industrial Drive', 'kind' => 'grants', 'amount' => 40000],
        ['id' => 'ccc-C', 'name' => 'Solo Corp', 'street' => '12 Other Rd', 'kind' => 'contracts', 'amount' => 900000],
    ];
}

function macombLoans(): array
{
    return [
        pppRow(['LoanNumber' => '1111111111', 'BorrowerName' => 'Café – Bistro LLC', 'BorrowerAddress' => '100 Hall Rd', 'CurrentApprovalAmount' => '90000.00', 'JobsReported' => '1', 'ForgivenessAmount' => '90500.25']),
        pppRow(['BorrowerName' => 'Jane Doe', 'BorrowerAddress' => '7 Home St', 'CurrentApprovalAmount' => '90000.00', 'JobsReported' => '1', 'BusinessType' => 'Sole Proprietorship']),
        pppRow(['BorrowerName' => 'Detroit Outsized LLC', 'BorrowerAddress' => '1 Woodward Ave', 'CurrentApprovalAmount' => '90000.00', 'JobsReported' => '1', 'ProjectCountyName' => 'WAYNE']),
        pppRow(),
        pppRow(['BorrowerName' => 'Alpha LLC', 'BorrowerAddress' => '200 Shell Ave Ste 1']),
        pppRow(['BorrowerName' => 'Beta Inc', 'BorrowerAddress' => '200 Shell Avenue Suite 1']),
        pppRow(['BorrowerName' => 'Gamma Corp', 'BorrowerAddress' => '200 Shell Ave #1']),
        pppRow(['BorrowerName' => 'Delta LLC', 'BorrowerAddress' => '200 Shell Ave Ste 1']),
        pppRow(['BorrowerName' => 'Epsilon LLC', 'BorrowerAddress' => '200 Shell Ave Ste 1']),
        pppRow(['BorrowerName' => 'Zeta LLC', 'BorrowerAddress' => '200 Shell Ave Ste 1']),
    ];
}

test('only businesses that match a rule are stored, with the facts their flags rest on', function () {
    fakeScreeningServices(macombRecipients(), unmatched: ['200 Shell Ave #1']);

    $result = app(BusinessScreen::class)->run($this->area, [pppFile(macombLoans())]);

    expect($result)->toMatchArray(['checked' => 11, 'flagged' => 9, 'placed' => 8, 'unplaced' => 1, 'removed' => 0])
        ->and(Business::pluck('name')->sort()->values()->all())
        ->toBe(['Alpha LLC', 'Beta Inc', 'Café – Bistro LLC', 'Delta LLC', 'Epsilon LLC', 'Front One LLC', 'Front Two LLC', 'Gamma Corp', 'Zeta LLC']);

    $cafe = Business::where('name', 'Café – Bistro LLC')->sole();
    expect($cafe)
        ->state->toBe(UsState::Michigan)
        ->county_fips->toBe('099')
        ->zip5->toBe('48093')
        ->latitude->not->toBeNull()
        ->flag_count->toBe(1)
        ->and($cafe->records['ppp'])->toBe([[
            'loan' => '1111111111',
            'draw' => 'first',
            'amount_cents' => 9_000_000,
            'jobs' => 1,
            'approved' => '2020-05-01',
            'lender' => 'Example Bank',
            'forgiven_cents' => 9_050_025,
            'naics' => '332710',
        ]])
        ->and($cafe->flags)->toBe([[
            'rule' => ScreeningRule::PppOverPayrollCap->value,
            'loans' => [['loan' => '1111111111', 'amount_cents' => 9_000_000, 'jobs' => 1, 'per_job_cents' => 9_000_000, 'limit_cents' => 3_125_000]],
        ]]);

    expect(Business::where('name', 'Gamma Corp')->sole()->latitude)->toBeNull()
        ->and(Business::where('name', 'Front One LLC')->sole()->records['federal'][0])
        ->toBe(['recipient_id' => 'aaa-C', 'uei' => null, 'kind' => 'contracts', 'amount_cents' => 12_500_055])
        ->and(ScreenedArea::sole())
        ->name->toBe('Macomb')
        ->businesses_checked->toBe(11)
        ->flagged->toBe(9)
        ->north->toBe(42.897541);
});

test('a rerun drops businesses that no longer match, but keeps one under investigation', function () {
    fakeScreeningServices(macombRecipients());
    $screen = app(BusinessScreen::class);
    $screen->run($this->area, [pppFile(macombLoans())]);

    $alpha = Business::where('name', 'Alpha LLC')->sole();
    $alpha->update(['target_id' => Target::factory()->create()->id]);
    $alpha->toggleVoteFrom(User::factory()->create());
    Business::where('name', 'Beta Inc')->sole()->toggleVoteFrom(User::factory()->create());

    $geocodedBefore = count(Http::recorded(fn (Request $request) => str_contains($request->url(), 'geocoding')));

    // Alpha's neighbors are gone from the new data, so the shared address no longer holds.
    $result = $screen->run($this->area, [pppFile([macombLoans()[0], pppRow(), pppRow(['BorrowerName' => 'Alpha LLC', 'BorrowerAddress' => '200 Shell Ave Ste 1'])])]);

    expect($result)->toMatchArray(['flagged' => 3, 'removed' => 5, 'kept' => 1])
        ->and(Business::pluck('name')->sort()->values()->all())->toBe(['Alpha LLC', 'Café – Bistro LLC', 'Front One LLC', 'Front Two LLC'])
        ->and($alpha->fresh())->flags->toBe([])->flag_count->toBe(0)->target_id->not->toBeNull()
        ->and(ScreenedArea::sole()->flagged)->toBe(3)
        ->and(Vote::count())->toBe(1)
        ->and($alpha->fresh()->votes_count)->toBe(1);

    // Businesses already placed keep their points instead of going back to the geocoder.
    expect(count(Http::recorded(fn (Request $request) => str_contains($request->url(), 'geocoding'))))->toBe($geocodedBefore);
});

test('a rerun never removes businesses members added or research found, or ones researched', function () {
    fakeScreeningServices(macombRecipients());
    $screen = app(BusinessScreen::class);
    $screen->run($this->area, [pppFile(macombLoans())]);

    $researched = Business::where('name', 'Beta Inc')->sole();
    DeepDive::factory()->for($researched)->create();
    $added = Business::factory()->create(['name' => 'MEMBER TIP LLC', 'origin' => BusinessOrigin::Member, 'county_fips' => $this->area['county_fips'], 'flags' => [], 'flag_count' => 0]);
    $found = Business::factory()->create(['name' => 'FOUND BY AI LLC', 'origin' => BusinessOrigin::Research, 'county_fips' => $this->area['county_fips'], 'flags' => [], 'flag_count' => 0]);

    $result = $screen->run($this->area, [pppFile([macombLoans()[0]])]);

    expect($result['kept'])->toBe(1)
        ->and($researched->fresh())->flags->toBe([])->rules->toBe([])->flag_count->toBe(0)
        ->and($added->fresh())->not->toBeNull()
        ->and($found->fresh())->not->toBeNull();
});

test('a screening run from the app screens its county, reports progress and prunes older runs', function () {
    fakeScreeningServices(macombRecipients());
    $file = pppFile(macombLoans());
    config(['businesses.ppp.files' => [$file => null]]);
    $old = ScreeningRun::factory()->create(['status' => AnalysisStatus::Failed, 'finished_at' => now()->subDay()]);
    $run = ScreeningRun::factory()->create();

    ScreenCounty::dispatchSync($run);

    expect($run->refresh())
        ->status->toBe(AnalysisStatus::Completed)
        ->progress->toBe(100)
        ->stage->toBeNull()
        ->and($run->result['flagged'])->toBeGreaterThan(0)
        ->and(ScreenedArea::sole()->name)->toBe('Macomb')
        ->and(ScreeningRun::find($old->id))->toBeNull();
});

test('a failed screening run records why', function () {
    fakeScreeningServices(macombRecipients());
    config(['businesses.ppp.files' => [pppFile(macombLoans(), 'Not,The,Right,Header') => null]]);
    $run = ScreeningRun::factory()->create();

    try {
        ScreenCounty::dispatchSync($run);
    } catch (DatasetUnreadable $exception) {
        (new ScreenCounty($run))->failed($exception);
    }

    expect($run->refresh())->status->toBe(AnalysisStatus::Failed)->error->toContain('missing columns');
});

test('a file that changed shape stops the run before anything is touched', function () {
    fakeScreeningServices();
    $existing = Business::factory()->create();

    expect(fn () => app(BusinessScreen::class)->run($this->area, [pppFile([pppRow()], str_replace(',ProjectCountyName', '', PPP_HEADER))]))
        ->toThrow(DatasetUnreadable::class, 'missing columns: ProjectCountyName');

    expect(Business::sole()->is($existing))->toBeTrue();
});

test('a download that ends early stops the run', function () {
    fakeScreeningServices();
    config(['businesses.ppp.files' => ['https://data.sba.gov/files/ppp.csv' => null]]);
    Http::fake(['data.sba.gov/*' => Http::response(PPP_HEADER."\r\n", 200, ['Content-Length' => '900000'])]);

    expect(fn () => app(BusinessScreen::class)->run($this->area))
        ->toThrow(DatasetUnreadable::class, 'ended after');
});

test('a geocoder outage stops the run instead of saving businesses without pins', function () {
    fakeScreeningServices(geocoderBody: '<html>Service unavailable</html>');
    $existing = Business::factory()->create();

    expect(fn () => app(BusinessScreen::class)->run($this->area, [pppFile(macombLoans())]))
        ->toThrow(DatasetUnreadable::class, 'did not answer');

    expect(Business::sole()->is($existing))->toBeTrue();
});

test('the command screens the chosen area and reports what it found', function () {
    fakeScreeningServices(macombRecipients());

    $this->artisan('aletheia:screen-businesses', ['--area' => ['macomb'], '--file' => [pppFile(macombLoans())]])
        ->expectsOutputToContain('Screening Macomb')
        ->assertSuccessful();

    expect(Business::count())->toBe(9);

    $this->artisan('aletheia:screen-businesses', ['--area' => ['atlantis']])
        ->expectsOutputToContain('Unknown area: atlantis')
        ->assertFailed();
});
