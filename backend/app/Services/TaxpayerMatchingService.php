<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Property;
use App\Models\TaxDeclaration;
use App\Models\Taxpayer;
use App\Models\TaxpayerAccountRequest;

class TaxpayerMatchingService
{
    /**
     * Automatically score existing Taxpayer master records against a self-registration
     * verification request to recommend 1-click Link vs Create New Owner.
     *
     * @return array{
     *     recommendedAction: string,
     *     recommendedTaxpayerId: string|null,
     *     summary: string,
     *     candidates: array<int, array<string, mixed>>
     * }
     */
    public function evaluate(TaxpayerAccountRequest $request): array
    {
        $request->loadMissing('user');

        $reqTin = $this->digits($request->tin);
        $reqContact = $this->normalizePhone($request->contact);
        $reqEmail = strtolower(trim((string) ($request->user?->email ?? '')));
        $reqClaim = trim((string) ($request->claimed_reference ?? ''));
        $reqOwnerType = trim((string) ($request->owner_type ?? 'Individual')) ?: 'Individual';
        $reqCorporate = $this->normalizeText($request->corporate_name);
        $reqLast = $this->normalizeText($request->last_name);
        $reqFirst = $this->normalizeText($request->first_name);
        $reqFullTokens = $this->tokens(
            $reqOwnerType !== 'Individual' && $reqCorporate !== ''
                ? $reqCorporate
                : trim("{$reqFirst} {$reqLast}"),
        );

        // Identify any Taxpayer IDs directly matched via claimed TD / PIN / ARP / Intake Ref
        $claimedTaxpayerIds = $this->resolveClaimedReferenceTaxpayerIds($reqClaim);

        $taxpayers = Taxpayer::query()
            ->with(['user:id,taxpayer_id,username,status'])
            ->withCount(['properties', 'applications'])
            ->get();

        $candidates = [];

        foreach ($taxpayers as $tp) {
            $score = 0;
            $reasons = [];

            $tpTin = $this->digits($tp->tin);
            if ($reqTin !== '' && strlen($reqTin) >= 9 && $tpTin === $reqTin) {
                $score += 60;
                $reasons[] = 'Exact TIN match';
            }

            if (isset($claimedTaxpayerIds[$tp->id])) {
                $score += 50;
                $reasons[] = "Owns claimed reference ({$reqClaim})";
            }

            $tpContact = $this->normalizePhone($tp->contact);
            if ($reqContact !== '' && strlen($reqContact) >= 7 && $tpContact === $reqContact) {
                $score += 25;
                $reasons[] = 'Exact contact number match';
            }

            $tpEmail = strtolower(trim((string) ($tp->email ?? '')));
            if ($reqEmail !== '' && $tpEmail !== '' && $tpEmail === $reqEmail) {
                $score += 20;
                $reasons[] = 'Exact email match';
            }

            $tpCorporate = $this->normalizeText($tp->corporate_name);
            $tpLast = $this->normalizeText($tp->last_name);
            $tpFirst = $this->normalizeText($tp->first_name);

            if ($reqOwnerType !== 'Individual' && $reqCorporate !== '' && $tpCorporate !== '') {
                if ($reqCorporate === $tpCorporate) {
                    $score += 35;
                    $reasons[] = 'Exact organization name match';
                } elseif (str_contains($tpCorporate, $reqCorporate) || str_contains($reqCorporate, $tpCorporate)) {
                    $score += 20;
                    $reasons[] = 'Partial organization name match';
                }
            } elseif ($reqLast !== '' && $tpLast !== '') {
                if ($reqLast === $tpLast && $reqFirst !== '' && $tpFirst === $reqFirst) {
                    $score += 35;
                    $reasons[] = 'Exact full name match';
                } elseif ($reqLast === $tpLast && $reqFirst !== '' && $tpFirst !== '' && (str_starts_with($tpFirst, $reqFirst) || str_starts_with($reqFirst, $tpFirst))) {
                    $score += 25;
                    $reasons[] = 'Last name & first name prefix match';
                } elseif ($reqLast === $tpLast) {
                    $score += 15;
                    $reasons[] = 'Same surname';
                }
            }

            // Token overlap boost for multi-word names when no exact name match triggered
            if ($score > 0 && count($reqFullTokens) >= 2 && ! in_array('Exact full name match', $reasons, true) && ! in_array('Exact organization name match', $reasons, true)) {
                $tpTokens = $this->tokens(
                    ($tp->owner_type ?? 'Individual') !== 'Individual' && $tpCorporate !== ''
                        ? $tpCorporate
                        : trim("{$tpFirst} {$tpLast}"),
                );
                $overlap = count(array_intersect($reqFullTokens, $tpTokens));
                if ($overlap >= 2) {
                    $score += 10;
                    $reasons[] = 'Strong name keyword overlap';
                }
            }

            if ($score < 20) {
                continue;
            }

            $score = min(100, $score);
            $linkedUser = $tp->user;
            $alreadyLinked = $linkedUser !== null
                && $linkedUser->id !== $request->user_id
                && in_array($linkedUser->status, [UserStatus::Active, UserStatus::Suspended], true);

            $confidence = $score >= 65 ? 'high' : ($score >= 40 ? 'medium' : 'low');

            $candidates[] = [
                'taxpayer' => [
                    'id' => $tp->id,
                    'ownerType' => $tp->owner_type ?? 'Individual',
                    'corporateName' => $tp->corporate_name,
                    'lastName' => $tp->last_name,
                    'firstName' => $tp->first_name,
                    'middleName' => $tp->middle_name,
                    'suffix' => $tp->suffix,
                    'displayName' => $tp->display_name,
                    'tin' => $tp->tin,
                    'contact' => $tp->contact,
                    'email' => $tp->email,
                    'address' => $tp->address,
                    'propertiesCount' => (int) ($tp->properties_count ?? 0),
                    'applicationsCount' => (int) ($tp->applications_count ?? 0),
                ],
                'score' => $score,
                'confidence' => $confidence,
                'reasons' => $reasons,
                'alreadyLinked' => $alreadyLinked,
                'linkedUsername' => $alreadyLinked ? $linkedUser?->username : null,
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['alreadyLinked'] !== $b['alreadyLinked']) {
                return $a['alreadyLinked'] ? 1 : -1;
            }

            return $b['score'] <=> $a['score'];
        });

