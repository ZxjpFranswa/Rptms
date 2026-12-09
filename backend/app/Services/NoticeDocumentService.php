<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class NoticeDocumentService
{
    public function __construct(
        private readonly StoragePathResolver $paths,
    ) {}

    public function noticesFolder(Application $application): string
    {
        return $this->paths->applicationRootFolder($application).'/generated-notices';
    }

    /**
     * Auto-generate and archive an Official Receiving Slip HTML document inside generated-notices/.
     *
     * @return array{fileName: string, storagePath: string, storageFolder: string, label: string}|null
     */
    public function generateReceivingSlip(Application $application, ?User $actor = null): ?array
    {
        $application->loadMissing(['taxpayer', 'propertyDetail', 'location', 'currentDocuments']);

        $ref = $this->paths->applicationRefSegment($application);
        $dateStamp = now()->format('Ymd');
        $fileName = "{$ref}_RECEIVING-SLIP_{$dateStamp}.html";

        $docsHtml = '';
        foreach ($application->currentDocuments as $doc) {
            if (! $doc->file_name) {
                continue;
            }
            $type = e($doc->type);
            $fname = e($doc->file_name);
            $status = e($doc->upload_status instanceof \BackedEnum ? $doc->upload_status->value : (string) $doc->upload_status);
            $docsHtml .= "<tr><td>{$type}</td><td style=\"font-family:monospace;font-size:12px;\">{$fname}</td><td>{$status}</td></tr>";
        }
        if ($docsHtml === '') {
            $docsHtml = '<tr><td colspan="3" style="color:#6b7280;">No supporting documents attached.</td></tr>';
        }

        $body = '
            <p class="subtitle">Official Acknowledgment of Property Registration Intake</p>
            <table class="meta">
              <tr><th>Intake Reference</th><td><strong>'.e($application->intake_ref).'</strong></td><th>Date Issued</th><td>'.e(now()->format('F d, Y h:i A')).'</td></tr>
              <tr><th>Declared Owner</th><td>'.e($application->taxpayer_name).'</td><th>Filing Channel</th><td>'.e($application->submission_channel === 'taxpayer_portal' ? 'Online Taxpayer Portal' : 'Counter / Walk-in').'</td></tr>
              <tr><th>Property Kind</th><td>'.e($application->propertyDetail?->property_kind ?: 'Land').' ('.e($application->property_type).')</td><th>Barangay</th><td>'.e($application->location?->barangay ?: $application->barangay).', Magarao, Camarines Sur</td></tr>
              <tr><th>Title / Lot Ref</th><td>'.e($application->propertyDetail?->title_type ?: '—').' '.e($application->propertyDetail?->title_number ?: '').'</td><th>Recorded By</th><td>'.e($actor?->full_name ?: 'System Automated Intake').'</td></tr>
            </table>
            <h3>Submitted Supporting Documents</h3>
            <table class="list">
              <thead><tr><th>Document Type</th><th>Standardized File Name</th><th>Status</th></tr></thead>
              <tbody>'.$docsHtml.'</tbody>
            </table>
            <p class="note">Keep this receiving slip as proof of filing. Status updates are sent automatically via the RPTMS Portal and email when enabled.</p>
        ';

        return $this->persistNotice($application, $fileName, 'Official Receiving Slip', $body);
    }

    /**
     * Auto-generate and archive an Official Deficiency / Return Notice inside generated-notices/.
     *
     * @return array{fileName: string, storagePath: string, storageFolder: string, label: string}|null
     */
    public function generateDeficiencyNotice(Application $application, User $actor, string $reason): ?array
    {
        $application->loadMissing(['propertyDetail', 'location', 'currentDocuments']);

        $ref = $this->paths->applicationRefSegment($application);
        $dateStamp = now()->format('Ymd');
        $returnNum = max(1, (int) ($application->return_count ?? 1));
        $fileName = "{$ref}_DEFICIENCY-NOTICE_{$dateStamp}_r{$returnNum}.html";

        $flaggedHtml = '';
        foreach ($application->currentDocuments as $doc) {
            $status = $doc->upload_status instanceof \BackedEnum ? $doc->upload_status->value : (string) $doc->upload_status;
            if ($status !== 'Rejected') {
                continue;
            }
            $flaggedHtml .= '<tr><td>'.e($doc->type).'</td><td>'.e($doc->rejection_remarks ?: 'Replacement required').'</td></tr>';
        }
        if ($flaggedHtml === '') {
            $flaggedHtml = '<tr><td colspan="2" style="color:#6b7280;">No individual document slots were flagged; see overall remarks above.</td></tr>';
        }

        $body = '
            <p class="subtitle">Notice of Returned Filing &amp; Required Corrections</p>
            <table class="meta">
              <tr><th>Intake Reference</th><td><strong>'.e($application->intake_ref).'</strong></td><th>Notice Date</th><td>'.e(now()->format('F d, Y h:i A')).'</td></tr>
              <tr><th>Declared Owner</th><td>'.e($application->taxpayer_name).'</td><th>Return Cycle</th><td>Return #'.$returnNum.'</td></tr>
              <tr><th>Barangay</th><td>'.e($application->location?->barangay ?: $application->barangay).', Magarao</td><th>Issued By</th><td>'.e($actor->full_name).'</td></tr>
            </table>
            <div class="callout warn">
              <strong>Correction Remarks:</strong><br>'.nl2br(e($reason)).'
            </div>
            <h3>Flagged Supporting Documents</h3>
            <table class="list">
              <thead><tr><th>Document Type</th><th>Deficiency / Remarks</th></tr></thead>
              <tbody>'.$flaggedHtml.'</tbody>
            </table>
            <p class="note">Please address all noted deficiencies and upload clear replacement files before resubmitting this registration.</p>
        ';

        return $this->persistNotice($application, $fileName, "Deficiency Notice (Return #{$returnNum})", $body);
    }

    /**
     * Auto-generate and archive an Official Rejection Notice inside generated-notices/.
     *
     * @return array{fileName: string, storagePath: string, storageFolder: string, label: string}|null
     */
    public function generateRejectionNotice(Application $application, User $actor, string $reason): ?array
    {
        $application->loadMissing(['propertyDetail', 'location']);

        $ref = $this->paths->applicationRefSegment($application);
        $dateStamp = now()->format('Ymd');
        $fileName = "{$ref}_REJECTION-NOTICE_{$dateStamp}.html";

        $body = '
            <p class="subtitle">Official Notice of Rejected Property Declaration</p>
            <table class="meta">
              <tr><th>Intake Reference</th><td><strong>'.e($application->intake_ref).'</strong></td><th>Notice Date</th><td>'.e(now()->format('F d, Y h:i A')).'</td></tr>
              <tr><th>Declared Owner</th><td>'.e($application->taxpayer_name).'</td><th>Property Kind</th><td>'.e($application->propertyDetail?->property_kind ?: 'Land').'</td></tr>
              <tr><th>Title Type</th><td>'.e($application->propertyDetail?->title_type ?: '—').'</td><th>Issued By</th><td>'.e($actor->full_name).' (Municipal Assessor)</td></tr>
            </table>
            <div class="callout warn">
              <strong>Rejection Reason:</strong><br>'.nl2br(e($reason)).'
            </div>
            <p class="note">This filing has been closed as Rejected by the Municipal Assessor’s Office. If you wish to reapply with corrected or complete legal documentation, please start a new declaration.</p>
        ';

        return $this->persistNotice($application, $fileName, 'Official Rejection Notice', $body);
    }

    /**
     * Auto-generate and archive an Official Registration Approval Confirmation inside generated-notices/.
     *
     * @return array{fileName: string, storagePath: string, storageFolder: string, label: string}|null
     */
    public function generateApprovalNotice(Application $application, User $assessor, string $pin): ?array
    {
        $application->loadMissing(['propertyDetail', 'location', 'property', 'assessment.taxDeclaration']);

        $ref = $this->paths->applicationRefSegment($application);
        $dateStamp = now()->format('Ymd');
        $fileName = "{$ref}_APPROVAL-NOTICE_{$dateStamp}.html";

        $arp = $application->property?->arp_number ?: ($application->propertyDetail?->arp_number ?: 'Pending');
        $area = $application->propertyDetail?->total_area ?? 0;
        $unit = $application->propertyDetail?->area_unit ?? 'sq.m';
        $assessment = $application->assessment;
        $td = $assessment?->taxDeclaration;
        $tdNumber = $td?->td_number ?: 'Pending';
        $mvFormatted = $td ? '₱'.number_format((float) $td->total_market_value, 2) : ($assessment ? '₱'.number_format((float) $assessment->total_market_value, 2) : 'Pending');
        $avFormatted = $td ? '₱'.number_format((float) $td->total_assessed_value, 2) : ($assessment ? '₱'.number_format((float) $assessment->total_assessed_value, 2) : 'Pending');
        $taxability = $assessment?->taxability_status ?: ($application->property?->taxability_status ?: 'Taxable');

        $body = '
            <p class="subtitle">Official Confirmation of Property Activation &amp; Tax Declaration Issuance</p>
            <table class="meta">
              <tr><th>Intake Reference</th><td><strong>'.e($application->intake_ref).'</strong></td><th>Date Approved</th><td>'.e(now()->format('F d, Y h:i A')).'</td></tr>
              <tr><th>Assigned BLGF PIN</th><td><strong style="font-family:monospace;">'.e($pin).'</strong></td><th>Tax Declaration No.</th><td><strong style="font-family:monospace;">'.e($tdNumber).'</strong></td></tr>
              <tr><th>Registered Owner</th><td>'.e($application->taxpayer_name).'</td><th>ARP / Previous TD</th><td style="font-family:monospace;">'.e($arp).'</td></tr>
              <tr><th>Location</th><td>'.e($application->location?->barangay ?: $application->barangay).', Magarao, Camarines Sur</td><th>Property Kind &amp; Area</th><td>'.e($application->propertyDetail?->property_kind ?: 'Land').' · '.e((string) $area).' '.e($unit).'</td></tr>
              <tr><th>Total Market Value</th><td><strong>'.e($mvFormatted).'</strong></td><th>Total Assessed Value</th><td><strong>'.e($avFormatted).'</strong></td></tr>
              <tr><th>Official Taxability</th><td>'.e($taxability).'</td><th>Approved By</th><td>'.e($assessor->full_name).' (Municipal Assessor)</td></tr>
            </table>
            <div class="callout ok">
              This property registration and appraisal have been approved by the Municipal Assessor, entered into the Official Property Master Registry, and issued official Tax Declaration <strong>'.e($tdNumber).'</strong>.
            </div>
        ';

        return $this->persistNotice($application, $fileName, 'Approval & Tax Declaration Confirmation', $body);
    }

    /**
     * List all server-archived official notices for an application.
     *
     * @return array<int, array{fileName: string, label: string, storageFolder: string, fileSize: int, updatedAt: string, url: string}>
     */
    public function listNotices(Application $application): array
    {
        $folder = $this->noticesFolder($application);
        $disk = $this->paths->documentsDisk();

        if (! $disk->directoryExists($folder)) {
            return [];
        }

        $files = $disk->files($folder);
        rsort($files);

        $items = [];
        foreach ($files as $path) {
            $fileName = basename($path);
            if (! str_ends_with(strtolower($fileName), '.html')) {
                continue;
            }

            $items[] = [
                'fileName' => $fileName,
                'label' => $this->labelFromFileName($fileName),
                'storageFolder' => $folder,
                'fileSize' => (int) $disk->size($path),
                'updatedAt' => date('c', (int) $disk->lastModified($path)),
                'url' => url("/api/applications/{$application->id}/notices/".rawurlencode($fileName)),
            ];
        }

        return $items;
    }

    public function resolveNoticePath(Application $application, string $fileName): ?string
    {
        $clean = basename(str_replace('\\', '/', trim($fileName)));
        if ($clean === '' || ! preg_match('/^[A-Za-z0-9._-]+\.html$/', $clean)) {
            return null;
        }

        $path = $this->noticesFolder($application).'/'.$clean;

        return $this->paths->documentsDisk()->exists($path) ? $path : null;
    }

    private function persistNotice(Application $application, string $fileName, string $title, string $innerHtml): ?array
    {
        try {
            $folder = $this->noticesFolder($application);
            $path = "{$folder}/{$fileName}";
            $html = $this->wrapPrintableDocument($title, $innerHtml);

            $this->paths->documentsDisk()->put($path, $html);

            return [
                'fileName' => $fileName,
                'storagePath' => $path,
                'storageFolder' => $folder,
                'label' => $title,
            ];
        } catch (\Throwable $e) {
            Log::warning("Failed to archive official notice {$fileName} for {$application->intake_ref}: {$e->getMessage()}");

            return null;
        }
    }

    private function labelFromFileName(string $fileName): string
    {
        if (str_contains($fileName, 'RECEIVING-SLIP')) {
            return 'Official Receiving Slip';
        }
        if (str_contains($fileName, 'DEFICIENCY-NOTICE')) {
            return 'Official Deficiency Notice';
        }
        if (str_contains($fileName, 'REJECTION-NOTICE')) {
            return 'Official Rejection Notice';
        }
        if (str_contains($fileName, 'APPROVAL-NOTICE')) {
            return 'Official Approval Confirmation';
        }

        return 'Archived Official Notice';
    }

    private function wrapPrintableDocument(string $title, string $innerHtml): string
    {
        $escapedTitle = e($title);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{$escapedTitle} — Magarao RPTMS</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color: #111827; margin: 32px; line-height: 1.5; }
    .header { border-bottom: 2px solid #0f2b5b; padding-bottom: 12px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-end; }
    .header .kicker { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #4b5563; }
    .header h1 { margin: 4px 0 0; font-size: 20px; color: #0f2b5b; }
    .subtitle { font-size: 13px; color: #4b5563; margin: 0 0 16px; }
    table.meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px; }
    table.meta th { text-align: left; background: #f3f4f6; padding: 8px 10px; border: 1px solid #d1d5db; width: 18%; color: #374151; }
    table.meta td { padding: 8px 10px; border: 1px solid #d1d5db; width: 32%; }
    table.list { width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px; }
    table.list th, table.list td { padding: 8px 10px; border: 1px solid #d1d5db; text-align: left; }
    table.list th { background: #f9fafb; font-weight: 700; }
    h3 { font-size: 14px; color: #0f2b5b; margin: 16px 0 8px; }
    .callout { padding: 12px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 16px; }
    .callout.warn { background: #fffbeb; border: 1px solid #fcd34d; color: #78350f; }
    .callout.ok { background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; }
    .note { font-size: 12px; color: #6b7280; margin-top: 20px; }
    .print-bar { margin-bottom: 18px; }
    .print-btn { padding: 8px 14px; background: #0f2b5b; color: #fff; border: none; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
    @media print { .print-bar { display: none; } body { margin: 12mm; } }
  </style>
</head>
<body>
  <div class="print-bar">
    <button class="print-btn" onclick="window.print()">Print / Save as PDF</button>
  </div>
  <div class="header">
    <div>
      <div class="kicker">Republic of the Philippines · Province of Camarines Sur · Municipality of Magarao</div>
      <h1>{$escapedTitle}</h1>
    </div>
    <div style="font-size:11px;color:#6b7280;text-align:right;">Municipal Assessor's Office<br>Real Property Tax Management System</div>
  </div>
  {$innerHtml}
</body>
</html>
HTML;
    }
}
