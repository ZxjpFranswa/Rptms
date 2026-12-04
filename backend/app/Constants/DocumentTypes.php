<?php

namespace App\Constants;

use Illuminate\Support\Str;

class DocumentTypes
{
    public const REGISTRATION_SLOTS = [
        'Title',
        'Survey Plan',
        'Tax Declaration',
        'Deed of Sale',
        'Authorization (SPA)',
        'Affidavit',
        'CENRO Certification',
        'Barangay Certification',
        'Building Permit',
        'Certificate of Occupancy',
        'Building Plans',
        'Construction Specifications',
        'Agricultural / Crop Certification',
        'Exemption Document',
    ];

    public const TITLED_REQUIRED = [
        'Title',
        'Survey Plan',
    ];

    public const TITLED_CONDITIONAL = [
        'Tax Declaration',
        'Deed of Sale',
        'Authorization (SPA)',
    ];

    public const UNTITLED_REQUIRED = [
        'Affidavit',
        'Survey Plan',
    ];

    public const UNTITLED_CONDITIONAL = [
        'CENRO Certification',
        'Barangay Certification',
        'Deed of Sale',
    ];

    public const BUILDING_REQUIRED = [
        'Building Plans',
        'Construction Specifications',
    ];

    public const BUILDING_CONDITIONAL = [
        'Building Permit',
        'Certificate of Occupancy',
    ];

    public const PLANTS_TREES_CONDITIONAL = [
        'Agricultural / Crop Certification',
    ];

    public const ALL = [
        'Title',
        'Tax Declaration',
        'Survey Plan',
        'Barangay Certification',
        'Authorization (SPA)',
        'CENRO Certification',
        'Building Permit',
        'Certificate of Occupancy',
        'Building Plans',
        'Construction Specifications',
        'Agricultural / Crop Certification',
        'Government ID',
        'Deed of Sale',
        'Affidavit',
        'Exemption Document',
        'Ocular Inspection Report',
        'Land Photo',
    ];

    public const REQUIRED = [
        'Title',
        'Survey Plan',
    ];

    public const TITLE_TYPES = [
        'TCT',
        'OCT',
        'Untitled',
    ];

    public const PROPERTY_KINDS = [
        'Land',
        'Land with Improvements',
    ];

    public const OWNER_TYPES = [
        'Individual',
        'Corporation',
        'Government',
        'Religious / Charitable',
        'Estate / Heirs',
        'Co-Ownership',
    ];

    public const DECLARANT_CAPACITIES = [
        'Owner',
        'Authorized Representative',
        'Administrator',
        'Executor',
        'Attorney-in-Fact',
        'Co-Owner',
        'Corporate Officer',
    ];

    public const PROPERTY_TYPES = [
        'Residential',
        'Commercial',
        'Agricultural',
        'Industrial',
        'Special',
        'Timberland',
        'Mineral',
    ];

