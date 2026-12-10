export type Option<T extends string = string> = {
    value: T;
    label: string;
};

export type MapBounds = {
    south: number;
    west: number;
    north: number;
    east: number;
};

/** The region maps open on until a member picks their own area, e.g. Metro Detroit. */
export type HomeRegion = {
    name: string;
    /** Two-letter code; new businesses default to it. */
    state: string;
    bounds: MapBounds;
};

export type ProposalStatus = 'proposed' | 'active' | 'rejected' | 'archived';
export type AnalysisStatus = 'queued' | 'running' | 'completed' | 'failed';
export type FindingStatus = 'pending' | 'escalated' | 'dismissed';
export type Verdict =
    | 'supported'
    | 'partly_supported'
    | 'inconclusive'
    | 'unsupported'
    | 'contradicted';
export type ClaimStatus = 'confirmed' | 'unconfirmed' | 'incorrect';

export type Vector = {
    id: number;
    title: string;
    category: Option;
    /** Set when the pattern only applies to targets in one state. */
    state: Option | null;
    summary: string;
    description: string;
    indicators: string[];
    data_sources: string[];
    status: Option<ProposalStatus>;
    votes_count: number;
    has_voted: boolean;
    creator: string | null;
    created_at: string | null;
};

export type Target = {
    id: number;
    name: string;
    type: Option;
    region: string | null;
    state: Option | null;
    description: string | null;
    website: string | null;
    latitude: number | null;
    longitude: number | null;
    status: Option<ProposalStatus>;
    votes_count: number;
    has_voted: boolean;
    creator: string | null;
    created_at: string | null;
};

/** A search queued or running at a place on the map. */
export type MapSearch = {
    id: number;
    status: 'queued' | 'running';
    vector: { id: number; title: string } | null;
    created_at: string | null;
    started_at: string | null;
};

/** A target on the map. Activity is null for members who can't see analyses. */
export type MapPlace = {
    id: number;
    name: string;
    type: Option;
    region: string | null;
    /** Postal code, e.g. MI. */
    state: string | null;
    latitude: number | null;
    longitude: number | null;
    votes_count: number;
    running_count: number | null;
    findings_count: number | null;
    max_risk_score: number | null;
    /** When the newest open lead here was found. */
    latest_lead_at: string | null;
    searches: MapSearch[] | null;
    leads: { id: number; title: string; risk_score: number }[] | null;
    /** Vectors with open leads here. */
    patterns: { id: number; title: string }[] | null;
};

/** Two places whose open leads name the same people or organizations. */
export type MapLink = {
    source: number;
    target: number;
    names: string[];
    count: number;
};

/** A search started or an open lead found, for replaying the map over time. */
export type MapTimelineEvent = {
    kind: 'search' | 'lead';
    target_id: number;
    at: string;
    risk_score: number | null;
};

/**
 * The map's replay history: events since `from`, oldest first, and each place's open leads from before
 * `from`, so a replay starts from the right counts.
 */
export type MapHistory = {
    from: string;
    events: MapTimelineEvent[];
    before: { target_id: number; leads: number; top: number }[];
};

/** A search update or new open lead in the map's live feed. */
export type MapEvent = {
    key: string;
    kind: AnalysisStatus | 'lead';
    at: string | null;
    target: { id: number; name: string } | null;
    vector: string | null;
    analysis_id: number;
    finding: { id: number; title: string; risk_score: number } | null;
    findings_count: number | null;
};

export type Analysis = {
    id: number;
    status: Option<AnalysisStatus>;
    model: string | null;
    summary: string | null;
    error: string | null;
    usage: Record<string, number> | null;
    vector: { id: number; title: string } | null;
    target: { id: number; name: string } | null;
    requester: string | null;
    findings_count: number | null;
    max_risk_score: number | null;
    created_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    cooldown_until: string | null;
};

export type Evidence = {
    description: string;
    url: string | null;
};

export type Finding = {
    id: number;
    analysis_id: number;
    title: string;
    summary: string;
    rationale: string;
    risk_score: number;
    confidence: Option;
    entities: string[];
    evidence: Evidence[];
    next_steps: string[];
    status: Option<FindingStatus>;
    review_notes: string | null;
    reviewer: string | null;
    reviewed_at: string | null;
    vector: { id: number; title: string } | null;
    target: { id: number; name: string } | null;
    verification: Verification | null;
    created_at: string | null;
};

export type CheckedClaim = {
    claim: string;
    status: ClaimStatus;
    note: string;
    url: string | null;
};

/** The latest AI fact check of a finding. */
export type Verification = {
    id: number;
    status: Option<AnalysisStatus>;
    verdict: Option<Verdict> | null;
    summary: string | null;
    risk_score: number | null;
    confidence: Option | null;
    claims: CheckedClaim[];
    issues: string[];
    model: string | null;
    error: string | null;
    usage: Record<string, number> | null;
    created_at: string | null;
    completed_at: string | null;
};

export type ReferenceSource = {
    id: number;
    title: string;
    url: string;
    description: string | null;
    /** Set on catalog datasets that only apply to targets in one state. */
    state: Option | null;
    origin: Option<'catalog' | 'member' | 'analysis'>;
    verified: boolean;
    analysis_id: number | null;
    last_seen_at: string | null;
};

export type PickerOption = {
    id: number;
    label: string;
    votes_count: number;
    /** Postal code of the vector's or target's state; null for national vectors. */
    state: string | null;
};

