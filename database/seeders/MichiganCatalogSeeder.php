<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProposalStatus;
use App\Enums\ReferenceOrigin;
use App\Enums\UsState;
use App\Enums\VectorCategory;
use App\Models\ReferenceSource;
use App\Models\Vector;
use App\Services\Analysis\ReferenceLibrary;
use App\Services\Analysis\ReferenceLink;
use Illuminate\Database\Seeder;

/**
 * Michigan's public datasets and the fraud patterns that depend on its own laws and programs.
 * Both only reach analyses of targets in Michigan. Safe to re-run: vectors are matched by title
 * and datasets by URL, and only created when missing, so edits made in the app are kept.
 *
 * php artisan db:seed --class=MichiganCatalogSeeder
 */
class MichiganCatalogSeeder extends Seeder
{
    /**
     * Seed the Michigan catalog.
     */
    public function run(): void
    {
        foreach (self::vectors() as $vector) {
            Vector::firstOrCreate(
                ['title' => $vector['title']],
                [...$vector, 'state' => UsState::Michigan, 'status' => ProposalStatus::Active],
            );
        }

        foreach (self::sources() as $source) {
            $exists = ReferenceSource::query()
                ->whereNull('target_id')
                ->where('url_key', ReferenceLink::key($source['url']))
                ->exists();

            if (! $exists) {
                ReferenceSource::create([
                    ...$source,
                    'state' => UsState::Michigan,
                    'origin' => ReferenceOrigin::Catalog,
                    'verified_at' => now(),
                    'last_seen_at' => now(),
                ]);
            }
        }

        // Seeding may run with model events disabled, which skips the usual cache busting.
        app(ReferenceLibrary::class)->forget(null, UsState::Michigan);
    }

    /**
     * @return list<array{title: string, url: string, description: string}>
     */
    public static function sources(): array
    {
        return [
            [
                'title' => 'Michigan business entity search (MiBusiness Registry)',
                'url' => 'https://www.michigan.gov/corpentitysearch',
                'description' => 'Michigan corporations, LLCs and nonprofits: formation dates, status, resident agents and filing history.',
            ],
            [
                'title' => 'Michigan campaign finance disclosure',
                'url' => 'https://www.michigan.gov/sos/elections/disclosure/cfr',
                'description' => 'Contributions and spending by Michigan candidates, PACs and parties, searchable in the Michigan Transparency Network (MiTN).',
            ],
            [
                'title' => 'Michigan lobby disclosure',
                'url' => 'https://www.michigan.gov/sos/elections/disclosure/lobby',
                'description' => 'Registered lobbyists, who they work for and what they report spending, searchable in MiTN.',
            ],
            [
                'title' => 'State of Michigan payment search',
                'url' => 'https://sigmai.michigan.gov/EI360TransparencyApp/jsp/searchPayments',
                'description' => 'State payments to vendors by agency and date. Payroll, public assistance and other protected payments are left out.',
            ],
            [
                'title' => 'Michigan Office of the Auditor General',
                'url' => 'https://audgen.michigan.gov/complete-projects/',
                'description' => 'Audits of state agencies, programs and authorities, including Medicaid and unemployment insurance.',
            ],
            [
                'title' => 'Michigan Attorney General press releases',
                'url' => 'https://www.michigan.gov/ag/news/press-releases',
                'description' => 'State charges, pleas and settlements, including Medicaid, insurance and public corruption cases.',
            ],
            [
                'title' => 'U.S. Attorney, Eastern District of Michigan',
                'url' => 'https://www.justice.gov/usao-edmi/pr',
                'description' => 'Federal charges, pleas and sentences in Detroit, Flint, Bay City and the rest of eastern Michigan.',
            ],
            [
                'title' => 'U.S. Attorney, Western District of Michigan',
                'url' => 'https://www.justice.gov/usao-wdmi/pr',
                'description' => 'Federal charges, pleas and sentences in Grand Rapids, Kalamazoo, Lansing, Marquette and the rest of western Michigan.',
            ],
            [
                'title' => 'MDHHS List of Sanctioned Providers',
                'url' => 'https://www.michigan.gov/mdhhs/doing-business/providers/providers/billingreimbursement/list-of-sanctioned-providers',
                'description' => 'Providers barred from Michigan Medicaid, with the sanctioning authority, date and reason.',
            ],
            [
                'title' => 'Michigan Online Court Case Search',
                'url' => 'https://micourt.courts.michigan.gov/case-search/',
                'description' => 'Case records from participating Michigan trial courts.',
            ],
            [
                'title' => 'MI School Data',
                'url' => 'https://www.mischooldata.org/',
                'description' => 'Enrollment, staffing and finances for Michigan school districts and charter schools.',
            ],
            [
                'title' => 'MI Community Financial Dashboard',
                'url' => 'https://micommunityfinancials.michigan.gov/',
                'description' => 'Revenues, spending and debt of Michigan cities, villages, townships and counties, from the annual financial reports they file with Treasury.',
            ],
            [
                'title' => 'Michigan Cannabis Regulatory Agency',
                'url' => 'https://www.michigan.gov/cra',
                'description' => 'Marijuana business licensing in Michigan, including licensees with disciplinary actions.',
            ],
            [
                'title' => 'Detroit Open Data Portal',
                'url' => 'https://data.detroitmi.gov/',
                'description' => 'City of Detroit data such as parcels, property sales, blight violations and demolitions.',
            ],
            [
                'title' => 'Detroit Office of Inspector General reports',
                'url' => 'https://detroitmi.gov/how-do-i/find-information/inspector-general-reports',
                'description' => 'Investigations of fraud, waste and abuse by City of Detroit employees and contractors.',
            ],
            [
                'title' => 'Macomb County Open Data Portal',
                'url' => 'https://macomb-county-open-data-portal-mcmap.hub.arcgis.com/',
                'description' => 'Macomb County GIS data such as parcels, roads and community boundaries.',
            ],
        ];
    }

