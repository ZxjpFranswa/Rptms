<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PropertyRecordStatus;
use App\Models\Application;
use App\Models\Property;
use App\Models\TaxDeclaration;

class DuplicatePropertyDetectionService
{
    /**
     * Detect exact or potential duplicate property records across Registration Applications,
     * the official Property Master Registry (`properties`), and issued Tax Declarations
     * by PIN, ARP Number, Title Number, Survey Number, TD Number, or (Barangay + Cadastral Lot + Block).
     */
    public function check(array $criteria, ?string $excludeApplicationId = null): array
    {
        $pin = $this->normalize($criteria['pin'] ?? null);
        $arp = $this->normalize($criteria['arpNumber'] ?? $criteria['arp_number'] ?? null);
        $titleType = trim((string) ($criteria['titleType'] ?? $criteria['title_type'] ?? ''));
        $titleNumber = strcasecmp($titleType, 'Untitled') === 0
            ? ''
            : $this->normalize($criteria['titleNumber'] ?? $criteria['title_number'] ?? null);
        $surveyNumber = $this->normalize($criteria['surveyNumber'] ?? $criteria['survey_number'] ?? null);
        $tdNumber = $this->normalize($criteria['tdNumber'] ?? $criteria['td_number'] ?? null);
        $barangay = trim((string) ($criteria['barangay'] ?? ''));
        $lotNo = $this->normalize($criteria['cadastralLotNo'] ?? $criteria['cadastral_lot_no'] ?? null);
        $blockNo = $this->normalize($criteria['blockNo'] ?? $criteria['block_no'] ?? null);

        $excludePropertyId = null;
        if ($excludeApplicationId) {
            $excludePropertyId = Application::query()
                ->where('id', $excludeApplicationId)
                ->value('property_id');
        }

        $matches = [];
        $seenKeys = [];

        $blockingStatuses = [
            ApplicationStatus::Active,
            ApplicationStatus::UnderReview,
            ApplicationStatus::OnHold,
        ];

        $baseAppQuery = fn () => Application::query()
            ->visibleToStaff()
            ->with(['propertyDetail', 'location'])
            ->where('status', '!=', ApplicationStatus::Rejected->value)
            ->when($excludeApplicationId, fn ($q) => $q->where('id', '!=', $excludeApplicationId));

        $basePropQuery = fn () => Property::query()
            ->with('originApplication:id,intake_ref')
            ->where('record_status', '!=', PropertyRecordStatus::Retired->value)
            ->when($excludePropertyId, fn ($q) => $q->where('id', '!=', $excludePropertyId))
            ->when($excludeApplicationId, fn ($q) => $q->where(function ($sub) use ($excludeApplicationId) {
                $sub->whereNull('origin_application_id')
                    ->orWhere('origin_application_id', '!=', $excludeApplicationId);
            }));

        // 1. PIN conflicts (Applications + Master Properties)
        if ($pin !== '') {
            $pinHits = $baseAppQuery()
                ->whereHas('propertyDetail', fn ($q) => $q->whereRaw('LOWER(TRIM(pin)) = ?', [$pin]))
                ->limit(5)
                ->get();

            foreach ($pinHits as $hit) {
                $isBlocking = in_array($hit->status, $blockingStatuses, true);
                $this->pushAppMatch(
                    $matches,
                    $seenKeys,
                    $hit,
                    'pin',
                    $hit->propertyDetail?->pin ?? $pin,
                    $isBlocking ? 'blocking' : 'warning',
                    $isBlocking
                        ? "PIN {$hit->propertyDetail?->pin} is already registered under {$hit->intake_ref} ({$hit->status->value})."
                        : "PIN {$hit->propertyDetail?->pin} also appears in {$hit->intake_ref} ({$hit->status->value}).",
                );
            }

            $propPinHits = $basePropQuery()
                ->whereRaw('LOWER(TRIM(pin)) = ?', [$pin])
                ->limit(5)
                ->get();

            foreach ($propPinHits as $prop) {
                $this->pushPropertyMatch(
                    $matches,
                    $seenKeys,
                    $prop,
                    'pin',
                    $prop->pin,
                    'blocking',
                    "PIN {$prop->pin} already exists in the official Property Registry ({$prop->declared_owner_name}, {$prop->record_status->value}).",
                );
            }
        }

        // 2. Title Number conflicts (Applications + Master Properties)
        if ($titleNumber !== '') {
            $titleHits = $baseAppQuery()
                ->whereHas('propertyDetail', fn ($q) => $q->whereRaw('LOWER(TRIM(title_number)) = ?', [$titleNumber]))
                ->limit(5)
                ->get();

            foreach ($titleHits as $hit) {
                $isBlocking = in_array($hit->status, $blockingStatuses, true);
                $this->pushAppMatch(
                    $matches,
                    $seenKeys,
                    $hit,
                    'titleNumber',
                    $hit->propertyDetail?->title_number ?? $titleNumber,
                    $isBlocking ? 'blocking' : 'warning',
                    $isBlocking
                        ? "Title Number {$hit->propertyDetail?->title_number} already exists under {$hit->intake_ref} ({$hit->status->value})."
                        : "Title Number {$hit->propertyDetail?->title_number} also appears in {$hit->intake_ref} ({$hit->status->value}).",
                );
            }

            $propTitleHits = $basePropQuery()
                ->whereRaw('LOWER(TRIM(title_number)) = ?', [$titleNumber])
                ->limit(5)
                ->get();

            foreach ($propTitleHits as $prop) {
                $this->pushPropertyMatch(
                    $matches,
                    $seenKeys,
                    $prop,
                    'titleNumber',
                    (string) $prop->title_number,
                    'blocking',
                    "Title Number {$prop->title_number} already exists in the official Property Registry under PIN {$prop->pin}.",
                );
            }
        }

        // 3. ARP Number (Warning)
        if ($arp !== '') {
            $arpHits = $baseAppQuery()
                ->whereHas('propertyDetail', fn ($q) => $q->whereRaw('LOWER(TRIM(arp_number)) = ?', [$arp]))
                ->limit(5)
                ->get();

            foreach ($arpHits as $hit) {
                $this->pushAppMatch(
                    $matches,
                    $seenKeys,
                    $hit,
                    'arpNumber',
                    $hit->propertyDetail?->arp_number ?? $arp,
                    'warning',
                    "ARP Number {$hit->propertyDetail?->arp_number} is already recorded under {$hit->intake_ref} ({$hit->status->value}).",
                );
            }

            $propArpHits = $basePropQuery()
                ->whereRaw('LOWER(TRIM(arp_number)) = ?', [$arp])
                ->limit(5)
                ->get();

            foreach ($propArpHits as $prop) {
                $this->pushPropertyMatch(
                    $matches,
                    $seenKeys,
                    $prop,
                    'arpNumber',
                    (string) $prop->arp_number,
                    'warning',
                    "ARP Number {$prop->arp_number} matches Property Master Record PIN {$prop->pin}.",
                );
            }
        }

        // 4. Survey / Plan Number (Warning)
        if ($surveyNumber !== '') {
            $surveyHits = $baseAppQuery()
                ->whereHas('propertyDetail', fn ($q) => $q->whereRaw('LOWER(TRIM(survey_number)) = ?', [$surveyNumber]))
                ->limit(5)
                ->get();

            foreach ($surveyHits as $hit) {
                $this->pushAppMatch(
                    $matches,
                    $seenKeys,
                    $hit,
                    'surveyNumber',
                    $hit->propertyDetail?->survey_number ?? $surveyNumber,
                    'warning',
                    "Survey Plan / Number {$hit->propertyDetail?->survey_number} also appears under {$hit->intake_ref} ({$hit->status->value}).",
                );
            }

            $propSurveyHits = $basePropQuery()
                ->whereRaw('LOWER(TRIM(survey_number)) = ?', [$surveyNumber])
                ->limit(5)
                ->get();

            foreach ($propSurveyHits as $prop) {
                $this->pushPropertyMatch(
                    $matches,
                    $seenKeys,
                    $prop,
                    'surveyNumber',
                    (string) $prop->survey_number,
                    'warning',
                    "Survey Number {$prop->survey_number} already appears in Property Master Record PIN {$prop->pin}.",
                );
            }
        }

        // 5. Barangay + Cadastral Lot / Block (Warning)
        if ($barangay !== '' && $lotNo !== '') {
            $lotHits = $baseAppQuery()
                ->where('barangay', $barangay)
                ->whereHas('propertyDetail', function ($q) use ($lotNo, $blockNo) {
                    $q->whereRaw('LOWER(TRIM(cadastral_lot_no)) = ?', [$lotNo]);
                    if ($blockNo !== '') {
                        $q->whereRaw('LOWER(TRIM(block_no)) = ?', [$blockNo]);
                    }
                })
                ->limit(5)
                ->get();

            foreach ($lotHits as $hit) {
                $lotDesc = "Lot {$hit->propertyDetail?->cadastral_lot_no}"
                    .($hit->propertyDetail?->block_no ? ", Block {$hit->propertyDetail?->block_no}" : '');
                $this->pushAppMatch(
                    $matches,
                    $seenKeys,
                    $hit,
                    'cadastralLotNo',
                    $lotDesc,
                    'warning',
                    "{$lotDesc} in {$barangay} already exists under {$hit->intake_ref} ({$hit->status->value}).",
                );
            }

            $propLotHits = $basePropQuery()
                ->where('barangay', $barangay)
                ->whereRaw('LOWER(TRIM(cadastral_lot_no)) = ?', [$lotNo])
                ->when($blockNo !== '', fn ($q) => $q->whereRaw('LOWER(TRIM(block_no)) = ?', [$blockNo]))
                ->limit(5)
                ->get();

            foreach ($propLotHits as $prop) {
                $lotDesc = "Lot {$prop->cadastral_lot_no}".($prop->block_no ? ", Block {$prop->block_no}" : '');
                $this->pushPropertyMatch(
                    $matches,
                    $seenKeys,
                    $prop,
                    'cadastralLotNo',
                    $lotDesc,
                    'warning',
                    "{$lotDesc} in {$barangay} already exists in Property Master Record PIN {$prop->pin}.",
                );
            }
        }

        // 6. Existing Tax Declaration Number check (Warning)
        $tdCheck = $tdNumber !== '' ? $tdNumber : $arp;
        if ($tdCheck !== '') {
            $tdHits = TaxDeclaration::query()
                ->with('assessment.application')
                ->whereRaw('LOWER(TRIM(td_number)) = ?', [$tdCheck])
                ->limit(5)
                ->get();

            foreach ($tdHits as $td) {
                $app = $td->assessment?->application;
                if ($app && $excludeApplicationId && $app->id === $excludeApplicationId) {
                    continue;
                }
                $dedupeKey = "td:{$td->id}:tdNumber";
                if (isset($seenKeys[$dedupeKey])) {
                    continue;
                }
                $seenKeys[$dedupeKey] = true;
                $matches[] = [
                    'field' => 'tdNumber',
                    'severity' => 'warning',
                    'value' => $td->td_number,
                    'applicationId' => $app?->id,
                    'propertyId' => $app?->property_id,
                    'intakeRef' => $td->td_number,
                    'taxpayerName' => $td->owner_name,
                    'barangay' => $td->barangay,
                    'status' => $td->status,
                    'message' => "Tax Declaration {$td->td_number} is already issued for {$td->owner_name} in {$td->barangay} ({$td->status}).",
                ];
            }
        }

        return [
            'hasBlocking' => collect($matches)->contains(fn ($m) => $m['severity'] === 'blocking'),
            'hasWarnings' => collect($matches)->contains(fn ($m) => $m['severity'] === 'warning'),
            'matches' => $matches,
        ];
    }