export type ProposalAbilities = {
    update: boolean;
    delete: boolean;
    moderate: boolean;
    vote: boolean;
    analyze: boolean;
    manageReferences?: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type MemberStatus = 'active' | 'banned';

export type Member = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    is_contributor: boolean;
    email_verified: boolean;
    banned_at: string | null;
    ban_reason: string | null;
    vectors_count: number;
    targets_count: number;
    votes_count: number;
    created_at: string | null;
    can_ban: boolean;
    can_manage_contributor: boolean;
};

export type BannedEmailDomain = {
    id: number;
    domain: string;
    reason: string | null;
    banned_by: string | null;
    created_at: string | null;
};

/** The map's Overview tab. Counts that are null are for reviewers only. */
export type PlatformOverview = {
    stats: {
        vectors: number;
        targets: number;
        proposals: number;
        pending_findings: number | null;
        high_risk_findings: number | null;
    };
    live: {
        places: number;
        searches: number | null;
        searched_places: number | null;
        new_leads: number | null;
    };
    proposedVectors: Vector[];
    proposedTargets: Target[];
    /** Flagged businesses members most want looked into. */
    wantedBusinesses: MapBusiness[];
    topFindings: Finding[];
    recentAnalyses: Analysis[];
};

/** A screening rule, with what the map says about it. */
export type ScreeningRuleDetail = {
    value: string;
    label: string;
    explanation: string;
    /** The catalog vector an analysis of a flagged business checks. */
    vector: string;
};

export type BusinessFlag = {
    rule: string;
    /** The numbers behind the flag, as sentences. */
    facts: string[];
};

export type BusinessOrigin = 'screening' | 'member' | 'research';

/** A business worth a look: flagged by screening, added by a member, or found by research. Money is in whole cents. */
export type MapBusiness = {
    id: number;
    name: string;
    origin: Option<BusinessOrigin>;
    address: string;
    city: string | null;
    state: string;
    zip5: string | null;
    latitude: number | null;
    longitude: number | null;
    flags: BusinessFlag[];
    ppp_cents: number;
    ppp_loans: number;
    federal_cents: number;
    votes_count: number;
    has_voted: boolean;
    target_id: number | null;
    /** Null for businesses that were never screened. */
    screened_at: string | null;
    /** Reviewers only, on the business list. */
    deep_dive?: { status: AnalysisStatus; risk_score: number | null } | null;
};

export type ScreenedAreaSummary = {
    name: string;
    state: string;
    businesses_checked: number;
    flagged: number;
    screened_at: string;
};

/** One screening of one county, started from the app. */
export type ScreeningRun = {
    id: number;
    county: string;
    state: string;
    county_fips: string;
    status: AnalysisStatus;
    stage: string | null;
    progress: number | null;
    error: string | null;
    result: { checked: number; flagged: number } | null;
    created_at: string | null;
    started_at: string | null;
    finished_at: string | null;
};

/** The flagged businesses in a map view, and whether the view was screened at all. */
export type BusinessView = {
    businesses: MapBusiness[];
    truncated: boolean;
    covered: boolean;
    areas: ScreenedAreaSummary[];
    /** Screenings in progress anywhere, and recent failures for admins. */
    runs: ScreeningRun[];
};

export type PppLoanRecord = {
    loan: string;
    draw: 'first' | 'second';
    amount_cents: number;
    jobs: number | null;
    approved: string;
    lender: string;
    forgiven_cents: number | null;
    naics: string | null;
};

export type FederalRecord = {
    recipient_id: string;
    uei: string | null;
    kind: 'contracts' | 'grants';
    amount_cents: number;
};

export type BusinessProfile = MapBusiness & {
    records: { ppp: PppLoanRecord[]; federal: FederalRecord[] };
    /** Why a member added it. */
    notes: string | null;
    adder: string | null;
};

export type LinkKind = 'person' | 'organization' | 'address';

/** A person, organization or address tied to a business, with the record it comes from. */
export type BusinessLink = {
    id: number;
    kind: Option<LinkKind>;
    role: string | null;
    name: string;
    street: string | null;
    city: string | null;
    state: string | null;
    zip5: string | null;
    detail: string | null;
    source_url: string | null;
    origin: Option<'research' | 'member'>;
    verified: boolean;
};

/** What a business's icon is drawn from. */
export type BusinessMarkData = {
    rules: string[];
    origin: BusinessOrigin;
};

/** Another business tied to this one, and why. */
export type LinkedBusiness = BusinessMarkData & {
    id: number;
    name: string;
    city: string | null;
    flag_count: number;
    reasons: string[];
    /** The links here the tie runs through; empty when it runs straight to this business. */
    via: number[];
};

/** Other businesses Aletheia holds at the same address or under the same name. */
export type BusinessMatches = {
    same_address: (BusinessMarkData & { id: number; name: string })[];
    same_name: (BusinessMarkData & {
        id: number;
        name: string;
        address: string;
        city: string | null;
    })[];
};

/** Federal awards to the business's name, looked up live. */
export type LiveAwards = {
    status: 'loaded' | 'failed';
    awards: {
        recipient_id: string;
        name: string;
        kind: string;
        amount_cents: number;
    }[];
};

export type BusinessLeadSummary = {
    id: number;
    title: string;
    risk_score: number;
};

/** Reviewers only: leads on the business's own target, and elsewhere that name it. */
export type BusinessLeads = {
    target: BusinessLeadSummary[];
    mentions: (BusinessLeadSummary & { target: string | null })[];
};

/** AI research into one business. */
export type DeepDive = {
    id: number;
    status: Option<AnalysisStatus>;
    summary: string | null;
    risk_score: number | null;
    concerns: { title: string; detail: string; url: string | null }[];
    model: string | null;
    error: string | null;
    cost_usd: number | null;
    web_searches: number | null;
    requester?: string | null;
    created_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    /** When it may run again, while a completed one cools down. */
    cooldown_until: string | null;
};
