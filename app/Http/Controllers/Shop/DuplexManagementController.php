<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\DuplexJob;
use App\Models\DuplexJobLog;
use App\Models\DuplexProfile;
use App\Models\Printer;
use App\Models\Shop;
use App\Services\DuplexJobService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DuplexManagementController extends Controller
{
    public function __construct(
        private readonly DuplexJobService $duplexJobService
    ) {
    }

    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $printers = Printer::with(['capabilities', 'duplexProfile'])
            ->where('shop_id', $shop->id)
            ->where('is_enabled', true)
            ->orderBy('name')
            ->get();

        $autoDuplexPrinters = $printers->filter(fn (Printer $p) => (bool) ($p->capabilities?->supports_duplex));
        $manualDuplexPrinters = $printers->filter(fn (Printer $p) => !($p->capabilities?->supports_duplex) && (bool) ($p->duplexProfile?->manual_duplex_enabled));
        $singleSidePrinters = $printers->filter(fn (Printer $p) => !($p->capabilities?->supports_duplex) && !($p->duplexProfile?->manual_duplex_enabled));

        $pendingDuplexJobs = DuplexJob::with(['printJob.order', 'printJob.document', 'printer'])
            ->where('shop_id', $shop->id)
            ->whereIn('current_stage', [
                DuplexJob::STAGE_QUEUED,
                DuplexJob::STAGE_FIRST_PASS_PRINTING,
                DuplexJob::STAGE_FIRST_PASS_SUBMITTED,
                DuplexJob::STAGE_WAITING_REINSERTION,
                DuplexJob::STAGE_SECOND_PASS_READY,
                DuplexJob::STAGE_SECOND_PASS_PRINTING,
                DuplexJob::STAGE_SECOND_PASS_SUBMITTED,
            ])
            ->latest('id')
            ->get();

        $failedDuplexJobs = DuplexJob::with(['printJob.order', 'printJob.document', 'printer'])
            ->where('shop_id', $shop->id)
            ->whereIn('current_stage', [DuplexJob::STAGE_FAILED, DuplexJob::STAGE_MANUAL_REVIEW])
            ->latest('id')
            ->limit(25)
            ->get();

        $historyDuplexJobs = DuplexJob::with(['printJob.order', 'printJob.document', 'printer', 'logs'])
            ->where('shop_id', $shop->id)
            ->latest('id')
            ->limit(40)
            ->get();

        return view('shop.duplex.index', compact(
            'shop',
            'printers',
            'autoDuplexPrinters',
            'manualDuplexPrinters',
            'singleSidePrinters',
            'pendingDuplexJobs',
            'failedDuplexJobs',
            'historyDuplexJobs'
        ));
    }

    public function saveProfile(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        abort_unless((int) $printer->shop_id === (int) $shop->id, 403);

        $validated = $request->validate([
            'duplex_mode' => ['required', 'in:disabled,auto_duplex,manual_duplex'],
            'manual_duplex_enabled' => ['nullable', 'boolean'],
            'feed_orientation' => ['required', 'in:face_up,face_down'],
            'feed_edge' => ['required', 'in:top_edge_first,bottom_edge_first'],
            'binding_edge' => ['required', 'in:long_edge,short_edge'],
            'even_page_order' => ['required', 'in:normal,reverse'],
            'paper_orientation' => ['required', 'in:portrait,landscape'],
            'paper_size' => ['required', 'string', 'max:24'],
            'input_tray' => ['nullable', 'string', 'max:64'],
            'manual_handling_charge' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'reinsertion_instructions' => ['nullable', 'string', 'max:2000'],
            'reset_calibration' => ['nullable', 'boolean'],
        ]);

        $manualEnabled = $request->boolean('manual_duplex_enabled') || $validated['duplex_mode'] === DuplexProfile::MODE_MANUAL;
        if ($validated['duplex_mode'] === DuplexProfile::MODE_DISABLED) {
            $manualEnabled = false;
        }

        $profile = DuplexProfile::firstOrNew(['printer_id' => $printer->id]);
        $profile->shop_id = $shop->id;
        $profile->duplex_mode = $validated['duplex_mode'];
        $profile->manual_duplex_enabled = $manualEnabled;
        $profile->feed_orientation = $validated['feed_orientation'];
        $profile->feed_edge = $validated['feed_edge'];
        $profile->binding_edge = $validated['binding_edge'];
        $profile->even_page_order = $validated['even_page_order'];
        $profile->paper_orientation = $validated['paper_orientation'];
        $profile->paper_size = strtoupper($validated['paper_size']);
        $profile->input_tray = $validated['input_tray'] ?? 'Auto Select';
        $profile->manual_handling_charge = (float) ($validated['manual_handling_charge'] ?? 0);
        $profile->reinsertion_instructions = $validated['reinsertion_instructions'] ?: null;

        if (!$profile->exists || $request->boolean('reset_calibration')) {
            $profile->calibration_status = DuplexProfile::CAL_NOT_CALIBRATED;
            $profile->calibration_verified_at = null;
        }

        $profile->save();

        return back()->with('success', "Duplex profile saved for {$printer->name}.");
    }

    public function calibrationPdf(Request $request, Printer $printer): Response
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        abort_unless((int) $printer->shop_id === (int) $shop->id, 403);

        $profile = DuplexProfile::firstOrCreate(
            ['printer_id' => $printer->id],
            [
                'shop_id' => $shop->id,
                'duplex_mode' => DuplexProfile::MODE_MANUAL,
                'manual_duplex_enabled' => true,
            ]
        );

        $profile->update([
            'calibration_status' => DuplexProfile::CAL_PENDING,
        ]);

        $pdfBytes = $this->buildCalibrationPdfBytes($printer->name);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="duplex-calibration-' . $printer->id . '.pdf"',
        ]);
    }

    public function verifyCalibration(Request $request, Printer $printer): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        abort_unless((int) $printer->shop_id === (int) $shop->id, 403);

        $validated = $request->validate([
            'outcome' => ['required', 'in:success,failed'],
            'feed_orientation' => ['nullable', 'in:face_up,face_down'],
            'feed_edge' => ['nullable', 'in:top_edge_first,bottom_edge_first'],
            'binding_edge' => ['nullable', 'in:long_edge,short_edge'],
            'even_page_order' => ['nullable', 'in:normal,reverse'],
        ]);

        $profile = DuplexProfile::firstOrCreate(
            ['printer_id' => $printer->id],
            [
                'shop_id' => $shop->id,
                'duplex_mode' => DuplexProfile::MODE_MANUAL,
                'manual_duplex_enabled' => true,
            ]
        );

        foreach (['feed_orientation', 'feed_edge', 'binding_edge', 'even_page_order'] as $field) {
            if (!empty($validated[$field])) {
                $profile->{$field} = $validated[$field];
            }
        }

        if ($validated['outcome'] === 'success') {
            $profile->calibration_status = DuplexProfile::CAL_SUCCESSFUL;
            $profile->calibration_verified_at = now();
        } else {
            $profile->calibration_status = DuplexProfile::CAL_FAILED;
            $profile->calibration_verified_at = null;
        }
        $profile->save();

        $msg = $validated['outcome'] === 'success'
            ? "{$printer->name} is now verified and calibrated for Manual Duplex."
            : "Calibration marked as failed for {$printer->name}. Adjust feed settings and re-test.";

        return back()->with($validated['outcome'] === 'success' ? 'success' : 'error', $msg);
    }

    public function retrySecondPass(Request $request, DuplexJob $duplexJob): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        abort_unless((int) $duplexJob->shop_id === (int) $shop->id, 403);

        try {
            $this->duplexJobService->retrySecondPass($duplexJob);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Second pass queued for retry on Duplex Job #{$duplexJob->id} (Pass 1 preserved).");
    }

    public function cancelDuplexJob(Request $request, DuplexJob $duplexJob): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);
        abort_unless((int) $duplexJob->shop_id === (int) $shop->id, 403);

        $duplexJob->update([
            'current_stage' => DuplexJob::STAGE_CANCELLED,
        ]);

        DuplexJobLog::create([
            'duplex_job_id' => $duplexJob->id,
            'pass_number' => 0,
            'status' => DuplexJob::STAGE_CANCELLED,
            'error_message' => 'Cancelled by shop operator from dashboard.',
            'created_at' => now(),
        ]);

        return back()->with('success', "Duplex Job #{$duplexJob->id} cancelled.");
    }

    /**
     * Build a minimal valid 4-page PDF with clear TOP/BOTTOM and PASS 1/2 labels.
     */
    private function buildCalibrationPdfBytes(string $printerName): string
    {
        $safePrinter = preg_replace('/[^A-Za-z0-9 _\-.]/', '', $printerName) ?: 'Printer';
        $pages = [
            "PAGE 1 (ODD - PASS 1 FRONT) - TOP EDGE ^ - {$safePrinter}",
            "PAGE 2 (EVEN - PASS 2 BACK OF SHEET 1) - TOP EDGE ^ - {$safePrinter}",
            "PAGE 3 (ODD - PASS 1 FRONT SHEET 2) - TOP EDGE ^ - {$safePrinter}",
            "PAGE 4 (EVEN - PASS 2 BACK OF SHEET 2) - TOP EDGE ^ - {$safePrinter}",
        ];

        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";

        $pageObjIds = [];
        $contentObjIds = [];
        $nextId = 4;
        foreach ($pages as $idx => $label) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjIds[] = $pageId;
            $contentObjIds[] = $contentId;

            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $label);
            $passNum = ($idx % 2 === 0) ? 'FIRST PASS (ODD)' : 'SECOND PASS (EVEN)';
            $stream = "BT\n/F1 18 Tf\n60 760 Td\n(PRINTKARO DUPLEX CALIBRATION TEST) Tj\n0 -40 Td\n/F1 14 Tf\n({$escaped}) Tj\n0 -35 Td\n(Expected Pass: {$passNum}) Tj\n0 -320 Td\n(CENTER MARK - CHECK ORIENTATION) Tj\n0 -280 Td\n(BOTTOM EDGE v) Tj\nET\n";
            $len = strlen($stream);

            $objects[$pageId] = "{$pageId} 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>\nendobj\n";
            $objects[$contentId] = "{$contentId} 0 obj\n<< /Length {$len} >>\nstream\n{$stream}endstream\nendobj\n";
        }

        $kids = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjIds));
        $objects[2] = "2 0 obj\n<< /Type /Pages /Kids [ {$kids} ] /Count " . count($pageObjIds) . " >>\nendobj\n";
        $objects[3] = "3 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
