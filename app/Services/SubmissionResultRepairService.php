<?php

namespace App\Services;

use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SubmissionResultRepairService
{
    public const ACTIVE_STATUSES = ['menunggu_diproses', 'sedang_ditinjau'];

    private const STATUS_LABELS = [
        'menunggu_diproses' => 'Menunggu Diproses',
        'sedang_ditinjau' => 'Sedang Ditinjau',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
    ];

    private const ACTION_LABELS = [
        'requested' => 'Permintaan dikirim',
        'review_started' => 'Admin mulai meninjau',
        'result_replaced' => 'Dokumen hasil pengganti dikirim',
        'rejected' => 'Permintaan ditolak',
    ];

    public function attachToSubmissions(iterable $submissions): void
    {
        $submissions = $submissions instanceof AbstractPaginator
            ? $submissions->getCollection()
            : collect($submissions);
        $ids = $submissions->pluck('id_pengajuan')->filter()->unique()->values();

        if ($ids->isEmpty() || ! Schema::hasTable('submission_result_repair_requests')) {
            foreach ($submissions as $submission) {
                $submission->result_repair_requests = collect();
                $submission->has_active_result_repair = false;
            }

            return;
        }

        $requests = DB::table('submission_result_repair_requests')
            ->whereIn('submission_id', $ids)
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->get();

        $events = collect();
        if ($requests->isNotEmpty() && Schema::hasTable('submission_result_repair_events')) {
            $events = DB::table('submission_result_repair_events')
                ->whereIn('repair_request_id', $requests->pluck('id'))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->each(function (object $event): void {
                    $event->action_label = self::ACTION_LABELS[$event->action] ?? 'Pembaruan permintaan';
                })
                ->groupBy('repair_request_id');
        }

        $requests->each(function (object $repairRequest) use ($events): void {
            $repairRequest->status_label = self::STATUS_LABELS[$repairRequest->status] ?? 'Status tidak diketahui';
            $repairRequest->events = $events->get($repairRequest->id, collect());
        });

        $requestsBySubmission = $requests->groupBy('submission_id');
        foreach ($submissions as $submission) {
            $submissionRequests = $requestsBySubmission->get($submission->id_pengajuan, collect());
            $submission->result_repair_requests = $submissionRequests;
            $submission->has_active_result_repair = $submissionRequests
                ->contains(fn (object $repairRequest): bool => in_array($repairRequest->status, self::ACTIVE_STATUSES, true));
        }
    }

    public function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Status tidak diketahui';
    }

    public function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? 'Pembaruan permintaan';
    }

}