    public function checkApplication(Application $application): array
    {
        $application->loadMissing(['propertyDetail', 'location']);

        return $this->check([
            'pin' => $application->propertyDetail?->pin,
            'arpNumber' => $application->propertyDetail?->arp_number,
            'titleType' => $application->propertyDetail?->title_type,
            'titleNumber' => $application->propertyDetail?->title_number,
            'surveyNumber' => $application->propertyDetail?->survey_number,
            'barangay' => $application->location?->barangay ?? $application->barangay,
            'cadastralLotNo' => $application->propertyDetail?->cadastral_lot_no,
            'blockNo' => $application->propertyDetail?->block_no,
        ], $application->id);
    }

    private function normalize(?string $value): string
    {
        return strtolower(trim((string) $value));
    }

    private function pushAppMatch(
        array &$matches,
        array &$seenKeys,
        Application $hit,
        string $field,
        string $value,
        string $severity,
        string $message,
    ): void {
        $dedupeKey = "app:{$hit->id}:{$field}";
        if (isset($seenKeys[$dedupeKey])) {
            return;
        }
        $seenKeys[$dedupeKey] = true;

        $matches[] = [
            'field' => $field,
            'severity' => $severity,
            'value' => $value,
            'applicationId' => $hit->id,
            'propertyId' => $hit->property_id,
            'intakeRef' => $hit->intake_ref,
            'taxpayerName' => $hit->taxpayer_name,
            'barangay' => $hit->barangay,
            'status' => $hit->status instanceof \BackedEnum ? $hit->status->value : (string) $hit->status,
            'message' => $message,
        ];
    }

    private function pushPropertyMatch(
        array &$matches,
        array &$seenKeys,
        Property $prop,
        string $field,
        string $value,
        string $severity,
        string $message,
    ): void {
        // Deduplicate if the origin application already reported this exact conflict
        if ($prop->origin_application_id && isset($seenKeys["app:{$prop->origin_application_id}:{$field}"])) {
            return;
        }
        $dedupeKey = "prop:{$prop->id}:{$field}";
        if (isset($seenKeys[$dedupeKey])) {
            return;
        }
        $seenKeys[$dedupeKey] = true;

        $matches[] = [
            'field' => $field,
            'severity' => $severity,
            'value' => $value,
            'applicationId' => $prop->origin_application_id,
            'propertyId' => $prop->id,
            'intakeRef' => $prop->originApplication?->intake_ref ?? $prop->pin,
            'taxpayerName' => $prop->declared_owner_name,
            'barangay' => $prop->barangay,
            'status' => $prop->record_status instanceof \BackedEnum ? $prop->record_status->value : (string) $prop->record_status,
            'message' => $message,
        ];
    }
}
