<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationLandPhoto;
use App\Services\AuditService;
use App\Services\DocumentStorageService;
use App\Services\StoragePathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LandPhotoController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly StoragePathResolver $paths,
        private readonly DocumentStorageService $documents,
    ) {}

    /**
     * Get all land photos for an application.
     */
    public function index(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $photos = $application->landPhotos()
            ->with('uploader:id,full_name')
            ->get()
            ->map(function (ApplicationLandPhoto $photo) use ($application) {
                return [
                    'id' => $photo->id,
                    'application_id' => $photo->application_id,
                    'title' => $photo->title,
                    'category' => $photo->category,
                    'file_name' => $photo->file_name,
                    'original_file_name' => $photo->original_file_name,
                    'storage_folder' => StoragePathResolver::extractStorageFolder($photo->storage_path),
                    'file_size' => $photo->file_size,
                    'mime_type' => $photo->mime_type,
                    'caption' => $photo->caption,
                    'uploader' => $photo->uploader?->full_name,
                    'created_at' => $photo->created_at,
                    'url' => url("/api/applications/{$application->id}/land-photos/{$photo->id}"),
                ];
            });

        return response()->json($photos);
    }

    /**
     * Upload a new picture/image of the land.
     */
    public function store(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        if ($lockError = $this->checkMutationLock($request, $application)) {
            return $lockError;
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:50'],
            'caption' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:12288'], // up to 12MB image
        ]);

        $file = $request->file('file');
        $existingCount = $application->landPhotos()->count();
        $maxPhotos = (int) config('filesystems.max_land_photos_per_application', 10);
        if ($maxPhotos > 0 && $existingCount >= $maxPhotos) {
            throw ValidationException::withMessages([
                'file' => "Maximum of {$maxPhotos} land photos per registration reached. Delete an existing photo before uploading a new one.",
            ]);
        }

        $this->documents->assertWithinApplicationStorageQuota($application, (int) $file->getSize());

        $category = trim((string) ($data['category'] ?? '')) ?: 'Ground View';
        $sequence = $existingCount + 1;
        $stored = $this->paths->storeLandPhoto($application, $category, $file, $sequence);

        try {
            $photo = ApplicationLandPhoto::create([
                'application_id' => $application->id,
                'title' => $data['title'],
                'category' => $category,
                'file_name' => $stored['file_name'],
                'original_file_name' => $stored['original_file_name'],
                'file_size' => $stored['file_size'],
                'mime_type' => $stored['mime_type'] ?: 'image/jpeg',
                'storage_path' => $stored['storage_path'],
                'caption' => $data['caption'] ?? null,
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (Throwable $e) {
            if ($this->paths->documentsDisk()->exists($stored['storage_path'])) {
                $this->paths->documentsDisk()->delete($stored['storage_path']);
            }

            throw $e;
        }

        $this->audit->log(
            $request->user(),
            'Uploaded Land Photo',
            $application->intake_ref,
            "{$photo->title} ({$photo->category})",
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            newValues: [
                'photo_id' => $photo->id,
                'title' => $photo->title,
                'category' => $photo->category,
                'file_name' => $photo->file_name,
                'original_file_name' => $photo->original_file_name,
                'storage_folder' => $stored['storage_folder'],
            ],
        );

        return response()->json([
            'id' => $photo->id,
            'application_id' => $photo->application_id,
            'title' => $photo->title,
            'category' => $photo->category,
            'file_name' => $photo->file_name,
            'original_file_name' => $photo->original_file_name,
            'storage_folder' => $stored['storage_folder'],
            'file_size' => $photo->file_size,
            'mime_type' => $photo->mime_type,
            'caption' => $photo->caption,
            'uploader' => $request->user()->full_name,
            'created_at' => $photo->created_at,
            'url' => url("/api/applications/{$application->id}/land-photos/{$photo->id}"),
        ], 201);
    }

    /**
     * Stream the land photo image.
     */
    public function show(Application $application, ApplicationLandPhoto $photo): Response
    {
        $this->authorize('view', $application);

        if ($photo->application_id !== $application->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        if (! $photo->storage_path || ! $this->paths->documentsDisk()->exists($photo->storage_path)) {
            return response()->json(['message' => 'Image file not found.'], 404);
        }

        return $this->paths->streamFileResponse(
            $photo->storage_path,
            $photo->file_name,
            $photo->mime_type ?: 'image/jpeg',
            'land-photo.jpg',
        );
    }

    /**
     * Delete a land photo.
     */
    public function destroy(Request $request, Application $application, ApplicationLandPhoto $photo): JsonResponse
    {
        $this->authorize('view', $application);

        if ($lockError = $this->checkMutationLock($request, $application)) {
            return $lockError;
        }

        if ($photo->application_id !== $application->id) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $title = $photo->title;
        $photoId = $photo->id;

        if ($photo->storage_path && $this->paths->documentsDisk()->exists($photo->storage_path)) {
            $this->paths->documentsDisk()->delete($photo->storage_path);
        }

        $photo->delete();

        $this->audit->log(
            $request->user(),
            'Deleted Land Photo',
            $application->intake_ref,
            $title,
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            oldValues: ['photo_id' => $photoId, 'title' => $title],
        );

        return response()->json(['message' => 'Land photo deleted successfully.']);
    }

    /**
     * Enforce status- and role-based record locking for Land Photo uploads/deletes:
     * - Rejected applications are permanently locked (422).
     * - Clerks cannot mutate photos while application is Under_Review or On_Hold (403).
     * - Active properties are locked once their Assessment reaches UnderReview, Approved, or Authorized (422).
     * - Active properties with no Assessment yet or Draft/Returned Assessment allow site photo upload for appraisal.
     */
    private function checkMutationLock(Request $request, Application $application): ?JsonResponse
    {
        if ($application->status === ApplicationStatus::Rejected) {
            return response()->json([
                'message' => 'Land photos cannot be modified on a rejected registration.',
            ], 422);
        }

        $user = $request->user();
        if (
            $user?->role === UserRole::AssessmentClerk
            && in_array($application->status, [ApplicationStatus::UnderReview, ApplicationStatus::OnHold], true)
        ) {
            return response()->json([
                'message' => 'Land photos are locked for Assessment Clerks while the registration is Under Review or On Hold.',
            ], 403);
        }

        if ($application->status === ApplicationStatus::Active) {
            $assessment = $application->assessment;
            $lockedStatuses = $user?->role === UserRole::MunicipalAssessor
                ? ['Approved', 'Authorized']
                : ['UnderReview', 'Approved', 'Authorized'];

            if ($assessment && in_array($assessment->status, $lockedStatuses, true)) {
                return response()->json([
                    'message' => 'Land photos are locked because this property assessment is already under review or authorized.',
                ], 422);
            }
        }

        return null;
    }
}