    /**
     * @return list<array{title: string, category: VectorCategory, summary: string, description: string, indicators: list<string>, data_sources: list<string>}>
     */
    public static function vectors(): array
    {
        return [
            [
                'title' => 'Michigan no-fault (PIP) medical, transport and attendant-care billing',
                'category' => VectorCategory::Healthcare,
                'summary' => 'Clinics, transport companies and attendant-care agencies bill auto insurers for crash-related care, rides or in-home help that was not needed, not given, or tied to staged crashes.',
                'description' => 'Michigan\'s no-fault law (chapter 31 of the Insurance Code of 1956, MCL 500.3101 and following) makes auto insurers pay personal injury protection (PIP) benefits for crash-related medical care, transportation and attendant care. Fraud rings stage or recruit crashes, steer claimants to related clinics, pharmacies, imaging centers and transport companies, and bill for treatment or round-the-clock attendant care that was never delivered. The 2019 reform (Public Acts 21 and 22 of 2019) capped what providers may charge at set percentages of Medicare rates (MCL 500.3157). The Department of Insurance and Financial Services Fraud Investigation Unit refers cases to the Attorney General.',
                'indicators' => [
                    'Clinics, transport and attendant-care companies that share owners, addresses or the same small pool of patients',
                    'Claimants sent by the same attorneys or recruiters to the same few providers',
                    'Round-the-clock attendant care billed for claimants who live alone or work',
                    'Providers charging the most allowed for nearly every patient and service',
                    'Many claims from crashes involving the same vehicles, drivers or witnesses',
                ],
                'data_sources' => [
                    'Michigan Attorney General and DIFS insurance fraud press releases',
                    'MiBusiness Registry entity and resident agent records',
                    'LARA health professional license and disciplinary records',
                    'No-fault provider lawsuits in Michigan circuit courts',
                    'U.S. Attorney for the Eastern District of Michigan press releases',
                ],
            ],
            [
                'title' => 'Home Help and behavioral health billing to Michigan Medicaid',
                'category' => VectorCategory::Healthcare,
                'summary' => 'Caregivers and providers bill Michigan Medicaid for Home Help hours, community mental health or autism services that were never delivered.',
                'description' => 'MDHHS pays individual caregivers and agencies through the Home Help program to help Medicaid beneficiaries at home, and pays for behavioral health and autism (applied behavior analysis) services through prepaid inpatient health plans (PIHPs) and community mental health services programs. Fraud includes timesheets for care that was not given, billing while the beneficiary was in a hospital or nursing home or after their death, and services billed under credentials the worker does not hold. False claims are crimes under Michigan\'s Medicaid False Claim Act (Act 72 of 1977, MCL 400.601 and following), and any person may bring a civil action in the state\'s name to recover the losses, and share in what is recovered, under MCL 400.610a.',
                'indicators' => [
                    'Home Help hours billed while the beneficiary was hospitalized, in a nursing home, or deceased',
                    'Visit-verification location data placing the caregiver elsewhere during billed hours',
                    'One caregiver billing full-time hours for several beneficiaries at once',
                    'Autism or behavioral therapy billed well above typical hours per child, or by unlicensed staff',
                    'Providers on the MDHHS sanctioned list, or newly formed under new names after a sanction',
                ],
                'data_sources' => [
                    'MDHHS List of Sanctioned Providers',
                    'Michigan Attorney General Health Care Fraud Division press releases',
                    'Michigan Office of the Auditor General audits of MDHHS programs',
                    'LARA license verification for behavior analysts and health professionals',
                    'HHS-OIG audits and the LEIE exclusion list',
                ],
            ],
            [
                'title' => 'Michigan unemployment claims through fictitious employers and stolen identities',
                'category' => VectorCategory::PayrollAndBenefits,
                'summary' => 'Michigan unemployment benefits paid on claims filed with stolen identities, approved by insiders, or backed by employers that exist only on paper.',
                'description' => 'The Unemployment Insurance Agency pays claims under the Michigan Employment Security Act (Act 1 of 1936, Extra Session), which sets fraud penalties in MCL 421.54. Pandemic-era federal programs drew organized schemes: claims filed with stolen identities, insiders approving claims for kickbacks, and fictitious employers registered to report wages for fake workers who then claim benefits.',
                'indicators' => [
                    'Many claims paid to one address, bank account or prepaid card',
                    'Employer accounts reporting wages for workers who all file claims soon after',
                    'Employers registered just before reporting wages, with no other business footprint',
                    'Claims approved by the same staff member despite identity verification flags',
                    'Claimants who were incarcerated, deceased, or working elsewhere during the claim',
                ],
                'data_sources' => [
                    'Michigan Office of the Auditor General audits of the Unemployment Insurance Agency',
                    'U.S. Attorney press releases for the Eastern and Western Districts of Michigan',
                    'U.S. Department of Labor OIG reports',
                    'MiBusiness Registry entity records',
                    'Michigan Attorney General press releases',
                ],
            ],
            [
                'title' => 'Pay-to-play in state and municipal cannabis licensing',
                'category' => VectorCategory::ConflictOfInterest,
                'summary' => 'Marijuana business licenses, which cities and townships may cap, go to applicants who pay or are connected to the officials who score and approve them.',
                'description' => 'Michigan licenses medical marijuana facilities under the Medical Marihuana Facilities Licensing Act (Act 281 of 2016) and adult-use businesses under the Michigan Regulation and Taxation of Marihuana Act (Initiated Law 1 of 2018), through the Cannabis Regulatory Agency. A medical facility needs a municipal ordinance that allows it, and a municipality may ban or cap adult-use businesses, choosing among applicants by a competitive process when it caps them (MCL 333.27956 and 333.27959). That scarcity invites bribes, campaign contributions or hidden ownership stakes for licensing officials, local officials or their associates, and consultants who promise approvals.',
                'indicators' => [
                    'Winning applicants linked to officials, their relatives or their campaign donors',
                    'Scoring changed, waived or overridden for particular applicants',
                    'Consultants or lobbyists tied to officials representing several winning applicants',
                    'Ownership changes soon after a license is awarded to a newly formed entity',
                    'Officials receiving loans, gifts or payments from applicants',
                ],
                'data_sources' => [
                    'Cannabis Regulatory Agency licensee lists and disciplinary actions',
                    'Municipal license scoring results, council minutes and lawsuits by rejected applicants',
                    'Michigan campaign finance and lobby disclosures (MiTN)',
                    'MiBusiness Registry entity and officer records',
                    'U.S. Attorney and Michigan Attorney General press releases',
                ],
            ],
            [
                'title' => 'Blight demolition and land bank property steering',
                'category' => VectorCategory::Procurement,
                'summary' => 'Demolition contracts and land bank property sales go to favored firms and buyers through rigged bids, inflated costs or insider deals.',
                'description' => 'Michigan cities and counties clear blighted property through demolition programs, some paid with federal funds such as the Hardest Hit Fund, and through land banks created under the Land Bank Fast Track Act (Act 258 of 2003) that acquire, hold and sell tax-foreclosed parcels. Fraud includes contractors sharing bids or pricing, inflated charges for abatement and backfill, payments for work not done, and land bank parcels sold cheaply to insiders, connected buyers or speculators who ignore the sale terms.',
                'indicators' => [
                    'A few contractors winning most demolition work, with bids clustered or rotated',
                    'Costs per demolition far above comparable programs, or change orders after award',
                    'Payments for demolition, abatement or backfill missing from permit or inspection records',
                    'Land bank parcels sold below market to employees, officials, relatives or repeat buyers',
                    'Buyers who miss rehabilitation terms but keep buying',
                ],
                'data_sources' => [
                    'Detroit Open Data Portal demolition, permit and parcel data',
                    'Detroit Office of Inspector General reports',
                    'County and city land bank sale records',
                    'SIGTARP reports on the Hardest Hit Fund',
                    'Register of deeds and county property records',
                ],
            ],
            [
                'title' => 'Charter school management companies dealing with related parties',
                'category' => VectorCategory::ConflictOfInterest,
                'summary' => 'A charter school\'s management company or its owners profit from leases, services or purchases the school pays for, with little oversight from the board or authorizer.',
                'description' => 'Michigan public school academies are created under part 6A of the Revised School Code (Act 451 of 1976, MCL 380.501 and following) and funded mainly by state per-pupil aid. Many contract with education management organizations that hire staff and run operations. Public money can flow to entities the management company or its owners control, through above-market building leases, services or supplies, while the school board and its authorizer (a state public university, community college, intermediate school district or school district) do not test the prices or get the records they need.',
                'indicators' => [
                    'The school leases its building from an entity tied to its management company or founders',
                    'Rent or management fees taking a much larger share of state aid than at similar schools',
                    'Board members appointed or replaced at the management company\'s request',
                    'The management company refusing to disclose how it spends school money',
                    'Property bought with school payments ending up owned by the management company',
                ],
                'data_sources' => [
                    'MI School Data enrollment and finance reports',
                    'Charter school audited financial statements and authorizer oversight reports',
                    'Michigan Department of Education public school academy records',
                    'County register of deeds and property records',
                    'MiBusiness Registry entity records',
                ],
            ],
        ];
    }
}