        $candidates = array_slice($candidates, 0, 5);

        $topEligible = null;
        foreach ($candidates as $cand) {
            if (! $cand['alreadyLinked']) {
                $topEligible = $cand;
                break;
            }
        }

        $topAny = $candidates[0] ?? null;

        if ($topEligible && $topEligible['score'] >= 65) {
            $reasonText = implode(', ', $topEligible['reasons']);

            return [
                'recommendedAction' => 'link',
                'recommendedTaxpayerId' => $topEligible['taxpayer']['id'],
                'summary' => "High-confidence match ({$topEligible['score']}%) found: {$topEligible['taxpayer']['displayName']} ({$reasonText}). Ready for 1-click link & approve.",
                'candidates' => $candidates,
            ];
        }

        if ($topAny && $topAny['alreadyLinked'] && $topAny['score'] >= 65) {
            return [
                'recommendedAction' => 'review',
                'recommendedTaxpayerId' => null,
                'summary' => "Matching owner ({$topAny['taxpayer']['displayName']}) is already linked to account '{$topAny['linkedUsername']}'. Manual identity review required before approving.",
                'candidates' => $candidates,
            ];
        }

        if ($topEligible && $topEligible['score'] >= 40) {
            return [
                'recommendedAction' => 'review',
                'recommendedTaxpayerId' => $topEligible['taxpayer']['id'],
                'summary' => "Possible existing owner match ({$topEligible['score']}%) found: {$topEligible['taxpayer']['displayName']}. Verify against the uploaded Government ID before linking or creating.",
                'candidates' => $candidates,
            ];
        }

        return [
            'recommendedAction' => 'create',
            'recommendedTaxpayerId' => null,
            'summary' => 'No matching existing taxpayer profile found in the registry. Safe to create a new verified owner profile in 1 click.',
            'candidates' => $candidates,
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function resolveClaimedReferenceTaxpayerIds(string $claimed): array
    {
        if ($claimed === '') {
            return [];
        }

        $normalized = strtolower(trim($claimed));
        $ids = [];

        $propMatches = Property::query()
            ->where(function ($q) use ($normalized) {
                $q->whereRaw('LOWER(TRIM(pin)) = ?', [$normalized])
                    ->orWhereRaw('LOWER(TRIM(arp_number)) = ?', [$normalized]);
            })
            ->whereNotNull('taxpayer_id')
            ->pluck('taxpayer_id')
            ->all();

        foreach ($propMatches as $id) {
            $ids[(string) $id] = true;
        }

        $appMatches = Application::query()
            ->visibleToStaff()
            ->whereRaw('LOWER(TRIM(intake_ref)) = ?', [$normalized])
            ->whereNotNull('taxpayer_id')
            ->pluck('taxpayer_id')
            ->all();

        foreach ($appMatches as $id) {
            $ids[(string) $id] = true;
        }

        $tdMatches = TaxDeclaration::query()
            ->with('assessment.application:id,taxpayer_id')
            ->where(function ($q) use ($normalized) {
                $q->whereRaw('LOWER(TRIM(td_number)) = ?', [$normalized])
                    ->orWhereRaw('LOWER(TRIM(previous_td_number)) = ?', [$normalized]);
            })
            ->get();

        foreach ($tdMatches as $td) {
            $tpId = $td->assessment?->application?->taxpayer_id;
            if ($tpId) {
                $ids[(string) $tpId] = true;
            }
        }

        return $ids;
    }

    private function digits(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value) ?? '';
    }

    private function normalizePhone(?string $phone): string
    {
        $digits = $this->digits($phone);
        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }

    private function normalizeText(?string $value): string
    {
        $lower = strtolower(trim((string) $value));
        $cleaned = preg_replace('/[^a-z0-9\s]/', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        return array_values(array_unique(array_filter(
            explode(' ', $normalized),
            static fn (string $token): bool => strlen($token) >= 2,
        )));
    }
}
