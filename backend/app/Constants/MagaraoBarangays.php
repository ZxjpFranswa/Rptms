<?php

namespace App\Constants;

class MagaraoBarangays
{
    // Official BLGF province & municipality codes: Camarines Sur = 026 (26), Magarao = 20
    public const PROVINCE_CODE = '026';

    public const MUNICIPALITY_CODE = '20';

    public const LIST = [
        'Barobaybay',
        'Bell (Poblacion)',
        'Carangcang',
        'Carigsa',
        'Casuray',
        'Monserrat (Poblacion)',
        'Ponong',
        'San Francisco (Poblacion)',
        'San Isidro (Poblacion)',
        'San Juan (Poblacion)',
        'San Miguel',
        'San Pantaleon (Poblacion)',
        'Santa Lucia (Poblacion)',
        'Santa Rosa',
        'Santo Tomas (Poblacion)',
    ];

    public const BARANGAY_CODES = [
        'Barobaybay' => '0001',
        'Bell (Poblacion)' => '0002',
        'Carangcang' => '0003',
        'Carigsa' => '0004',
        'Casuray' => '0005',
        'Monserrat (Poblacion)' => '0006',
        'Ponong' => '0007',
        'San Francisco (Poblacion)' => '0008',
        'San Isidro (Poblacion)' => '0009',
        'San Juan (Poblacion)' => '0010',
        'San Miguel' => '0011',
        'San Pantaleon (Poblacion)' => '0012',
        'Santa Lucia (Poblacion)' => '0013',
        'Santa Rosa' => '0014',
        'Santo Tomas (Poblacion)' => '0015',
    ];

    public const LEGACY_MAP = [
        'Poblacion' => 'Bell (Poblacion)',
        'Barangay Poblacion' => 'Bell (Poblacion)',
        'San Isidro' => 'San Isidro (Poblacion)',
        'Barangay San Isidro' => 'San Isidro (Poblacion)',
        'San Juan' => 'San Juan (Poblacion)',
        'Barangay San Juan' => 'San Juan (Poblacion)',
        'Santa Maria' => 'Santa Rosa',
        'Barangay Santa Maria' => 'Santa Rosa',
        'San Pedro' => 'San Pantaleon (Poblacion)',
        'Barangay San Pedro' => 'San Pantaleon (Poblacion)',
        'Malobago' => 'Barobaybay',
        'Oas' => 'Carangcang',
        'Tumaring' => 'Casuray',
        'Bagtasin' => 'Santa Rosa',
    ];

    public static function canonicalize(?string $barangay): ?string
    {
        $trimmed = trim((string) $barangay);
        if ($trimmed === '') {
            return null;
        }

        if (isset(self::LEGACY_MAP[$trimmed])) {
            return self::LEGACY_MAP[$trimmed];
        }

        foreach (self::LEGACY_MAP as $legacy => $canonical) {
            if (strcasecmp($legacy, $trimmed) === 0) {
                return $canonical;
            }
        }

        foreach (self::LIST as $canonical) {
            if (strcasecmp($canonical, $trimmed) === 0) {
                return $canonical;
            }
        }

        return null;
    }

    public static function codeFor(?string $barangay): ?string
    {
        $canonical = self::canonicalize($barangay);

        return $canonical ? (self::BARANGAY_CODES[$canonical] ?? null) : null;
    }
}