    public const BUILDING_STRUCTURAL_TYPES = [
        'Type I - Reinforced Concrete',
        'Type II - Semi-Concrete',
        'Type III - Strong Wood',
        'Type IV - Light Materials / Nipa / Bamboo',
    ];

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
    ];

    public const MIME_TO_EXT = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Dedicated folder slug per registration document type under
     * applications/{YYYY}/{INTAKE_REF}/{folder_slug}/.
     */
    public const FOLDER_SLUGS = [
        'Title' => 'title',
        'Survey Plan' => 'survey-plan',
        'Tax Declaration' => 'tax-declaration',
        'Deed of Sale' => 'deed-of-sale',
        'Authorization (SPA)' => 'authorization-spa',
        'Affidavit' => 'affidavit',
        'CENRO Certification' => 'cenro-certification',
        'Barangay Certification' => 'barangay-certification',
        'Building Permit' => 'building-permit',
        'Certificate of Occupancy' => 'certificate-of-occupancy',
        'Building Plans' => 'building-plans',
        'Construction Specifications' => 'construction-specifications',
        'Agricultural / Crop Certification' => 'agricultural-crop-certification',
        'Exemption Document' => 'exemption-document',
        'Government ID' => 'government-id',
        'Ocular Inspection Report' => 'ocular-inspection-report',
        'Land Photo' => 'land-photo',
    ];

    /**
     * Canonical uppercase filename code per registration document type.
     */
    public const FILE_CODES = [
        'Title' => 'TITLE',
        'Survey Plan' => 'SURVEY-PLAN',
        'Tax Declaration' => 'TAX-DEC',
        'Deed of Sale' => 'DEED-SALE',
        'Authorization (SPA)' => 'SPA',
        'Affidavit' => 'AFFIDAVIT',
        'CENRO Certification' => 'CENRO-CERT',
        'Barangay Certification' => 'BRGY-CERT',
        'Building Permit' => 'BLDG-PERMIT',
        'Certificate of Occupancy' => 'OCCUPANCY-CERT',
        'Building Plans' => 'BLDG-PLANS',
        'Construction Specifications' => 'CONST-SPECS',
        'Agricultural / Crop Certification' => 'AGRI-CERT',
        'Exemption Document' => 'EXEMPTION-DOC',
        'Government ID' => 'GOV-ID',
        'Ocular Inspection Report' => 'OCULAR-RPT',
        'Land Photo' => 'LAND-PHOTO',
    ];

    public const LAND_PHOTO_CATEGORY_SLUGS = [
        'Ground View' => 'ground-view',
        'Frontage / Road Access' => 'frontage-road-access',
        'Boundary Marker / Monuments' => 'boundary-markers',
        'Improvements & Crops' => 'improvements-crops',
        'Aerial / Vicinity View' => 'aerial-vicinity',
        'Other' => 'other',
    ];

    public const LAND_PHOTO_CATEGORY_CODES = [
        'Ground View' => 'GROUND',
        'Frontage / Road Access' => 'FRONTAGE',
        'Boundary Marker / Monuments' => 'BOUNDARY',
        'Improvements & Crops' => 'IMPROVEMENTS',
        'Aerial / Vicinity View' => 'AERIAL',
        'Other' => 'OTHER',
    ];

    public const GOV_ID_CODES = [
        'PhilSys National ID' => 'PHILSYS',
        "Driver's License" => 'DRIVERS-LIC',
        'Philippine Passport' => 'PASSPORT',
        'UMID / SSS / GSIS ID' => 'UMID-SSS',
        'PRC ID' => 'PRC-ID',
        'Postal ID' => 'POSTAL-ID',
        "Voter's ID" => 'VOTERS-ID',
        'Senior Citizen ID' => 'SENIOR-ID',
        'BIR TIN ID' => 'BIR-TIN',
        'Barangay / LGU Clearance ID' => 'LGU-ID',
    ];

    public static function baseType(string $type): string
    {
        return preg_replace('/\s+#\d+$/', '', trim($type)) ?? trim($type);
    }

    public static function slotIndex(string $type): ?int
    {
        if (preg_match('/\s+#(\d+)$/', trim($type), $matches)) {
            $idx = (int) $matches[1];

            return $idx >= 2 ? $idx : null;
        }

        return null;
    }

    public static function indexedType(string $baseType, int $index): string
    {
        return $index <= 1 ? $baseType : "{$baseType} #{$index}";
    }

    public static function isValidType(string $type): bool
    {
        if (in_array($type, self::ALL, true)) {
            return true;
        }

        $idx = self::slotIndex($type);
        if ($idx === null || $idx < 2 || $idx > 50) {
            return false;
        }

        $base = self::baseType($type);

        return in_array($base, self::ALL, true);
    }

    public static function folderSlugFor(string $type): string
    {
        if (isset(self::FOLDER_SLUGS[$type])) {
            return self::FOLDER_SLUGS[$type];
        }

        $idx = self::slotIndex($type);
        if ($idx !== null) {
            $base = self::baseType($type);
            if (isset(self::FOLDER_SLUGS[$base])) {
                return self::FOLDER_SLUGS[$base]."-{$idx}";
            }
        }

        $slug = Str::slug($type);

        return $slug !== '' ? $slug : 'supporting-document';
    }

    public static function fileCodeFor(string $type): string
    {
        if (isset(self::FILE_CODES[$type])) {
            return self::FILE_CODES[$type];
        }

        $idx = self::slotIndex($type);
        if ($idx !== null) {
            $base = self::baseType($type);
            if (isset(self::FILE_CODES[$base])) {
                return self::FILE_CODES[$base]."-{$idx}";
            }
        }

        $code = strtoupper(Str::slug($type));

        return $code !== '' ? substr($code, 0, 24) : 'DOCUMENT';
    }

    public static function landPhotoCategorySlug(?string $category): string
    {
        $trimmed = trim((string) $category);
        if ($trimmed !== '' && isset(self::LAND_PHOTO_CATEGORY_SLUGS[$trimmed])) {
            return self::LAND_PHOTO_CATEGORY_SLUGS[$trimmed];
        }

        $slug = Str::slug($trimmed);

        return $slug !== '' ? substr($slug, 0, 40) : 'ground-view';
    }

    public static function landPhotoCategoryCode(?string $category): string
    {
        $trimmed = trim((string) $category);
        if ($trimmed !== '' && isset(self::LAND_PHOTO_CATEGORY_CODES[$trimmed])) {
            return self::LAND_PHOTO_CATEGORY_CODES[$trimmed];
        }

        $code = strtoupper(Str::slug($trimmed));

        return $code !== '' ? substr($code, 0, 16) : 'GROUND';
    }

    public static function govIdCode(?string $idType): string
    {
        $trimmed = trim((string) $idType);
        if ($trimmed !== '' && isset(self::GOV_ID_CODES[$trimmed])) {
            return self::GOV_ID_CODES[$trimmed];
        }

        $code = strtoupper(Str::slug($trimmed));

        return $code !== '' ? substr($code, 0, 18) : 'GOV-ID';
    }

    public static function extensionForMime(?string $mime, ?string $fallbackName = null): string
    {
        $normalized = strtolower(trim((string) $mime));
        if ($normalized !== '' && isset(self::MIME_TO_EXT[$normalized])) {
            return self::MIME_TO_EXT[$normalized];
        }

        if ($fallbackName) {
            $ext = strtolower(pathinfo($fallbackName, PATHINFO_EXTENSION));
            if ($ext === 'jpeg') {
                return 'jpg';
            }
            if (in_array($ext, ['pdf', 'jpg', 'png', 'webp'], true)) {
                return $ext;
            }
        }

        return 'bin';
    }

    /**
     * Dynamic required document list for Property Registration:
     *
     * Checklist v2 (New registrations):
     * - Titled Property (TCT/OCT): Title, Survey Plan
     * - Untitled Property: Affidavit, Survey Plan
     * - Building / Improvement (Land with Improvements): adds Building Plans, Construction Specifications
     * - Non-owner declarant: adds Authorization (SPA)
     * - Tax Exemption claim: adds Exemption Document
     *
     * Checklist v1 (Pre-existing legacy applications):
     * - Government ID + (Affidavit if Untitled else Title) + (Exemption Document if taxExempt)
     *
     * @return array<int, string>
     */
    public static function requiredFor(
        ?string $titleType,
        bool $taxExempt = false,
        bool $isOwnerDeclarant = true,
        int $checklistVersion = 2,
        ?string $propertyKind = 'Land',
        int $buildingCount = 1,
    ): array {
        $isUntitled = strcasecmp(trim((string) $titleType), 'Untitled') === 0;
        $hasBuilding = strcasecmp(trim((string) $propertyKind), 'Land with Improvements') === 0;
        $resolvedBuildingCount = $hasBuilding ? max(1, min(50, $buildingCount)) : 0;

        if ($checklistVersion <= 1) {
            $required = ['Government ID'];
            $required[] = $isUntitled ? 'Affidavit' : 'Title';
            if ($taxExempt) {
                $required[] = 'Exemption Document';
            }

            return $required;
        }

        $required = $isUntitled ? self::UNTITLED_REQUIRED : self::TITLED_REQUIRED;

        if ($resolvedBuildingCount > 0) {
            for ($i = 1; $i <= $resolvedBuildingCount; $i++) {
                foreach (self::BUILDING_REQUIRED as $bType) {
                    $required[] = self::indexedType($bType, $i);
                }
            }
        }

        if (! $isOwnerDeclarant && ! in_array('Authorization (SPA)', $required, true)) {
            $required[] = 'Authorization (SPA)';
        }

        if ($taxExempt && ! in_array('Exemption Document', $required, true)) {
            $required[] = 'Exemption Document';
        }

        return array_values($required);
    }

    /**
     * Complete ordered list of applicable document slots (Required + Conditional)
     * for a given title type, property kind, declarant mode, and exemption status.
     *
     * @return array<int, string>
     */
    public static function applicableFor(
        ?string $titleType,
        bool $taxExempt = false,
        bool $isOwnerDeclarant = true,
        int $checklistVersion = 2,
        ?string $propertyKind = 'Land',
        bool $hasPlantsTrees = false,
        int $buildingCount = 1,
        int $plantsTreesCount = 0,
    ): array {
        $isUntitled = strcasecmp(trim((string) $titleType), 'Untitled') === 0;
        $hasBuilding = strcasecmp(trim((string) $propertyKind), 'Land with Improvements') === 0;
        $resolvedBuildingCount = $hasBuilding ? max(1, min(50, $buildingCount)) : 0;
        $resolvedPlantsCount = $hasPlantsTrees ? max(1, min(50, $plantsTreesCount)) : max(0, min(50, $plantsTreesCount));

        $slots = $isUntitled
            ? array_merge(self::UNTITLED_REQUIRED, self::UNTITLED_CONDITIONAL)
            : array_merge(self::TITLED_REQUIRED, self::TITLED_CONDITIONAL);

        if ($checklistVersion <= 1 && ! in_array('Government ID', $slots, true)) {
            array_unshift($slots, 'Government ID');
        }

        if (! $isOwnerDeclarant && ! in_array('Authorization (SPA)', $slots, true)) {
            $slots[] = 'Authorization (SPA)';
        }

        if ($taxExempt && ! in_array('Exemption Document', $slots, true)) {
            $slots[] = 'Exemption Document';
        }

        if ($resolvedBuildingCount > 0) {
            for ($i = 1; $i <= $resolvedBuildingCount; $i++) {
                foreach (array_merge(self::BUILDING_REQUIRED, self::BUILDING_CONDITIONAL) as $bType) {
                    $slots[] = self::indexedType($bType, $i);
                }
            }
        }

        if ($resolvedPlantsCount > 0) {
            for ($i = 1; $i <= $resolvedPlantsCount; $i++) {
                foreach (self::PLANTS_TREES_CONDITIONAL as $pType) {
                    $slots[] = self::indexedType($pType, $i);
                }
            }
        }

        return array_values(array_unique($slots));
    }

    /**
     * Conditional / situational slots for a registration given its required checklist.
     *
     * @return array<int, string>
     */
    public static function situationalFor(
        ?string $titleType,
        bool $taxExempt = false,
        bool $isOwnerDeclarant = true,
        int $checklistVersion = 2,
        ?string $propertyKind = 'Land',
        bool $hasPlantsTrees = false,
        int $buildingCount = 1,
        int $plantsTreesCount = 0,
    ): array {
        $required = self::requiredFor($titleType, $taxExempt, $isOwnerDeclarant, $checklistVersion, $propertyKind, $buildingCount);
        $applicable = self::applicableFor($titleType, $taxExempt, $isOwnerDeclarant, $checklistVersion, $propertyKind, $hasPlantsTrees, $buildingCount, $plantsTreesCount);

        return array_values(array_diff($applicable, $required));
    }
}
