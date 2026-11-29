<?php

namespace App\Services;

use App\Constants\MagaraoBarangays;
use App\Models\Application;
use Illuminate\Support\Facades\Storage;

class IntakeAutomationService
{
    public function __construct(
        private readonly DocumentStorageService $documents,
        private readonly DuplicatePropertyDetectionService $duplicates,
    ) {}

    /**
     * Run automated pre-intake screening on an application:
     * 1. Duplicate Property / Prior Record scan (PIN, Title, ARP, Survey, Lot/Block)
     * 2. Required & Rejected Document completeness check
     * 3. Document File Integrity & Cross-Slot SHA-256 Duplicate File check
     * 4. Core Property, Location, Boundary & Taxpayer completeness check
     * 5. Tax Exemption Claim flag check (exemption claims require manual review before auto-forward)
     *
     * @return array{
     *     verdict: string,
     *     score: int,
     *     autoPriorCheckPassed: bool,
     *     canFastTrack: bool,
     *     canAutoForward: bool,
     *     summary: string,
     *     checks: array<int, array{key: string, status: string, label: string, detail: string}>,
     *     duplicateFilePairs: array<int, array{hash: string, types: array<int, string>}>,
     *     duplicateMatches: array<int, array<string, mixed>>
     * }
     */
    public function screen(Application $application): array
    {
        $application->loadMissing(['taxpayer', 'propertyDetail', 'location', 'technicalData', 'currentDocuments']);

        $checks = [];
        $hasFail = false;
        $hasWarn = false;

        // 1. Duplicate Property / Prior Record Detection
        $dupCheck = $this->duplicates->checkApplication($application);
        $hasBlockingDup = (bool) ($dupCheck['hasBlocking'] ?? false);
        $hasWarningDup = (bool) ($dupCheck['hasWarnings'] ?? false);
        $dupMatches = $dupCheck['matches'] ?? [];

        if ($hasBlockingDup) {
            $hasFail = true;
            $first = collect($dupMatches)->firstWhere('severity', 'blocking');
            $checks[] = [
                'key' => 'duplicate_property',
                'status' => 'fail',
                'label' => 'Prior Record & Duplicate Check',
                'detail' => $first['message'] ?? 'Blocking duplicate PIN or Title conflict detected.',
            ];
        } elseif ($hasWarningDup) {
            $hasWarn = true;
            $count = count($dupMatches);
            $checks[] = [
                'key' => 'duplicate_property',
                'status' => 'warn',
                'label' => 'Prior Record & Duplicate Check',
                'detail' => "{$count} potential prior-record similarity warning(s) found. Verify against existing records.",
            ];
        } else {
            $checks[] = [
                'key' => 'duplicate_property',
                'status' => 'pass',
                'label' => 'Prior Record & Duplicate Check',
                'detail' => 'No matching PIN, Title, ARP, Survey, or Lot/Block conflicts found in Property Registry or active queue.',
            ];
        }

        // 2. Document Completeness (Required + Zero Rejected)
        $missingRequired = $this->documents->missingRequired($application);
        $rejectedDocs = $this->documents->rejectedDocuments($application);

        if (count($missingRequired) > 0 || count($rejectedDocs) > 0) {
            $hasFail = true;
            $parts = [];
            if (count($missingRequired) > 0) {
                $parts[] = 'Missing required: '.implode(', ', $missingRequired);
            }
            if (count($rejectedDocs) > 0) {
                $parts[] = 'Flagged/Rejected: '.implode(', ', $rejectedDocs);
            }
            $checks[] = [
                'key' => 'required_documents',
                'status' => 'fail',
                'label' => 'Document Checklist Completeness',
                'detail' => implode(' · ', $parts),
            ];
        } else {
            $requiredCount = count($this->documents->requiredTypesFor($application));
            $checks[] = [
                'key' => 'required_documents',
                'status' => 'pass',
                'label' => 'Document Checklist Completeness',
                'detail' => "All {$requiredCount} required document(s) uploaded with zero flagged items.",
            ];
        }

        // 3. Physical Storage Integrity & Cross-Slot SHA-256 Duplicate File Detection
        $duplicatePairs = [];
        $missingOnDisk = [];
        $hashGroups = [];

        $emptySha256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

        foreach ($application->currentDocuments as $doc) {
            if (! $doc->storage_path) {
                continue;
            }
            if (! Storage::disk('local')->exists($doc->storage_path)) {
                $missingOnDisk[] = $doc->type;
            }
            if ($doc->sha256_hash && strtolower((string) $doc->sha256_hash) !== $emptySha256) {
                $hashGroups[$doc->sha256_hash][] = $doc->type;
            }
        }

        foreach ($hashGroups as $hash => $types) {
            if (count($types) > 1) {
                $duplicatePairs[] = [
                    'hash' => $hash,
                    'types' => array_values($types),
                ];
            }
        }

        if (count($missingOnDisk) > 0) {
            $hasFail = true;
            $checks[] = [
                'key' => 'document_integrity',
                'status' => 'fail',
                'label' => 'File Storage & Hash Integrity',
                'detail' => 'Uploaded file missing on private storage for: '.implode(', ', $missingOnDisk).'.',
            ];
        } elseif (count($duplicatePairs) > 0) {
            $hasWarn = true;
            $pairLabels = array_map(
                static fn (array $pair): string => implode(' & ', $pair['types']),
                $duplicatePairs,
            );
            $checks[] = [
                'key' => 'document_integrity',
                'status' => 'warn',
                'label' => 'File Storage & Hash Integrity',
                'detail' => 'Identical file bytes (same SHA-256) uploaded across multiple slots: '.implode('; ', $pairLabels).'. Verify each attachment matches its slot.',
            ];
        } else {
            $checks[] = [
                'key' => 'document_integrity',
                'status' => 'pass',
                'label' => 'File Storage & Hash Integrity',
                'detail' => 'All uploaded files exist in dedicated private folders with distinct SHA-256 checksums.',
            ];
        }

        // 4. Property, Location, Boundary & Owner Profile Completeness
        $missingFields = [];
        if (! $application->taxpayer) {
            $missingFields[] = 'Owner profile';
        }
        $prop = $application->propertyDetail;
        if (! $prop || (float) $prop->total_area <= 0) {
            $missingFields[] = 'Land area';
        }
        $barangay = trim((string) ($application->location?->barangay ?? $application->barangay));
        if ($barangay === '' || ! in_array($barangay, MagaraoBarangays::LIST, true)) {
            $missingFields[] = 'Magarao barangay';
        }
        $tech = $application->technicalData;
        $boundariesMissing = trim((string) ($tech?->north_boundary ?? '')) === ''
            || trim((string) ($tech?->south_boundary ?? '')) === ''
            || trim((string) ($tech?->east_boundary ?? '')) === ''
            || trim((string) ($tech?->west_boundary ?? '')) === '';
        if ((int) ($application->checklist_version ?? 2) >= 2 && $boundariesMissing) {
            $missingFields[] = 'Adjoining boundaries';
        }

        if (count($missingFields) > 0) {
            $hasFail = true;
            $checks[] = [
                'key' => 'data_completeness',
                'status' => 'fail',
                'label' => 'Property & Owner Completeness',
                'detail' => 'Incomplete registration fields: '.implode(', ', $missingFields).'.',
            ];
        } else {
            $checks[] = [
                'key' => 'data_completeness',
                'status' => 'pass',
                'label' => 'Property & Owner Completeness',
                'detail' => 'Owner, property identifiers, Magarao location, and all four adjoining boundaries are complete.',
            ];
        }

        // 5. Statutory Tax Exemption Claim Flag
        if ((bool) $application->tax_exempt) {
            $hasWarn = true;
            $checks[] = [
                'key' => 'exemption_claim',
                'status' => 'warn',
                'label' => 'Tax Exemption Claim (RA 7160 Sec. 234)',
                'detail' => 'Tax exemption is claimed — Clerk/Assessor verification of statutory proof is recommended before forwarding.',
            ];
        } else {
            $checks[] = [
                'key' => 'exemption_claim',
                'status' => 'pass',
                'label' => 'Taxability Declaration',
                'detail' => 'Standard taxable declaration (no exemption claim requiring special pre-review).',
            ];
        }

        // Compute overall verdict & readiness score
        $passCount = count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'pass'));
        $warnCount = count(array_filter($checks, static fn (array $c): bool => $c['status'] === 'warn'));
        $score = (int) round((($passCount + ($warnCount * 0.5)) / max(1, count($checks))) * 100);

        $verdict = $hasFail ? 'blocked' : ($hasWarn ? 'needs_review' : 'ready');
        $autoPriorCheckPassed = ! $hasBlockingDup && ! $hasWarningDup;
        $canFastTrack = ! $hasFail;
        $canAutoForward = $verdict === 'ready' && ! (bool) $application->tax_exempt;

        $summary = match ($verdict) {
            'ready' => 'All automated pre-intake checks passed. Ready for 1-click Fast-Track to Municipal Assessor.',
            'needs_review' => 'No blocking errors, but automated screening flagged warning(s) for quick Clerk attention.',
            default => 'Blocking issue(s) detected. Resolve missing/flagged documents or duplicate conflicts before forwarding.',
        };

        return [
            'verdict' => $verdict,
            'score' => $score,
            'autoPriorCheckPassed' => $autoPriorCheckPassed,
            'canFastTrack' => $canFastTrack,
            'canAutoForward' => $canAutoForward,
            'summary' => $summary,
            'checks' => $checks,
            'duplicateFilePairs' => $duplicatePairs,
            'duplicateMatches' => $dupMatches,
        ];
    }
}
