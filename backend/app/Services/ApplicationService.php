<?php

namespace App\Services;

use App\Constants\MagaraoBarangays;
use App\Enums\ApplicationStatus;
use App\Enums\ExemptionClaimStatus;
use App\Models\Application;
use App\Models\Taxpayer;
use App\Models\User;
use App\Rules\ValidTinFormat;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function __construct(
        private readonly IntakeRefGenerator $intakeRefGenerator,
        private readonly DocumentStorageService $documentStorage,
        private readonly ApplicationWorkflowService $workflow,
        private readonly AuditService $audit,
    ) {}

    public function create(array $payload, User $user, bool $asDraft): Application
    {
        return DB::transaction(function () use ($payload, $user, $asDraft) {
            $taxpayer = $this->resolveTaxpayer(
                $payload['taxpayerId'] ?? null,
                Arr::get($payload, 'taxpayer', []),
                null,
                $asDraft,
            );

            $rawBarangay = $payload['location']['barangay'] ?? ($payload['barangay'] ?? null);
            $barangay = $this->resolveValidBarangay($rawBarangay, $asDraft);

            $taxpayerName = $this->resolveTaxpayerDisplayName($taxpayer, $payload);

            $landClass = trim((string) ($payload['property']['landClassification'] ?? ''));
            $propertyType = $landClass !== '' ? $landClass : ($payload['propertyType'] ?? 'Residential');

            $taxExempt = (bool) ($payload['taxExempt'] ?? false);
            $declarant = $this->resolveDeclarantFields($payload, null, $taxpayer);

            $application = Application::create([
                'intake_ref' => $this->intakeRefGenerator->next(),
                'transaction_type' => 'New Property Registration',
                'submission_channel' => 'counter',
                'taxpayer_id' => $taxpayer?->id,
                'taxpayer_name' => $taxpayerName,
                'property_type' => $propertyType,
                'barangay' => $barangay,
                'submission_date' => now()->toDateString(),
                'status' => ApplicationStatus::Draft,
                'verification_status' => 'Unverified',
                'intake_completeness' => 'Incomplete',
                'last_action' => 'Created Draft',
                'last_actor_role' => $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role,
                'remarks' => $payload['remarks'] ?? '',
                'tax_exempt' => $taxExempt,
                'exemption_claim_status' => $taxExempt ? ExemptionClaimStatus::Submitted : ExemptionClaimStatus::None,
                'exemption_claimed_at' => $taxExempt ? now() : null,
                'exemption_notes' => $taxExempt ? ($payload['exemptionNotes'] ?? '') : null,
                'is_owner_declarant' => $declarant['is_owner_declarant'],
                'declarant_capacity' => $declarant['declarant_capacity'],
                'declarant_name' => $declarant['declarant_name'],
                'declarant_address' => $declarant['declarant_address'],
                'declarant_contact' => $declarant['declarant_contact'],
                'representative_name' => $declarant['representative_name'],
                'representative_contact' => $declarant['representative_contact'],
                'sworn_statement_no' => $this->nullIfBlank($payload['swornStatementNo'] ?? null),
                'sworn_statement_date' => $this->nullIfBlank($payload['swornStatementDate'] ?? null),
                'prior_record_search_confirmed' => (bool) ($payload['priorRecordSearchConfirmed'] ?? false),
                'checklist_version' => 2,
                'created_by' => $user->id,
            ]);

            $this->syncNested($application, $payload, $asDraft);
            $this->documentStorage->ensureSlots($application);

            $loaded = $application->fresh($this->eagerRelations());

            $this->audit->log(
                $user,
                'Created Registration Draft',
                '-',
                "{$loaded->intake_ref} ({$loaded->taxpayer_name})",
                entityType: 'Application',
                entityId: $loaded->id,
                entityRef: $loaded->intake_ref,
                newValues: $this->extractAuditSnapshot($loaded),
            );

            if (! $asDraft) {
                $this->workflow->submitNew($loaded, $user);
            }

            return $application->fresh($this->eagerRelations());
        });
    }

    public function createForTaxpayer(array $payload, User $user, Taxpayer $taxpayer): Application
    {
        return DB::transaction(function () use ($payload, $user, $taxpayer) {
            $rawBarangay = $payload['location']['barangay'] ?? ($payload['barangay'] ?? null);
            $barangay = $this->resolveValidBarangay($rawBarangay, true);

            $taxpayerName = $this->resolveTaxpayerDisplayName($taxpayer, $payload);

            $landClass = trim((string) ($payload['property']['landClassification'] ?? ''));
            $propertyType = $landClass !== '' ? $landClass : ($payload['propertyType'] ?? 'Residential');

            $taxExempt = (bool) ($payload['taxExempt'] ?? false);
            $declarant = $this->resolveDeclarantFields($payload, null, $taxpayer);

            $application = Application::create([
                'intake_ref' => $this->intakeRefGenerator->next(),
                'transaction_type' => 'New Property Registration',
                'submission_channel' => 'taxpayer_portal',
                'taxpayer_id' => $taxpayer->id,
                'taxpayer_name' => $taxpayerName,
                'property_type' => $propertyType,
                'barangay' => $barangay,
                'submission_date' => now()->toDateString(),
                'status' => ApplicationStatus::Draft,
                'verification_status' => 'Unverified',
                'intake_completeness' => 'Incomplete',
                'last_action' => 'Created Online Draft',
                'last_actor_role' => $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role,
                'remarks' => '',
                'tax_exempt' => $taxExempt,
                'exemption_claim_status' => $taxExempt ? ExemptionClaimStatus::Submitted : ExemptionClaimStatus::None,
                'exemption_claimed_at' => $taxExempt ? now() : null,
                'exemption_notes' => $taxExempt ? ($payload['exemptionNotes'] ?? '') : null,
                'is_owner_declarant' => $declarant['is_owner_declarant'],
                'declarant_capacity' => $declarant['declarant_capacity'],
                'declarant_name' => $declarant['declarant_name'],
                'declarant_address' => $declarant['declarant_address'],
                'declarant_contact' => $declarant['declarant_contact'],
                'representative_name' => $declarant['representative_name'],
                'representative_contact' => $declarant['representative_contact'],
                'prior_record_search_confirmed' => false,
                'checklist_version' => 2,
                'created_by' => $user->id,
            ]);

            $this->syncNested($application, $payload, true);
            $this->documentStorage->ensureSlots($application);

            $loaded = $application->fresh($this->eagerRelations());

            $this->audit->log(
                $user,
                'Created Online Declaration Draft',
                '-',
                "{$loaded->intake_ref} ({$loaded->taxpayer_name})",
                entityType: 'Application',
                entityId: $loaded->id,
                entityRef: $loaded->intake_ref,
                newValues: $this->extractAuditSnapshot($loaded),
            );

            return $loaded;
        });
    }

    public function update(Application $application, array $payload, User $user): Application
    {
        return DB::transaction(function () use ($application, $payload, $user) {
            $application->loadMissing(['taxpayer', 'propertyDetail', 'location', 'technicalData']);
            $oldSnapshot = $this->extractAuditSnapshot($application);

            $taxpayer = $application->taxpayer;
            if (array_key_exists('taxpayerId', $payload) || Arr::has($payload, 'taxpayer')) {
                $taxpayer = $this->resolveTaxpayer(
                    $payload['taxpayerId'] ?? null,
                    Arr::get($payload, 'taxpayer', []),
                    $application,
                    true,
                );
                $application->taxpayer_id = $taxpayer?->id;
            }

            $rawBarangay = Arr::get($payload, 'location.barangay');
            if ($rawBarangay === null && array_key_exists('barangay', $payload)) {
                $rawBarangay = $payload['barangay'];
            }

            $barangay = $rawBarangay !== null
                ? $this->resolveValidBarangay($rawBarangay, true)
                : $application->barangay;

            $taxExempt = array_key_exists('taxExempt', $payload)
                ? (bool) $payload['taxExempt']
                : (bool) $application->tax_exempt;

            $claimStatus = $application->exemption_claim_status ?? ExemptionClaimStatus::None;
            $claimedAt = $application->exemption_claimed_at;
            if ($taxExempt) {
                if ($claimStatus === ExemptionClaimStatus::None || $claimStatus === ExemptionClaimStatus::NotEstablished) {
                    $claimStatus = ExemptionClaimStatus::Submitted;
                }
                $claimedAt = $claimedAt ?? now();
            } else {
                $claimStatus = ExemptionClaimStatus::None;
                $claimedAt = null;
            }

            $landClass = trim((string) Arr::get($payload, 'property.landClassification', ''));
            $propertyType = $landClass !== ''
                ? $landClass
                : (! empty($payload['propertyType']) ? $payload['propertyType'] : $application->property_type);

            $declarant = $this->resolveDeclarantFields($payload, $application, $taxpayer);

            $application->fill([
                'taxpayer_name' => $this->resolveTaxpayerDisplayName($taxpayer, $payload, $application->taxpayer_name),
                'property_type' => $propertyType,
                'barangay' => $barangay,
                'tax_exempt' => $taxExempt,
                'exemption_claim_status' => $claimStatus,
                'exemption_claimed_at' => $claimedAt,
                'exemption_notes' => $taxExempt
                    ? (array_key_exists('exemptionNotes', $payload) ? $payload['exemptionNotes'] : $application->exemption_notes)
                    : null,
                'remarks' => array_key_exists('remarks', $payload) ? ($payload['remarks'] ?? '') : $application->remarks,
                'is_owner_declarant' => $declarant['is_owner_declarant'],
                'declarant_capacity' => $declarant['declarant_capacity'],
                'declarant_name' => $declarant['declarant_name'],
                'declarant_address' => $declarant['declarant_address'],
                'declarant_contact' => $declarant['declarant_contact'],
                'representative_name' => $declarant['representative_name'],
                'representative_contact' => $declarant['representative_contact'],
                'sworn_statement_no' => array_key_exists('swornStatementNo', $payload)
                    ? $this->nullIfBlank($payload['swornStatementNo'])
                    : $application->sworn_statement_no,
                'sworn_statement_date' => array_key_exists('swornStatementDate', $payload)
                    ? $this->nullIfBlank($payload['swornStatementDate'])
                    : $application->sworn_statement_date,
                'prior_record_search_confirmed' => array_key_exists('priorRecordSearchConfirmed', $payload)
                    ? (bool) $payload['priorRecordSearchConfirmed']
                    : (bool) $application->prior_record_search_confirmed,
                'last_action' => 'Updated Registration',
                'last_actor_role' => $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role,
            ]);
            $application->save();

            $this->syncNested($application, $payload, true);
            $this->documentStorage->ensureSlots($application);

            // Keep linked Draft/Returned assessment PIN & ARP synced with updated Property Details
            $draftAssessment = $application->assessment;
            if ($draftAssessment && in_array($draftAssessment->status, ['Draft', 'Returned'], true)) {
                $freshDetail = $application->propertyDetail()->first();
                if ($freshDetail) {
                    $draftAssessment->update([
                        'pin' => $freshDetail->pin ?? $draftAssessment->pin ?? '',
                        'arp_number' => $freshDetail->arp_number ?? $draftAssessment->arp_number ?? '',
                    ]);
                }
            }

            $fresh = $application->fresh($this->eagerRelations());
            $newSnapshot = $this->extractAuditSnapshot($fresh);

            $changedOld = [];
            $changedNew = [];
            foreach ($newSnapshot as $key => $val) {
                $oldVal = $oldSnapshot[$key] ?? null;
                if ($oldVal != $val) {
                    $changedOld[$key] = $oldVal;
                    $changedNew[$key] = $val;
                }
            }

            $this->audit->log(
                $user,
                'Updated Registration',
                $fresh->intake_ref,
                count($changedNew) ? implode(', ', array_keys($changedNew)) : 'No material field changes',
                entityType: 'Application',
                entityId: $fresh->id,
                entityRef: $fresh->intake_ref,
                oldValues: $changedOld ?: null,
                newValues: $changedNew ?: null,
            );

            return $fresh;
        });
    }

    public function deleteDraft(Application $application, User $user): void
    {
        if ($application->status !== ApplicationStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => 'Only Draft registrations can be discarded.',
            ]);
        }

        $cleanup = DB::transaction(function () use ($application, $user) {
            $ref = $application->intake_ref;
            $id = $application->id;
            $owner = $application->taxpayer_name;

            $plan = $this->documentStorage->detachDraftFiles($application);
            $application->delete();

            $this->audit->log(
                $user,
                'Discarded Registration Draft',
                "{$ref} ({$owner})",
                'Deleted',
                entityType: 'Application',
                entityId: $id,
                entityRef: $ref,
            );

            return $plan;
        });

        $this->documentStorage->deleteDetachedFiles($cleanup);
    }

    public function eagerRelations(): array
    {
        return [
            'taxpayer' => fn ($q) => $q->withCount('applications'),
            'property',
            'creator',
            'reviewer',
            'docsApprover',
            'propertyDetail',
            'location',
            'technicalData',
            'currentDocuments.uploader',
            'currentDocuments.verifier',
            'statusHistory.actor',
            'assessment.taxDeclaration',
            'assessment.items',
        ];
    }

    private function extractAuditSnapshot(Application $application): array
    {
        $detail = $application->propertyDetail;
        $loc = $application->location;
        $tech = $application->technicalData;

        return [
            'taxpayer_name' => $application->taxpayer_name,
            'property_type' => $application->property_type,
            'barangay' => $application->barangay,
            'tax_exempt' => (bool) $application->tax_exempt,
            'exemption_claim_status' => $application->exemption_claim_status instanceof \BackedEnum
                ? $application->exemption_claim_status->value
                : $application->exemption_claim_status,
            'exemption_notes' => $application->exemption_notes,
            'is_owner_declarant' => (bool) $application->is_owner_declarant,
            'declarant_capacity' => $application->declarant_capacity,
            'declarant_name' => $application->declarant_name,
            'declarant_address' => $application->declarant_address,
            'declarant_contact' => $application->declarant_contact,
            'sworn_statement_no' => $application->sworn_statement_no,
            'sworn_statement_date' => $application->sworn_statement_date?->format('Y-m-d'),
            'prior_record_search_confirmed' => (bool) $application->prior_record_search_confirmed,
            'pin' => $detail?->pin,
            'arp_number' => $detail?->arp_number,
            'title_type' => $detail?->title_type,
            'title_number' => $detail?->title_number,
            'title_date' => $detail?->title_date?->format('Y-m-d'),
            'property_kind' => $detail?->property_kind,
            'land_classification' => $detail?->land_classification,
            'actual_use' => $detail?->actual_use,
            'declared_market_value' => $detail?->declared_market_value !== null ? (string) $detail->declared_market_value : null,
            'property_description' => $detail?->property_description,
            'total_area' => $detail?->total_area !== null ? (string) $detail->total_area : null,
            'area_unit' => $detail?->area_unit,
            'survey_number' => $detail?->survey_number,
            'cadastral_lot_no' => $detail?->cadastral_lot_no,
            'block_no' => $detail?->block_no,
            'has_source_conflict' => (bool) ($detail?->has_source_conflict ?? false),
            'source_conflict_notes' => $detail?->source_conflict_notes,
            'street' => $loc?->street,
            'sitio_purok' => $loc?->sitio_purok,
            'north_boundary' => $tech?->north_boundary,
            'south_boundary' => $tech?->south_boundary,
            'east_boundary' => $tech?->east_boundary,
            'west_boundary' => $tech?->west_boundary,
            'building_classification' => $tech?->building_classification,
            'building_actual_use' => $tech?->building_actual_use,
            'building_type' => $tech?->building_type,
            'floors' => $tech?->floors,
            'building_area' => $tech?->building_area,
            'year_built' => $tech?->year_built,
            'buildings' => $tech?->resolvedBuildings() ?? [],
            'declared_building_count' => $tech?->declared_building_count,
            'plants_trees' => $tech?->plants_trees ?? [],
            'declared_plants_trees_count' => $tech?->declared_plants_trees_count,
            'mapping_reference' => $tech?->mapping_reference,
            'ocular_inspection_date' => $tech?->ocular_inspection_date?->format('Y-m-d'),
            'technical_verification_notes' => $tech?->technical_verification_notes,
            'boundaries_verified' => (bool) ($tech?->boundaries_verified ?? false),
        ];
    }

    private function resolveDeclarantFields(array $payload, ?Application $existing, ?Taxpayer $taxpayer = null): array
    {
        $ownerType = $taxpayer?->owner_type
            ?? Arr::get($payload, 'taxpayer.ownerType')
            ?? $existing?->taxpayer?->owner_type
            ?? 'Individual';
        $isNonIndividual = strcasecmp(trim((string) $ownerType), 'Individual') !== 0;

        $hasExplicitFlag = array_key_exists('isOwnerDeclarant', $payload);
        $hasLegacyRep = array_key_exists('representativeName', $payload) && trim((string) $payload['representativeName']) !== '';

        if ($isNonIndividual) {
            $isOwner = false;
        } elseif ($hasExplicitFlag) {
            $isOwner = (bool) $payload['isOwnerDeclarant'];
        } elseif ($hasLegacyRep) {
            $isOwner = false;
        } elseif ($existing) {
            $isOwner = (bool) ($existing->is_owner_declarant ?? true);
        } else {
            $isOwner = true;
        }

        if ($isOwner) {
            return [
                'is_owner_declarant' => true,
                'declarant_capacity' => 'Owner',
                'declarant_name' => null,
                'declarant_address' => null,
                'declarant_contact' => null,
                'representative_name' => null,
                'representative_contact' => null,
            ];
        }

        $name = array_key_exists('declarantName', $payload)
            ? $this->nullIfBlank($payload['declarantName'])
            : (array_key_exists('representativeName', $payload)
                ? $this->nullIfBlank($payload['representativeName'])
                : ($existing?->declarant_name ?? $existing?->representative_name));

        $contact = array_key_exists('declarantContact', $payload)
            ? $this->nullIfBlank($payload['declarantContact'])
            : (array_key_exists('representativeContact', $payload)
                ? $this->nullIfBlank($payload['representativeContact'])
                : ($existing?->declarant_contact ?? $existing?->representative_contact));

        $address = array_key_exists('declarantAddress', $payload)
            ? $this->nullIfBlank($payload['declarantAddress'])
            : $existing?->declarant_address;

        $capacity = array_key_exists('declarantCapacity', $payload)
            ? ($this->nullIfBlank($payload['declarantCapacity']) ?? 'Authorized Representative')
            : (($existing?->declarant_capacity && $existing->declarant_capacity !== 'Owner')
                ? $existing->declarant_capacity
                : 'Authorized Representative');

        return [
            'is_owner_declarant' => false,
            'declarant_capacity' => $capacity,
            'declarant_name' => $name,
            'declarant_address' => $address,
            'declarant_contact' => $contact,
            'representative_name' => $name,
            'representative_contact' => $contact,
        ];
    }

    private function syncNested(Application $application, array $payload, bool $asDraft): void
    {
        if ($property = Arr::get($payload, 'property')) {
            $existingDetail = $application->propertyDetail;
            $areaUnit = ($property['areaUnit'] ?? $existingDetail?->area_unit ?? 'sq.m') === 'hectares' ? 'hectares' : 'sq.m';
            $totalArea = isset($property['totalArea']) && $property['totalArea'] !== ''
                ? (float) $property['totalArea']
                : (float) ($existingDetail?->total_area ?? 0);

            $declaredMarketValue = array_key_exists('declaredMarketValue', $property)
                ? ($property['declaredMarketValue'] !== null && $property['declaredMarketValue'] !== ''
                    ? (float) $property['declaredMarketValue']
                    : null)
                : $existingDetail?->declared_market_value;

            $hasSourceConflict = array_key_exists('hasSourceConflict', $property)
                ? (bool) $property['hasSourceConflict']
                : (bool) ($existingDetail?->has_source_conflict ?? false);

            $pinValue = array_key_exists('pin', $property)
                ? $this->nullIfBlank($property['pin'])
                : $existingDetail?->pin;

            $application->propertyDetail()->updateOrCreate(
                ['application_id' => $application->id],
                [
                    'pin' => $pinValue,
                    'arp_number' => array_key_exists('arpNumber', $property)
                        ? $this->nullIfBlank($property['arpNumber'])
                        : $existingDetail?->arp_number,
                    'title_type' => array_key_exists('titleType', $property)
                        ? $this->nullIfBlank($property['titleType'])
                        : $existingDetail?->title_type,
                    'title_number' => array_key_exists('titleNumber', $property)
                        ? $this->nullIfBlank($property['titleNumber'])
                        : $existingDetail?->title_number,
                    'title_date' => array_key_exists('titleDate', $property)
                        ? $this->nullIfBlank($property['titleDate'])
                        : $existingDetail?->title_date,
                    'property_kind' => array_key_exists('propertyKind', $property)
                        ? ($this->nullIfBlank($property['propertyKind']) ?? 'Land')
                        : ($existingDetail?->property_kind ?? 'Land'),
                    'land_classification' => array_key_exists('landClassification', $property)
                        ? trim((string) ($property['landClassification'] ?? ''))
                        : ($existingDetail?->land_classification ?? ''),
                    'actual_use' => array_key_exists('actualUse', $property)
                        ? trim((string) ($property['actualUse'] ?? ''))
                        : ($existingDetail?->actual_use ?? ''),
                    'declared_market_value' => $declaredMarketValue,
                    'property_description' => array_key_exists('propertyDescription', $property)
                        ? $this->nullIfBlank($property['propertyDescription'])
                        : $existingDetail?->property_description,
                    'total_area' => $totalArea,
                    'area_unit' => $areaUnit,
                    'survey_number' => array_key_exists('surveyNumber', $property)
                        ? $this->nullIfBlank($property['surveyNumber'])
                        : $existingDetail?->survey_number,
                    'cadastral_lot_no' => array_key_exists('cadastralLotNo', $property)
                        ? $this->nullIfBlank($property['cadastralLotNo'])
                        : $existingDetail?->cadastral_lot_no,
                    'block_no' => array_key_exists('blockNo', $property)
                        ? $this->nullIfBlank($property['blockNo'])
                        : $existingDetail?->block_no,
                    'has_source_conflict' => $hasSourceConflict,
                    'source_conflict_notes' => $hasSourceConflict
                        ? (array_key_exists('sourceConflictNotes', $property)
                            ? $this->nullIfBlank($property['sourceConflictNotes'])
                            : $existingDetail?->source_conflict_notes)
                        : null,
                ],
            );

            // Sync proposed/pending PIN status on technical data if not yet confirmed;
            // clear structure fields if Property Kind is switched back to vacant Land
            if ($application->technicalData) {
                $dirty = false;
                if ($application->technicalData->pin_status !== 'Confirmed') {
                    $application->technicalData->pin_status = $pinValue ? 'Proposed' : 'Pending';
                    $dirty = true;
                }
                $resolvedKind = array_key_exists('propertyKind', $property)
                    ? ($this->nullIfBlank($property['propertyKind']) ?? 'Land')
                    : ($existingDetail?->property_kind ?? 'Land');
                if ($resolvedKind === 'Land' && ! Arr::has($payload, 'technical')) {
                    $application->technicalData->building_type = null;
                    $application->technicalData->building_classification = null;
                    $application->technicalData->building_actual_use = null;
                    $application->technicalData->floors = null;
                    $application->technicalData->building_area = null;
                    $application->technicalData->year_built = null;
                    $application->technicalData->buildings = null;
                    $application->technicalData->declared_building_count = 0;
                    $dirty = true;
                }
                if ($dirty) {
                    $application->technicalData->save();
                }
            }
        }

        if ($location = Arr::get($payload, 'location')) {
            $locBarangay = $this->resolveValidBarangay($location['barangay'] ?? $application->barangay, $asDraft);
            $application->location()->updateOrCreate(
                ['application_id' => $application->id],
                [
                    'street' => $this->nullIfBlank($location['street'] ?? null),
                    'sitio_purok' => $this->nullIfBlank($location['sitioPurok'] ?? null),
                    'barangay' => $locBarangay,
                    'municipality' => trim((string) ($location['municipality'] ?? 'Magarao')),
                    'province' => trim((string) ($location['province'] ?? 'Camarines Sur')),
                    'zip' => trim((string) ($location['zip'] ?? '4403')),
                ],
            );

            if ($locBarangay !== $application->barangay) {
                $application->barangay = $locBarangay;
                $application->save();
            }
        } elseif ($application->barangay !== '' && $application->location) {
            if ($application->location->barangay !== $application->barangay) {
                $application->location->barangay = $application->barangay;
                $application->location->save();
            }
        }

        if ($technical = Arr::get($payload, 'technical')) {
            $existingTech = $application->technicalData;
            $hasPin = trim((string) ($application->propertyDetail()->value('pin') ?? '')) !== '';
            $propertyKind = $application->propertyDetail()->value('property_kind') ?: 'Land';
            $isVacantLand = $propertyKind === 'Land';
            $pinStatus = ($existingTech && $existingTech->pin_status === 'Confirmed')
                ? 'Confirmed'
                : ($hasPin ? 'Proposed' : 'Pending');

            $hasBuildingsPayload = array_key_exists('buildings', $technical);
            $normalizedBuildings = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? $this->normalizeBuildings($technical['buildings'])
                    : $existingTech?->buildings);
            $primaryBuilding = is_array($normalizedBuildings) && count($normalizedBuildings) > 0
                ? $normalizedBuildings[0]
                : null;

            $buildingType = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? ($primaryBuilding['structuralType'] ?? null)
                    : (array_key_exists('buildingType', $technical)
                        ? $this->nullIfBlank($technical['buildingType'])
                        : $existingTech?->building_type));
            $buildingClassification = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? ($primaryBuilding['classification'] ?? null)
                    : (array_key_exists('buildingClassification', $technical)
                        ? $this->nullIfBlank($technical['buildingClassification'])
                        : $existingTech?->building_classification));
            $buildingActualUse = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? ($primaryBuilding['actualUse'] ?? null)
                    : (array_key_exists('buildingActualUse', $technical)
                        ? $this->nullIfBlank($technical['buildingActualUse'])
                        : $existingTech?->building_actual_use));
            $floors = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? (isset($primaryBuilding['floors']) ? (string) $primaryBuilding['floors'] : null)
                    : (array_key_exists('floors', $technical)
                        ? $this->nullIfBlank($technical['floors'])
                        : $existingTech?->floors));
            $buildingArea = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? (isset($primaryBuilding['buildingArea']) ? (string) $primaryBuilding['buildingArea'] : null)
                    : (array_key_exists('buildingArea', $technical)
                        ? $this->nullIfBlank($technical['buildingArea'])
                        : $existingTech?->building_area));
            $yearBuilt = $isVacantLand
                ? null
                : ($hasBuildingsPayload
                    ? ($primaryBuilding['yearBuilt'] ?? null)
                    : (array_key_exists('yearBuilt', $technical)
                        ? ($technical['yearBuilt'] !== null && $technical['yearBuilt'] !== '' ? (int) $technical['yearBuilt'] : null)
                        : $existingTech?->year_built));

            $normalizedPlantsTrees = array_key_exists('plantsTrees', $technical)
                ? $this->normalizePlantsTrees($technical['plantsTrees'])
                : $existingTech?->plants_trees;

            $declaredBuildingCount = $isVacantLand
                ? 0
                : (array_key_exists('declaredBuildingCount', $technical) && $technical['declaredBuildingCount'] !== null
                    ? max(1, (int) $technical['declaredBuildingCount'])
                    : ($hasBuildingsPayload && is_array($normalizedBuildings) && count($normalizedBuildings) > 0
                        ? count($normalizedBuildings)
                        : ($existingTech?->declared_building_count ?? 1)));

            $declaredPlantsTreesCount = array_key_exists('declaredPlantsTreesCount', $technical) && $technical['declaredPlantsTreesCount'] !== null
                ? max(0, (int) $technical['declaredPlantsTreesCount'])
                : (array_key_exists('plantsTrees', $technical)
                    ? (is_array($normalizedPlantsTrees) ? count($normalizedPlantsTrees) : 0)
                    : $existingTech?->declared_plants_trees_count);

            $application->technicalData()->updateOrCreate(
                ['application_id' => $application->id],
                [
                    'north_boundary' => array_key_exists('northBoundary', $technical)
                        ? $this->nullIfBlank($technical['northBoundary'])
                        : $existingTech?->north_boundary,
                    'south_boundary' => array_key_exists('southBoundary', $technical)
                        ? $this->nullIfBlank($technical['southBoundary'])
                        : $existingTech?->south_boundary,
                    'east_boundary' => array_key_exists('eastBoundary', $technical)
                        ? $this->nullIfBlank($technical['eastBoundary'])
                        : $existingTech?->east_boundary,
                    'west_boundary' => array_key_exists('westBoundary', $technical)
                        ? $this->nullIfBlank($technical['westBoundary'])
                        : $existingTech?->west_boundary,
                    'area_measurement' => array_key_exists('areaMeasurement', $technical)
                        ? $this->nullIfBlank($technical['areaMeasurement'])
                        : $existingTech?->area_measurement,
                    'survey_reference' => array_key_exists('surveyReference', $technical)
                        ? $this->nullIfBlank($technical['surveyReference'])
                        : $existingTech?->survey_reference,
                    'building_type' => $buildingType,
                    'building_classification' => $buildingClassification,
                    'building_actual_use' => $buildingActualUse,
                    'floors' => $floors,
                    'building_area' => $buildingArea,
                    'year_built' => $yearBuilt,
                    'buildings' => $normalizedBuildings,
                    'declared_building_count' => $declaredBuildingCount,
                    'plants_trees' => $normalizedPlantsTrees,
                    'declared_plants_trees_count' => $declaredPlantsTreesCount,
                    'pin_status' => $pinStatus,
                    'mapping_reference' => array_key_exists('mappingReference', $technical)
                        ? $this->nullIfBlank($technical['mappingReference'])
                        : $existingTech?->mapping_reference,
                    'ocular_inspection_date' => array_key_exists('ocularInspectionDate', $technical)
                        ? $this->nullIfBlank($technical['ocularInspectionDate'])
                        : $existingTech?->ocular_inspection_date,
                    'technical_verification_notes' => array_key_exists('technicalVerificationNotes', $technical)
                        ? $this->nullIfBlank($technical['technicalVerificationNotes'])
                        : $existingTech?->technical_verification_notes,
                    'boundaries_verified' => array_key_exists('boundariesVerified', $technical)
                        ? (bool) $technical['boundariesVerified']
                        : (bool) ($existingTech?->boundaries_verified ?? false),
                ],
            );
        }
    }

    private function resolveValidBarangay(?string $barangay, bool $allowEmpty): string
    {
        $trimmed = trim((string) $barangay);
        if ($trimmed === '') {
            if ($allowEmpty) {
                return '';
            }
            throw ValidationException::withMessages([
                'barangay' => 'Please select a valid Magarao barangay.',
            ]);
        }

        if (isset(MagaraoBarangays::LEGACY_MAP[$trimmed])) {
            $trimmed = MagaraoBarangays::LEGACY_MAP[$trimmed];
        }

        if (! in_array($trimmed, MagaraoBarangays::LIST, true)) {
            throw ValidationException::withMessages([
                'barangay' => 'The selected barangay is invalid. Please select a valid Magarao barangay.',
            ]);
        }

        return $trimmed;
    }

    private function resolveTaxpayer(
        ?string $taxpayerId,
        array $data,
        ?Application $existingApplication,
        bool $asDraft,
    ): ?Taxpayer {
        if ($taxpayerId) {
            return Taxpayer::query()->findOrFail($taxpayerId);
        }

        if (empty($data) || ! $this->hasAnyTaxpayerInput($data)) {
            return $existingApplication?->taxpayer;
        }

        $ownerType = trim((string) ($data['ownerType'] ?? 'Individual')) ?: 'Individual';
        $isIndividual = $ownerType === 'Individual';
        $tin = $this->nullIfBlank($data['tin'] ?? null);
        $tinDigits = $tin !== null ? ValidTinFormat::normalizeDigits($tin) : '';

        $attributes = [
            'owner_type' => $ownerType,
            'corporate_name' => $isIndividual ? null : $this->nullIfBlank($data['corporateName'] ?? null),
            'last_name' => $isIndividual ? trim((string) ($data['lastName'] ?? '')) : '',
            'first_name' => $isIndividual ? trim((string) ($data['firstName'] ?? '')) : '',
            'middle_name' => $isIndividual ? $this->nullIfBlank($data['middleName'] ?? null) : null,
            'suffix' => $isIndividual ? $this->nullIfBlank($data['suffix'] ?? null) : null,
            'citizenship' => $isIndividual ? $this->nullIfBlank($data['citizenship'] ?? null) : null,
            'civil_status' => $isIndividual ? $this->nullIfBlank($data['civilStatus'] ?? null) : null,
            'tin' => $tin,
            'address' => trim((string) ($data['address'] ?? '')),
            'contact' => trim((string) ($data['contact'] ?? '')),
            'email' => $this->nullIfBlank($data['email'] ?? null),
        ];

        $currentTaxpayer = $existingApplication?->taxpayer;
        if ($currentTaxpayer) {
            $isShared = $currentTaxpayer->applications()
                ->where('id', '!=', $existingApplication->id)
                ->exists();

            if (! $isShared) {
                if ($tinDigits !== '') {
                    $conflict = Taxpayer::query()
                        ->whereNotNull('tin')
                        ->whereRaw("REPLACE(REPLACE(tin, '-', ''), ' ', '') = ?", [$tinDigits])
                        ->where('id', '!=', $currentTaxpayer->id)
                        ->first();
                    if ($conflict) {
                        throw ValidationException::withMessages([
                            'taxpayer.tin' => "TIN {$tin} already belongs to {$conflict->display_name}. Select them from Existing Owners instead.",
                        ]);
                    }
                }
                $currentTaxpayer->fill($attributes);
                $currentTaxpayer->save();

                return $currentTaxpayer->fresh();
            }

            // Shared taxpayer: check if user actually attempted to alter owner profile without unlinking
            $hasMaterialChange = false;
            foreach ($attributes as $field => $val) {
                if ((string) ($currentTaxpayer->{$field} ?? '') !== (string) ($val ?? '')) {
                    $hasMaterialChange = true;
                    break;
                }
            }
            if ($hasMaterialChange) {
                // Creating a brand-new Taxpayer record when user explicitly unlinked a shared owner
                if ($tinDigits !== '') {
                    $conflict = Taxpayer::query()
                        ->whereNotNull('tin')
                        ->whereRaw("REPLACE(REPLACE(tin, '-', ''), ' ', '') = ?", [$tinDigits])
                        ->first();
                    if ($conflict) {
                        throw ValidationException::withMessages([
                            'taxpayer.tin' => "TIN {$tin} already belongs to {$conflict->display_name}. Select them from Existing Owners instead.",
                        ]);
                    }
                }

                return Taxpayer::create($attributes);
            }

            return $currentTaxpayer;
        }

        if ($tinDigits !== '') {
            $conflict = Taxpayer::query()
                ->whereNotNull('tin')
                ->whereRaw("REPLACE(REPLACE(tin, '-', ''), ' ', '') = ?", [$tinDigits])
                ->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'taxpayer.tin' => "TIN {$tin} already belongs to {$conflict->display_name}. Use 'Select Existing Owner' instead of creating a duplicate.",
                ]);
            }
        }

        if (! $asDraft && $isIndividual && ($attributes['last_name'] === '' || $attributes['first_name'] === '')) {
            throw ValidationException::withMessages([
                'taxpayer.lastName' => 'Owner first name and last name are required.',
            ]);
        }

        return Taxpayer::create($attributes);
    }

    private function hasAnyTaxpayerInput(array $data): bool
    {
        foreach (['corporateName', 'lastName', 'firstName', 'middleName', 'citizenship', 'civilStatus', 'tin', 'address', 'contact', 'email'] as $key) {
            if (trim((string) ($data[$key] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function resolveTaxpayerDisplayName(?Taxpayer $taxpayer, array $payload, ?string $fallback = null): string
    {
        if ($taxpayer) {
            $name = $taxpayer->display_name;
            if ($name !== '') {
                return $name;
            }
        }

        $provided = trim((string) ($payload['taxpayerName'] ?? ''));
        if ($provided !== '' && $provided !== ',') {
            return $provided;
        }

        return $fallback ?: 'Draft Owner';
    }

    private function nullIfBlank(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<int, array{classification: ?string, actualUse: ?string, structuralType: ?string, floors: ?int, buildingArea: ?float, yearBuilt: ?int}>|null
     */
    private function normalizeBuildings(mixed $raw): ?array
    {
        if (! is_array($raw) || count($raw) === 0) {
            return null;
        }

        $normalized = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $classification = $this->nullIfBlank($entry['classification'] ?? null);
            $actualUse = $this->nullIfBlank($entry['actualUse'] ?? null);
            $structuralType = $this->nullIfBlank($entry['structuralType'] ?? null);
            $floorsRaw = $entry['floors'] ?? null;
            $floors = ($floorsRaw !== null && $floorsRaw !== '' && (int) $floorsRaw >= 1)
                ? (int) $floorsRaw
                : null;
            $areaRaw = $entry['buildingArea'] ?? null;
            $buildingArea = ($areaRaw !== null && $areaRaw !== '' && (float) $areaRaw > 0)
                ? round((float) $areaRaw, 2)
                : null;
            $yearRaw = $entry['yearBuilt'] ?? null;
            $yearBuilt = ($yearRaw !== null && $yearRaw !== '' && (int) $yearRaw >= 1800)
                ? (int) $yearRaw
                : null;

            if (
                $classification === null
                && $actualUse === null
                && $structuralType === null
                && $floors === null
                && $buildingArea === null
                && $yearBuilt === null
            ) {
                continue;
            }

            $normalized[] = [
                'classification' => $classification,
                'actualUse' => $actualUse,
                'structuralType' => $structuralType,
                'floors' => $floors,
                'buildingArea' => $buildingArea,
                'yearBuilt' => $yearBuilt,
            ];
        }

        return count($normalized) > 0 ? $normalized : null;
    }

    /**
     * @return array<int, array{plantKind: string, customPlantKind: ?string, ageBracket: string, bearingStatus: string, quantity: int}>|null
     */
    private function normalizePlantsTrees(mixed $raw): ?array
    {
        if (! is_array($raw) || count($raw) === 0) {
            return null;
        }

        $normalized = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $plantKind = trim((string) ($entry['plantKind'] ?? ''));
            $quantity = (int) ($entry['quantity'] ?? 0);
            if ($plantKind === '' || $quantity < 1) {
                continue;
            }
            $ageBracket = trim((string) ($entry['ageBracket'] ?? '10-20 years')) ?: '10-20 years';
            $bearingStatus = trim((string) ($entry['bearingStatus'] ?? 'Bearing'));
            if (! in_array($bearingStatus, ['Bearing', 'Non-bearing', 'N/A'], true)) {
                $bearingStatus = 'Bearing';
            }
            $customName = strcasecmp($plantKind, 'Other') === 0
                ? $this->nullIfBlank($entry['customPlantKind'] ?? null)
                : null;

            $normalized[] = [
                'plantKind' => $plantKind,
                'customPlantKind' => $customName,
                'ageBracket' => $ageBracket,
                'bearingStatus' => $bearingStatus,
                'quantity' => $quantity,
            ];
        }

        return count($normalized) > 0 ? $normalized : null;
    }
}
