<?php

use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AssessmentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\LandPhotoController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SmvAdministrationController;
use App\Http\Controllers\Api\TaxpayerController;
use App\Http\Controllers\Api\TaxpayerDeclarationController;
use App\Http\Controllers\Api\TaxpayerRegistrationController;
use App\Http\Controllers\Api\TaxpayerVerificationController;
use App\Http\Controllers\Api\TreasurerTaxpayerController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('health', fn () => response()->json(['status' => 'ok', 'timestamp' => now()->toISOString()]));

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:15,1');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,15');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('profile', [AuthController::class, 'updateProfile']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    // Global User Notifications (All roles)
    Route::get('notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::post('notifications/{notification}/read', [\App\Http\Controllers\Api\NotificationController::class, 'markAsRead']);
    Route::post('notifications/read-all', [\App\Http\Controllers\Api\NotificationController::class, 'markAllRead']);

    // Property Registration & Management Routes (Strictly Internal PM Roles)
    Route::get('reviews', [ApplicationController::class, 'reviews'])
        ->name('reviews.index')
        ->middleware('role:Municipal Assessor,Administrator');

    Route::get('applications/summary', [ApplicationController::class, 'summary'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('applications/suggest-pin', [ApplicationController::class, 'suggestPin'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/check-duplicates', [ApplicationController::class, 'checkDuplicates'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');

    Route::get('applications', [ApplicationController::class, 'index'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications', [ApplicationController::class, 'store'])
        ->middleware('role:Assessment Clerk');
    Route::get('applications/{application}', [ApplicationController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('applications/{application}/intake-screening', [ApplicationController::class, 'intakeScreening'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/{application}/fast-track', [ApplicationController::class, 'fastTrack'])
        ->middleware('role:Assessment Clerk');
    Route::get('applications/{application}/notices', [ApplicationController::class, 'notices'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator,Taxpayer');
    Route::get('applications/{application}/notices/{fileName}', [ApplicationController::class, 'streamNotice'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator,Taxpayer');
    Route::patch('applications/{application}', [ApplicationController::class, 'update'])
        ->middleware('role:Assessment Clerk');
    Route::delete('applications/{application}', [ApplicationController::class, 'destroy'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/submit', [ApplicationController::class, 'submit'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/resubmit', [ApplicationController::class, 'resubmit'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/return-to-taxpayer', [ApplicationController::class, 'returnToTaxpayer'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/approve-documents', [ApplicationController::class, 'approveDocuments'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/approve', [ApplicationController::class, 'approve'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/hold', [ApplicationController::class, 'hold'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/resume-review', [ApplicationController::class, 'resumeReview'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/return', [ApplicationController::class, 'returnApplication'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/reject', [ApplicationController::class, 'reject'])
        ->middleware('role:Municipal Assessor');
    Route::get('applications/{application}/audit-logs', [ApplicationController::class, 'auditLogs'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');

    // Official Property Master Registry (Read-Only Registry for PM Staff & Admin)
    Route::get('properties', [PropertyController::class, 'index'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('properties/{property}', [PropertyController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');

    // Assessment & Appraisal Routes
    Route::get('assessments', [AssessmentController::class, 'index'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('assessments/calculate', [AssessmentController::class, 'calculate'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('assessments/smv', [AssessmentController::class, 'smvValues'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('assessments/building-schedule', [AssessmentController::class, 'buildingSchedule'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('assessments/plants-schedule', [AssessmentController::class, 'plantsSchedule'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('assessments/modifier-schedule', [AssessmentController::class, 'modifierSchedule'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('assessments/plants/lookup', [AssessmentController::class, 'lookupPlantValue'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('assessments/review-queue', [AssessmentController::class, 'reviewQueue'])
        ->middleware('role:Municipal Assessor');

    Route::get('applications/{application}/assessment', [AssessmentController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/{application}/assessment', [AssessmentController::class, 'store'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/assessment/sync-from-registration', [AssessmentController::class, 'syncFromRegistration'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/assessment/price-adjustments', [AssessmentController::class, 'updateLandPriceAdjustments'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/building-pricing', [AssessmentController::class, 'updateBuildingPricing'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/plant-pricing', [AssessmentController::class, 'updateCustomPlantPricing'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/taxability', [AssessmentController::class, 'updateTaxability'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/submit', [AssessmentController::class, 'submit'])
        ->middleware('role:Assessment Clerk');
    Route::post('applications/{application}/assessment/approve', [AssessmentController::class, 'approve'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/return', [AssessmentController::class, 'returnAssessment'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/reject', [AssessmentController::class, 'reject'])
        ->middleware('role:Municipal Assessor');
    Route::post('applications/{application}/assessment/reopen', [AssessmentController::class, 'reopen'])
        ->middleware('role:Assessment Clerk,Municipal Assessor');
    Route::post('applications/{application}/assessment/authorize', [AssessmentController::class, 'authorizeAssessment'])
        ->middleware('role:Municipal Assessor');

    // Reassessments for Price Changes (Increase or Decrease)
    Route::get('applications/{application}/reassessments', [AssessmentController::class, 'reassessments'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/{application}/reassessments/preview', [AssessmentController::class, 'previewReassessment'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/{application}/reassessments', [AssessmentController::class, 'storeReassessment'])
        ->middleware('role:Assessment Clerk,Municipal Assessor');
    Route::post('reassessments/{reassessment}/approve', [AssessmentController::class, 'approveReassessment'])
        ->middleware('role:Municipal Assessor');
    Route::post('reassessments/{reassessment}/reject', [AssessmentController::class, 'rejectReassessment'])
        ->middleware('role:Municipal Assessor');

    // Land Photos (Pictures image of the land)
    Route::get('applications/{application}/land-photos', [LandPhotoController::class, 'index'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('applications/{application}/land-photos', [LandPhotoController::class, 'store'])
        ->middleware(['role:Assessment Clerk,Municipal Assessor', 'throttle:uploads']);
    Route::get('applications/{application}/land-photos/{photo}', [LandPhotoController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::delete('applications/{application}/land-photos/{photo}', [LandPhotoController::class, 'destroy'])
        ->middleware('role:Assessment Clerk,Municipal Assessor');

    // Supporting Registration Documents
    Route::post('applications/{application}/documents', [DocumentController::class, 'store'])
        ->middleware(['role:Assessment Clerk', 'throttle:uploads']);
    Route::post('applications/{application}/documents/verify-all', [DocumentController::class, 'verifyAll'])
        ->middleware('role:Assessment Clerk,Municipal Assessor');
    Route::patch('applications/{application}/documents/{type}/meta', [DocumentController::class, 'updateMeta'])
        ->middleware('role:Assessment Clerk')
        ->where('type', '.*');
    Route::get('applications/{application}/documents/{type}', [DocumentController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator')
        ->where('type', '.*');
    Route::patch('applications/{application}/documents/{type}', [DocumentController::class, 'update'])
        ->middleware('role:Assessment Clerk,Municipal Assessor')
        ->where('type', '.*');
    Route::delete('applications/{application}/documents/{type}', [DocumentController::class, 'destroy'])
        ->middleware('role:Assessment Clerk')
        ->where('type', '.*');

    // Taxpayers / Owners Registry Lookup
    Route::get('taxpayers', [TaxpayerController::class, 'index'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::get('taxpayers/{taxpayer}', [TaxpayerController::class, 'show'])
        ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
    Route::post('taxpayers', [TaxpayerController::class, 'store'])
        ->middleware('role:Assessment Clerk');

    // Taxpayer Account Self-Registration Verification Queue (Staff)
    Route::prefix('taxpayer-verifications')->group(function () {
        Route::get('summary', [TaxpayerVerificationController::class, 'summary'])
            ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
        Route::get('/', [TaxpayerVerificationController::class, 'index'])
            ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
        Route::get('{verification}', [TaxpayerVerificationController::class, 'show'])
            ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
        Route::get('{verification}/matches', [TaxpayerVerificationController::class, 'matches'])
            ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');
        Route::get('{verification}/id-document', [TaxpayerVerificationController::class, 'streamIdDocument'])
            ->middleware('role:Assessment Clerk,Municipal Assessor,Administrator');

        // Assessment Clerk verification & owner-linking actions
        Route::post('{verification}/approve', [TaxpayerVerificationController::class, 'approve'])
            ->middleware('role:Assessment Clerk');
        Route::post('{verification}/request-info', [TaxpayerVerificationController::class, 'requestInfo'])
            ->middleware('role:Assessment Clerk');
        Route::post('{verification}/reject', [TaxpayerVerificationController::class, 'reject'])
            ->middleware('role:Assessment Clerk');

        // Municipal Assessor oversight suspension control
        Route::post('{verification}/suspend', [TaxpayerVerificationController::class, 'suspend'])
            ->middleware('role:Municipal Assessor');
    });

    Route::middleware('role:Administrator')->group(function () {
        Route::get('admin/smv', [SmvAdministrationController::class, 'index']);
        Route::post('admin/smv/land', [SmvAdministrationController::class, 'storeLand']);
        Route::put('admin/smv/land/{id}', [SmvAdministrationController::class, 'updateLand']);
        Route::delete('admin/smv/land/{id}', [SmvAdministrationController::class, 'deleteLand']);
        Route::post('admin/smv/buildings', [SmvAdministrationController::class, 'storeBuilding']);
        Route::put('admin/smv/buildings/{id}', [SmvAdministrationController::class, 'updateBuilding']);
        Route::delete('admin/smv/buildings/{id}', [SmvAdministrationController::class, 'deleteBuilding']);
        Route::post('admin/smv/plants', [SmvAdministrationController::class, 'storePlant']);
        Route::put('admin/smv/plants/bearing-addon', [SmvAdministrationController::class, 'updatePlantBearingAddon']);
        Route::put('admin/smv/plants/{id}', [SmvAdministrationController::class, 'updatePlant']);
        Route::delete('admin/smv/plants/{id}', [SmvAdministrationController::class, 'deletePlant']);
        Route::post('admin/smv/assessment-levels', [SmvAdministrationController::class, 'storeAssessmentLevel']);
        Route::put('admin/smv/assessment-levels/{id}', [SmvAdministrationController::class, 'updateAssessmentLevel']);
        Route::delete('admin/smv/assessment-levels/{id}', [SmvAdministrationController::class, 'deleteAssessmentLevel']);
        Route::post('admin/smv/modifiers', [SmvAdministrationController::class, 'storeModifier']);
        Route::put('admin/smv/modifiers/{id}', [SmvAdministrationController::class, 'updateModifier']);
        Route::delete('admin/smv/modifiers/{id}', [SmvAdministrationController::class, 'deleteModifier']);
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::patch('users/{user}', [UserController::class, 'update']);
        Route::patch('users/{user}/status', [UserController::class, 'updateStatus']);
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword']);
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('settings', [SettingController::class, 'show']);
        Route::patch('settings', [SettingController::class, 'update']);
    });

    // Billing & Collection Routes
    Route::prefix('billing')->group(function () {
        // Search & view dues
        Route::get('search', [\App\Http\Controllers\Api\BillingController::class, 'search']);
        Route::get('properties/{taxDeclaration}/dues', [\App\Http\Controllers\Api\BillingController::class, 'propertyDues']);
        Route::get('bills', [\App\Http\Controllers\Api\BillingController::class, 'listBills']);
        Route::get('soas', [\App\Http\Controllers\Api\BillingController::class, 'listSoas']);
        Route::get('soas/{soa}', [\App\Http\Controllers\Api\BillingController::class, 'showSoa']);
        Route::get('receipts/{payment}', [\App\Http\Controllers\Api\BillingController::class, 'showReceipt']);

        // Revenue Clerk operations
        Route::post('bills/generate', [\App\Http\Controllers\Api\BillingController::class, 'generateBill'])
            ->middleware('role:Revenue Clerk,Administrator');
        Route::post('soas', [\App\Http\Controllers\Api\BillingController::class, 'createSoa'])
            ->middleware('role:Revenue Clerk');
        Route::post('soas/{soa}/revise', [\App\Http\Controllers\Api\BillingController::class, 'reviseSoa'])
            ->middleware('role:Revenue Clerk');

        // Succeeding Quarters SOA Requests (Cashier requests, Revenue Clerk fulfills)
        Route::get('soa-requests', [\App\Http\Controllers\Api\BillingController::class, 'listSoaRequests'])
            ->middleware('role:Cashier,Revenue Clerk,Administrator');
        Route::post('soa-requests', [\App\Http\Controllers\Api\BillingController::class, 'createSoaRequest'])
            ->middleware('role:Cashier,Administrator');
        Route::post('soa-requests/{soaRequest}/fulfill', [\App\Http\Controllers\Api\BillingController::class, 'fulfillSoaRequest'])
            ->middleware('role:Revenue Clerk,Administrator');
        Route::post('soa-requests/{soaRequest}/reject', [\App\Http\Controllers\Api\BillingController::class, 'rejectSoaRequest'])
            ->middleware('role:Revenue Clerk,Administrator');

        // Treasurer operations
        Route::post('soas/{soa}/approve', [\App\Http\Controllers\Api\BillingController::class, 'approveSoa'])
            ->middleware('role:Treasurer');
        Route::post('soas/{soa}/deny', [\App\Http\Controllers\Api\BillingController::class, 'denySoa'])
            ->middleware('role:Treasurer');
        Route::get('corrections', [\App\Http\Controllers\Api\BillingController::class, 'listCorrections'])
            ->middleware('role:Treasurer,Cashier');
        Route::post('corrections/{correctionRequest}/review', [\App\Http\Controllers\Api\BillingController::class, 'reviewCorrection'])
            ->middleware('role:Treasurer');

        // Payment operations (Strictly Cashier & Administrator)
        Route::post('soas/{soa}/preview-payment', [\App\Http\Controllers\Api\BillingController::class, 'previewPayment'])
            ->middleware('role:Cashier,Administrator');
        Route::post('soas/{soa}/pay', [\App\Http\Controllers\Api\BillingController::class, 'recordPayment'])
            ->middleware('role:Cashier,Administrator');
        Route::post('payments/{payment}/correct', [\App\Http\Controllers\Api\BillingController::class, 'requestCorrection'])
            ->middleware('role:Cashier');

        // Reports
        Route::get('reports/daily', [\App\Http\Controllers\Api\BillingController::class, 'dailyReport']);
        Route::get('reports/monthly', [\App\Http\Controllers\Api\BillingController::class, 'monthlyReport']);
        Route::get('reports/annual', [\App\Http\Controllers\Api\BillingController::class, 'annualReport']);
        Route::get('reports/by-barangay', [\App\Http\Controllers\Api\BillingController::class, 'collectionByBarangay']);
        Route::get('reports/by-tax-year', [\App\Http\Controllers\Api\BillingController::class, 'collectionByTaxYear']);
        Route::get('reports/delinquents', [\App\Http\Controllers\Api\BillingController::class, 'delinquentAccounts']);
        Route::get('reports/receipt-register', [\App\Http\Controllers\Api\BillingController::class, 'officialReceiptRegister']);

        // Billing Settings
        Route::get('settings', [\App\Http\Controllers\Api\BillingController::class, 'getSettings']);
        Route::patch('settings', [\App\Http\Controllers\Api\BillingController::class, 'updateSettings'])
            ->middleware('role:Administrator');
    });

    Route::prefix('treasurer/taxpayers')->middleware('role:Treasurer,Administrator')->group(function () {
        Route::get('/', [TreasurerTaxpayerController::class, 'index']);
        Route::get('{taxDeclaration}', [TreasurerTaxpayerController::class, 'show']);
    });

    // Taxpayer Self-Service Verification Status (Pending or Approved Taxpayer accounts)
    Route::prefix('taxpayer-registration')->middleware('role:Taxpayer')->group(function () {
        Route::get('me', [TaxpayerRegistrationController::class, 'me']);
        Route::post('me/resubmit-id', [TaxpayerRegistrationController::class, 'resubmitId'])
            ->middleware('throttle:10,15');
        Route::get('me/id-document', [TaxpayerRegistrationController::class, 'streamOwnIdDocument']);
    });

    // Taxpayer Portal (Strictly Verified & Linked Taxpayer accounts only)
    Route::prefix('portal')->middleware(['role:Taxpayer', 'verified.taxpayer'])->group(function () {
        Route::get('dues', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'myDues']);
        Route::get('advance-estimate/{taxDeclaration}', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'advancePaymentEstimate']);
        Route::get('bills', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'myBills']);
        Route::get('soas', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'mySoas']);
        Route::get('payments', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'myPayments']);
        Route::get('receipts/{payment}', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'myReceipt']);
        Route::get('notifications', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'myNotifications']);
        Route::post('notifications/{notification}/read', [\App\Http\Controllers\Api\TaxpayerPortalController::class, 'markNotificationRead']);

        // Taxpayer Online Property Declaration & Supporting Document Submissions
        Route::prefix('declarations')->group(function () {
            Route::get('/', [TaxpayerDeclarationController::class, 'index']);
            Route::post('/', [TaxpayerDeclarationController::class, 'store']);
            Route::get('{application}', [TaxpayerDeclarationController::class, 'show']);
            Route::patch('{application}', [TaxpayerDeclarationController::class, 'update']);
            Route::delete('{application}', [TaxpayerDeclarationController::class, 'destroy']);
            Route::post('{application}/submit', [TaxpayerDeclarationController::class, 'submit']);
            Route::post('{application}/resubmit', [TaxpayerDeclarationController::class, 'resubmit']);
            Route::post('{application}/documents', [TaxpayerDeclarationController::class, 'uploadDocument'])
                ->middleware('throttle:uploads');
            Route::patch('{application}/documents/{type}/meta', [TaxpayerDeclarationController::class, 'updateDocumentMeta'])
                ->where('type', '.*');
            Route::get('{application}/documents/{type}', [TaxpayerDeclarationController::class, 'streamDocument'])
                ->where('type', '.*');
            Route::delete('{application}/documents/{type}', [TaxpayerDeclarationController::class, 'removeDocument'])
                ->where('type', '.*');
        });
    });
});
