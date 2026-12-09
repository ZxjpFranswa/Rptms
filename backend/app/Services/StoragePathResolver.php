<?php

namespace App\Services;

use App\Constants\DocumentTypes;
use App\Models\Application;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class StoragePathResolver
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Resolve the configured Laravel filesystem disk for private documents & photos.
     * Defaults to "local" in development/tests; switch to "s3" (R2/S3/MinIO) via env.
     */
    public function documentsDiskName(): string
    {
        $disk = trim((string) config('filesystems.documents_disk', 'local'));

        return $disk !== '' ? $disk : 'local';
    }

    public function documentsDisk(): Filesystem
    {
        return Storage::disk($this->documentsDiskName());
    }

    /**
     * Stream an authorized private file with safe headers, browser caching, and
     * optional Nginx X-Accel-Redirect offload so PHP-FPM workers are freed immediately.
     */
    public function streamFileResponse(
        string $storagePath,
        ?string $downloadName,
        string $contentType,
        string $fallbackName = 'document',
    ): Response {
        $safeName = self::sanitizeDownloadName($downloadName, $fallbackName);
        $headers = [
            'Content-Type' => $contentType ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
        ];

        $accelPrefix = rtrim(trim((string) config('filesystems.documents_accel_redirect_prefix', '')), '/');
        if ($accelPrefix !== '' && $this->documentsDiskName() === 'local') {
            $normalizedPath = ltrim(str_replace('\\', '/', $storagePath), '/');

            return response('', 200, array_merge($headers, [
                'X-Accel-Redirect' => "{$accelPrefix}/{$normalizedPath}",
            ]));
        }

        return $this->documentsDisk()->response($storagePath, $safeName, $headers);
    }

    /**
     * Generate a short-lived signed URL when using S3-compatible object storage (R2/S3/MinIO).
     */
    public function temporaryUrl(string $storagePath, int $ttlMinutes = 5): ?string
    {
        $disk = $this->documentsDisk();
        if (! method_exists($disk, 'temporaryUrl')) {
            return null;
        }

        try {
            return $disk->temporaryUrl($storagePath, now()->addMinutes(max(1, $ttlMinutes)));
        } catch (\Throwable) {
            return null;
        }
    }

    public function applicationYear(Application $application): string
    {
        if (preg_match('/^INT-(\d{4})-/i', (string) $application->intake_ref, $matches) === 1) {
            return $matches[1];
        }

        if ($application->created_at instanceof Carbon) {
            return $application->created_at->format('Y');
        }

        return now()->format('Y');
    }

    public function sanitizeSegment(string $value, string $fallback = 'ITEM', int $maxLen = 40): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($value)) ?? '';
        $cleaned = preg_replace('/-+/', '-', $cleaned) ?? '';
        $cleaned = trim($cleaned, '-_');

        if ($maxLen > 0 && strlen($cleaned) > $maxLen) {
            $cleaned = rtrim(substr($cleaned, 0, $maxLen), '-_');
        }

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    public function applicationRefSegment(Application $application): string
    {
        $rawRef = trim((string) $application->intake_ref);
        if ($rawRef !== '') {
            return strtoupper($this->sanitizeSegment($rawRef, 'APP', 32));
        }

        $shortId = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $application->id) ?? '', 0, 8));

        return 'APP-'.($shortId !== '' ? $shortId : 'DRAFT');
    }

    public function applicationRootFolder(Application $application): string
    {
        return "applications/{$this->applicationYear($application)}/{$this->applicationRefSegment($application)}";
    }

    public function applicationDocumentFolder(Application $application, string $type): string
    {
        return $this->applicationRootFolder($application).'/'.DocumentTypes::folderSlugFor($type);
    }

    public function buildApplicationDocumentName(
        Application $application,
        string $type,
        int $version,
        string $extension,
        ?string $dateStamp = null,
        ?string $uid = null,
    ): string {
        $ref = $this->applicationRefSegment($application);
        $code = DocumentTypes::fileCodeFor($type);
        $date = $dateStamp ?: now()->format('Ymd');
        $ver = max(1, $version);
        $hex = $uid ?: bin2hex(random_bytes(3));
        $ext = strtolower(ltrim($extension, '.')) ?: 'bin';

        return "{$ref}_{$code}_{$date}_v{$ver}_{$hex}.{$ext}";
    }

    /**
     * Store a supporting property registration document inside its dedicated
     * applications/{YYYY}/{INTAKE_REF}/{doc-slug}/ directory with a canonical filename.
     *
     * @return array{
     *     storage_path: string,
     *     storage_folder: string,
     *     file_name: string,
     *     original_file_name: string|null,
     *     mime_type: string,
     *     file_size: int
     * }
     */
    public function storeApplicationDocument(
        Application $application,
        string $type,
        UploadedFile $file,
        int $version,
    ): array {
        $mime = (string) ($file->getMimeType() ?: 'application/octet-stream');
        $originalName = $this->sanitizeOriginalName($file->getClientOriginalName());
        $ext = DocumentTypes::extensionForMime($mime, $originalName);

        $folder = $this->applicationDocumentFolder($application, $type);
        $fileName = $this->buildApplicationDocumentName($application, $type, $version, $ext);

        $storedPath = $file->storeAs($folder, $fileName, $this->documentsDiskName());
        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Failed to store uploaded registration document.');
        }

        return [
            'storage_path' => $storedPath,
            'storage_folder' => $folder,
            'file_name' => $fileName,
            'original_file_name' => $originalName,
            'mime_type' => $mime,
            'file_size' => (int) $file->getSize(),
        ];
    }

    public function landPhotoFolder(Application $application, ?string $category): string
    {
        return $this->applicationRootFolder($application).'/land-photos/'.DocumentTypes::landPhotoCategorySlug($category);
    }

    public function buildLandPhotoName(
        Application $application,
        ?string $category,
        int $sequence,
        string $extension,
        ?string $dateStamp = null,
        ?string $uid = null,
    ): string {
        $ref = $this->applicationRefSegment($application);
        $catCode = DocumentTypes::landPhotoCategoryCode($category);
        $date = $dateStamp ?: now()->format('Ymd');
        $seq = str_pad((string) max(1, $sequence), 2, '0', STR_PAD_LEFT);
        $hex = $uid ?: bin2hex(random_bytes(3));
        $ext = strtolower(ltrim($extension, '.')) ?: 'jpg';

        return "{$ref}_PHOTO_{$catCode}_{$date}_{$seq}_{$hex}.{$ext}";
    }

    /**
     * Store a site/land photo inside applications/{YYYY}/{INTAKE_REF}/land-photos/{category-slug}/.
     *
     * @return array{
     *     storage_path: string,
     *     storage_folder: string,
     *     file_name: string,
     *     original_file_name: string|null,
     *     mime_type: string,
     *     file_size: int
     * }
     */
    public function storeLandPhoto(
        Application $application,
        ?string $category,
        UploadedFile $file,
        int $sequence,
    ): array {
        $mime = (string) ($file->getMimeType() ?: 'image/jpeg');
        $originalName = $this->sanitizeOriginalName($file->getClientOriginalName());
        $ext = DocumentTypes::extensionForMime($mime, $originalName);

        $folder = $this->landPhotoFolder($application, $category);
        $fileName = $this->buildLandPhotoName($application, $category, $sequence, $ext);

        $storedPath = $file->storeAs($folder, $fileName, $this->documentsDiskName());
        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Failed to store uploaded land photo.');
        }

        return [
            'storage_path' => $storedPath,
            'storage_folder' => $folder,
            'file_name' => $fileName,
            'original_file_name' => $originalName,
            'mime_type' => $mime,
            'file_size' => (int) $file->getSize(),
        ];
    }

    public function verificationRootFolder(string $username, string $requestId, ?string $year = null): string
    {
        $yr = $year ?: now()->format('Y');
        $userSlug = strtolower($this->sanitizeSegment($username, 'taxpayer', 30));
        $shortId = strtolower(substr(preg_replace('/[^A-Za-z0-9]/', '', $requestId) ?? '', 0, 8));
        $shortId = $shortId !== '' ? $shortId : 'req';

        return "taxpayer-verifications/{$yr}/{$userSlug}_{$shortId}";
    }

    public function verificationIdFolder(string $username, string $requestId, ?string $year = null): string
    {
        return $this->verificationRootFolder($username, $requestId, $year).'/government-id';
    }

    public function buildVerificationIdName(
        string $username,
        ?string $idDocumentType,
        int $version,
        string $extension,
        ?string $dateStamp = null,
        ?string $uid = null,
    ): string {
        $userCode = strtoupper($this->sanitizeSegment($username, 'TAXPAYER', 24));
        $idCode = DocumentTypes::govIdCode($idDocumentType);
        $date = $dateStamp ?: now()->format('Ymd');
        $ver = max(1, $version);
        $hex = $uid ?: bin2hex(random_bytes(3));
        $ext = strtolower(ltrim($extension, '.')) ?: 'jpg';

        return "VER_{$userCode}_{$idCode}_{$date}_v{$ver}_{$hex}.{$ext}";
    }

    /**
     * Store a taxpayer self-registration Government ID inside
     * taxpayer-verifications/{YYYY}/{username}_{shortId}/government-id/.
     *
     * @return array{
     *     storage_path: string,
     *     storage_folder: string,
     *     file_name: string,
     *     original_file_name: string|null,
     *     mime_type: string,
     *     file_size: int
     * }
     */
    public function storeVerificationId(
        string $username,
        string $requestId,
        ?string $idDocumentType,
        UploadedFile $file,
        int $version,
        ?string $year = null,
    ): array {
        $mime = (string) ($file->getMimeType() ?: 'application/octet-stream');
        $originalName = $this->sanitizeOriginalName($file->getClientOriginalName());
        $ext = DocumentTypes::extensionForMime($mime, $originalName);

        $folder = $this->verificationIdFolder($username, $requestId, $year);
        $fileName = $this->buildVerificationIdName($username, $idDocumentType, $version, $ext);

        $storedPath = $file->storeAs($folder, $fileName, $this->documentsDiskName());
        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('Failed to store taxpayer verification ID document.');
        }

        return [
            'storage_path' => $storedPath,
            'storage_folder' => $folder,
            'file_name' => $fileName,
            'original_file_name' => $originalName,
            'mime_type' => $mime,
            'file_size' => (int) $file->getSize(),
        ];
    }

    public function sanitizeOriginalName(?string $name): ?string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            return null;
        }

        $base = basename(str_replace('\\', '/', $trimmed));
        $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $base) ?? '');

        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, 255);
    }

    public static function extractStorageFolder(?string $storagePath): ?string
    {
        $trimmed = trim((string) $storagePath);
        if ($trimmed === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', $trimmed);
        $dir = dirname($normalized);

        if ($dir === '' || $dir === '.' || $dir === '/') {
            return null;
        }

        return trim($dir, '/');
    }

    public static function sanitizeDownloadName(?string $name, string $fallback = 'document'): string
    {
        $base = basename(str_replace('\\', '/', (string) ($name ?: $fallback)));
        $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', $base) ?? '';
        $safe = trim($safe, " ._\t\n\r\0\x0B");

        return $safe !== '' ? $safe : $fallback;
    }

    /**
     * Detect legacy flat UUID paths so storage:migrate-document-paths can relocate them safely.
     */
    public function isLegacyPath(?string $storagePath): bool
    {
        $trimmed = trim(str_replace('\\', '/', (string) $storagePath), '/');
        if ($trimmed === '') {
            return false;
        }

        $segments = explode('/', $trimmed);

        // Legacy registration document: applications/{uuid}/{file}
        if (count($segments) === 3 && $segments[0] === 'applications' && preg_match(self::UUID_PATTERN, $segments[1]) === 1) {
            return true;
        }

        // Legacy land photo: applications/{uuid}/land-photos/{file}
        if (
            count($segments) === 4
            && $segments[0] === 'applications'
            && preg_match(self::UUID_PATTERN, $segments[1]) === 1
            && $segments[2] === 'land-photos'
        ) {
            return true;
        }

        // Legacy taxpayer verification ID: taxpayer-verifications/{uuid}/{file}
        if (
            count($segments) === 3
            && $segments[0] === 'taxpayer-verifications'
            && preg_match(self::UUID_PATTERN, $segments[1]) === 1
        ) {
            return true;
        }

        return false;
    }
}
