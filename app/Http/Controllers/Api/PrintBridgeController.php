<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Printer;
use App\Models\PrintSpoolJob;
use App\Services\DirectPrintBridgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrintBridgeController extends Controller
{
    public function __construct(
        private DirectPrintBridgeService $bridgeService,
    ) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $printer = $this->authenticatePrinter($request);
        $data = $request->validate([
            'host_os' => ['nullable', 'string', 'max:80'],
            'agent_version' => ['nullable', 'string', 'max:40'],
            'device_name' => ['nullable', 'string', 'max:160'],
            'simulated' => ['nullable', 'boolean'],
        ]);

        $updated = $this->bridgeService->recordHeartbeat($printer, $data);

        return response()->json([
            'ok' => true,
            'printer_id' => $updated->id,
            'printer_name' => $updated->name,
            'status' => $updated->status,
            'bridge_last_seen_at' => $updated->bridge_last_seen_at?->toIso8601String(),
        ]);
    }

    public function nextJob(Request $request): JsonResponse
    {
        $printer = $this->authenticatePrinter($request);
        $this->bridgeService->recordHeartbeat($printer);

        $job = $this->bridgeService->claimNextJob($printer);
        if (! $job instanceof PrintSpoolJob) {
            return response()->json(['job' => null]);
        }

        return response()->json([
            'job' => [
                'id' => $job->id,
                'status' => $job->status,
                'job_ticket' => $job->job_ticket,
                'document_url' => route('api.print-bridge.document', ['job' => $job->id]),
                'status_url' => route('api.print-bridge.status', ['job' => $job->id]),
            ],
        ]);
    }

    public function document(Request $request, PrintSpoolJob $job): StreamedResponse
    {
        $printer = $this->authenticatePrinter($request);
        abort_unless(
            $job->printer_id === $printer->id && $job->print_shop_id === $printer->print_shop_id,
            403,
            'Spool job does not belong to this paired printer.'
        );

        $job->loadMissing('orderItem');
        $item = $job->orderItem;
        $path = $item?->document_file_path;

        abort_unless(
            $item !== null
            && $item->file_purged_at === null
            && is_string($path)
            && $path !== ''
            && Storage::disk('local')->exists($path),
            404,
            'Artwork document unavailable.'
        );

        $filename = $item->document_original_name ?: basename($path);
        $mime = Storage::disk('local')->mimeType($path) ?: 'application/pdf';

        return Storage::disk('local')->response($path, $filename, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function updateStatus(Request $request, PrintSpoolJob $job): JsonResponse
    {
        $printer = $this->authenticatePrinter($request);
        $data = $request->validate([
            'status' => ['required', 'in:printing,completed,failed,cancelled'],
            'error_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->bridgeService->updateJobStatus(
            job: $job,
            printer: $printer,
            status: (string) $data['status'],
            errorMessage: isset($data['error_message']) ? (string) $data['error_message'] : null,
        );

        return response()->json([
            'ok' => true,
            'job_id' => $updated->id,
            'status' => $updated->status,
            'completed_at' => $updated->completed_at?->toIso8601String(),
        ]);
    }

    private function authenticatePrinter(Request $request): Printer
    {
        $token = $request->bearerToken();
        $printer = $this->bridgeService->authenticateByToken($token);
        abort_unless($printer instanceof Printer, 401, 'Invalid or revoked Print Bridge token.');

        return $printer;
    }
}
