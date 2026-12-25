# IC Alternate Discovery — implementation plan

## Product decision

Chipaxia combines engineering comparison and commercial sourcing. The first supported domain is integrated circuits (ICs). Discovery is automatic; publication as a verified replacement remains a human engineering decision.

## Current implementation slice

- Adds an alternate_candidates queue separate from published replacements.
- Ranks catalog ICs sharing a category using package and normalized specification matches.
- Stores matched, different, and unknown specification keys for review.
- Exposes an Artisan command: php artisan chipaxia:discover-ic-alternates.
- Supports a single exact MPN with --part=MPN.
- Never creates a verified replacement and never claims pin compatibility because the current catalog has no pin-level data.

## Scoring (discovery ranking only)

- 30 points: same catalog category.
- 25 points: exact package string match where both package values are known.
- Up to 45 points: proportion of comparable specification keys with exact normalized value matches.
- Candidates below 25 points are omitted.

This score is a retrieval/ranking heuristic, not a probability of electrical compatibility. Missing specifications are recorded as unknown, not treated as matches. Numeric ranges and units are not yet semantically normalized.

## Next engineering milestones

1. Add category-specific IC schemas (MCU, memory, analog, logic, power, interface, RF, clock).
2. Ingest manufacturer datasheets and preserve URL, revision, page and extracted evidence.
3. Add pin tables and pin-function comparison; require explicit evidence for every pin.
4. Add category-specific electrical checks (absolute maximum ratings, operating ranges, timing, drive, thermal and interface constraints).
5. Add a review UI for candidate approval/rejection and only then create a Replacement.
6. Enrich approved candidates with live distributor stock, price, MOQ, lead time and date-code/condition data.
7. Add provider adapters for manufacturer cross-reference sources and authorized distributor APIs; respect licensing, quotas and redistribution terms.

## Safety and data integrity rules

- AI/extraction may propose values but cannot certify them.
- A candidate with missing pinout evidence cannot be classified as a verified drop-in.
- Conflicting or missing critical electrical values must block verified status.
- Keep source provenance and datasheet revision for every technical claim.
- Keep commercial availability separate from technical compatibility.
- Existing replacements remain the published cross-reference surface; candidate discovery must not silently publish into it.

## Operations

Targeted discovery:
    php artisan chipaxia:discover-ic-alternates --part=LM358

Catalog discovery:
    php artisan chipaxia:discover-ic-alternates --limit=200
