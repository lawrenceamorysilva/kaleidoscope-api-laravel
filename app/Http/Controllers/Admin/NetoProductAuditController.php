<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NetoProductAuditController extends Controller
{
    /**
     * Dashboard summary.
     */

    public function summary()
    {
        // Current approved dropship product count.
        $productCount = DB::table('neto_products')
            ->where('dropship', 'Yes')
            ->where('approved', 1)
            ->count();

        // Retrieve the latest successfully completed sync.
        $latestRun = DB::table('neto_sync_runs')
            ->where('status', 'completed')
            ->whereNotNull('finished_at')
            ->orderBy('finished_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($latestRun) {
            // Calculate sync duration in seconds.
            $latestRun->duration_seconds = max(
                0,
                strtotime($latestRun->finished_at) -
                strtotime($latestRun->started_at)
            );

            // Combined failed and skipped count.
            $latestRun->failed_skipped =
                (int) ($latestRun->failed ?? 0) +
                (int) ($latestRun->skipped ?? 0);
        }

        return response()->json([
            'product_count' => $productCount,
            'latest_sync' => $latestRun,
        ]);
    }


    /**
     * Get the latest 10 sync runs.
     */
    public function syncRuns()
    {
        $runs = DB::table('neto_sync_runs')
            ->orderBy('started_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'sync_runs' => $runs,
        ]);
    }

    /**
     * Get audit records for a selected sync run.
     */
    public function runAudits(Request $request, $runId)
    {
        $run = DB::table('neto_sync_runs')
            ->where('id', $runId)
            ->first();

        if (!$run) {
            return response()->json([
                'message' => 'Sync run not found.',
            ], 404);
        }

        $perPage = min(
            max((int) $request->input('per_page', 20), 1),
            100
        );

        $audits = DB::table('neto_product_audits as a')
            ->join('neto_products as p', 'p.id', '=', 'a.neto_product_id')
            ->where('a.sync_run_id', $runId)
            ->where('p.dropship', 'Yes')
            ->where('p.approved', 1)
            ->select(
                'a.id',
                'a.sku',
                'a.field',
                'a.old_value',
                'a.new_value',
                'a.event_type',
                'a.created_at'
            )
            ->orderBy('a.created_at', 'desc')
            ->orderBy('a.id', 'desc')
            ->paginate($perPage);

        return response()->json([
            'sync_run' => $run,
            'audits' => $audits,
        ]);
    }

    /**
     * Get the complete audit history for one qualifying SKU.
     */
    public function productAudits(Request $request, $sku)
    {
        $product = DB::table('neto_products')
            ->where('sku', $sku)
            ->where('dropship', 'Yes')
            ->where('approved', 1)
            ->first([
                'id',
                'sku',
                'name',
                'brand',
                'qty',
                'stock_status',
                'dropship_price',
                'qty_buffer',
            ]);

        if (!$product) {
            return response()->json([
                'message' => 'Qualifying dropship product not found.',
            ], 404);
        }

        $perPage = min(
            max((int) $request->input('per_page', 20), 1),
            100
        );

        $audits = DB::table('neto_product_audits as a')
            ->join('neto_products as p', 'p.id', '=', 'a.neto_product_id')
            ->where('p.id', $product->id)
            ->where('p.dropship', 'Yes')
            ->where('p.approved', 1)
            ->select(
                'a.id',
                'a.sku',
                'a.field',
                'a.old_value',
                'a.new_value',
                'a.event_type',
                'a.sync_run_id',
                'a.created_at'
            )
            ->orderBy('a.created_at', 'desc')
            ->orderBy('a.id', 'desc')
            ->paginate($perPage);

        return response()->json([
            'product' => $product,
            'audits' => $audits,
        ]);
    }
}
