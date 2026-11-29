<?php

namespace App\Services;

use App\Constants\MagaraoBarangays;
use App\Enums\ApplicationStatus;
use App\Enums\PropertyRecordStatus;
use App\Models\ApplicationPropertyDetail;
use App\Models\Property;
use Illuminate\Validation\ValidationException;

class PinSuggestionService
{
    /**
     * Suggest the next conflict-free BLGF Property Identification Number (PIN)
     * and companion ARP number for a Magarao barangay and tax-map section.
     *
     * Format: PPP-MM-BBBB-SSS-PP (e.g., 026-20-0002-001-01 for Camarines Sur = 026, Magarao = 20)
     *
     * @return array{
     *     pin: string,
     *     arpNumber: string,
     *     provinceCode: string,
     *     municipalityCode: string,
     *     barangay: string,
     *     barangayCode: string,
     *     section: string,
     *     nextParcel: int,
     *     prefix: string
     * }
     */
    public function suggestForBarangay(string $barangay, ?string $section = '001'): array
    {
        $canonicalBarangay = MagaraoBarangays::canonicalize($barangay);
        $barangayCode = $canonicalBarangay ? MagaraoBarangays::codeFor($canonicalBarangay) : null;

        if (! $canonicalBarangay || ! $barangayCode) {
            throw ValidationException::withMessages([
                'barangay' => 'Please select a valid Municipality of Magarao barangay to generate a PIN.',
            ]);
        }

        $sectionDigits = preg_replace('/\D/', '', trim((string) ($section ?? ''))) ?? '';
        $sectionNum = $sectionDigits !== '' ? max(1, min(999, (int) $sectionDigits)) : 1;
        $sectionCode = str_pad((string) $sectionNum, 3, '0', STR_PAD_LEFT);

        $basePrefix = MagaraoBarangays::PROVINCE_CODE
            .'-'.MagaraoBarangays::MUNICIPALITY_CODE
            .'-'.$barangayCode;

        $pinPrefix = "{$basePrefix}-{$sectionCode}-";

        $existingPropertyPins = Property::query()
            ->where('record_status', '!=', PropertyRecordStatus::Retired->value)
            ->where('pin', 'like', "{$pinPrefix}%")
            ->pluck('pin')
            ->all();

        $existingAppPins = ApplicationPropertyDetail::query()
            ->where('pin', 'like', "{$pinPrefix}%")
            ->whereHas('application', fn ($q) => $q->where('status', '!=', ApplicationStatus::Rejected->value))
            ->pluck('pin')
            ->all();

        $allPins = array_merge($existingPropertyPins, $existingAppPins);
        $usedNormalized = [];
        $maxParcel = 0;

        foreach ($allPins as $existingPin) {
            $trimmed = trim((string) $existingPin);
            if ($trimmed === '') {
                continue;
            }
            $usedNormalized[strtolower($trimmed)] = true;

            $suffix = substr($trimmed, strlen($pinPrefix));
            if (preg_match('/^(\d+)/', $suffix, $matches) === 1) {
                $num = (int) $matches[1];
                if ($num > $maxParcel) {
                    $maxParcel = $num;
                }
            }
        }

        $nextParcel = $maxParcel + 1;
        do {
            $parcelCode = str_pad((string) $nextParcel, 2, '0', STR_PAD_LEFT);
            $candidatePin = "{$pinPrefix}{$parcelCode}";
            if (! isset($usedNormalized[strtolower($candidatePin)])) {
                break;
            }
            $nextParcel++;
        } while ($nextParcel < 9999);

        $arpNumber = "{$basePrefix}-".str_pad((string) $nextParcel, 4, '0', STR_PAD_LEFT);

        return [
            'pin' => $candidatePin,
            'arpNumber' => $arpNumber,
            'provinceCode' => MagaraoBarangays::PROVINCE_CODE,
            'municipalityCode' => MagaraoBarangays::MUNICIPALITY_CODE,
            'barangay' => $canonicalBarangay,
            'barangayCode' => $barangayCode,
            'section' => $sectionCode,
            'nextParcel' => $nextParcel,
            'prefix' => $pinPrefix,
        ];
    }
}
