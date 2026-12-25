<?php

namespace App\Services\Discovery;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CostReservations
{
    public function reserve(int $workspace, string $kind, string $subjectType, int $subjectId, ?int $businessId, int $units, float $estimatedCost, int $dailyCap, int $monthlyCap, int $businessCap, ?int $runId = null): int
    {
        if ($units < 1 || $dailyCap < 1 || $monthlyCap < 1 || $businessCap < 1 || $estimatedCost < 0) throw new DiscoveryProviderException('COST_LIMIT_UNCONFIGURED', 'Configure positive cost and resource limits before starting work.', false);
        return DB::transaction(function () use ($workspace, $kind, $subjectType, $subjectId, $businessId, $units, $estimatedCost, $dailyCap, $monthlyCap, $businessCap, $runId) {
            $owner = DB::table('workspaces')->where('id', $workspace)->lockForUpdate()->first();
            if (! $owner) throw new DiscoveryProviderException('WORKSPACE_MISSING', 'Workspace is unavailable.', false);
            $existing = DB::table('cost_reservations')->where('workspace_id', $workspace)->where('kind', $kind)->where('subject_type', $subjectType)->where('subject_id', $subjectId)->first();
            if ($existing) return (int) $existing->id;
            $local = CarbonImmutable::now($owner->timezone ?: 'UTC');
            $day = $local->startOfDay()->utc();
            $month = $local->startOfMonth()->utc();
            $nextMonth = $local->addMonthNoOverflow()->startOfMonth()->utc();
            $q = DB::table('cost_reservations')->where('workspace_id', $workspace)->where('kind', $kind);
            if ((int) (clone $q)->where('created_at', '>=', $day)->sum('reserved_units') + $units > $dailyCap
                || (int) (clone $q)->where('created_at', '>=', $month)->where('created_at', '<', $nextMonth)->sum('reserved_units') + $units > $monthlyCap) {
                throw new DiscoveryProviderException('RESOURCE_CAP_EXHAUSTED', 'The daily or monthly resource cap has been reached.', false);
            }
            if ($businessId !== null && (int) (clone $q)->where('business_id', $businessId)->where('created_at', '>=', $month)->where('created_at', '<', $nextMonth)->sum('reserved_units') + $units > $businessCap) {
                throw new DiscoveryProviderException('BUSINESS_CAP_EXHAUSTED', 'This business has reached its resource cap.', false);
            }
            $providerSpent = (float) DB::table('provider_request_logs')->where('workspace_id', $workspace)->where('requested_at', '>=', $month)->where('requested_at', '<', $nextMonth)->sum('estimated_cost');
            $otherSpent = (float) DB::table('cost_reservations')->where('workspace_id', $workspace)->where('created_at', '>=', $month)->where('created_at', '<', $nextMonth)->sum('reserved_cost');
            if ((float) $owner->monthly_budget <= 0 || $providerSpent + $otherSpent + $estimatedCost > (float) $owner->monthly_budget) {
                throw new DiscoveryProviderException('WORKSPACE_BUDGET_EXHAUSTED', 'The workspace monthly budget would be exceeded.', false);
            }
            return DB::table('cost_reservations')->insertGetId([
                'workspace_id' => $workspace, 'business_id' => $businessId, 'run_id' => $runId,
                'kind' => $kind, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
                'reserved_units' => $units, 'reserved_cost' => round($estimatedCost, 4),
                'status' => 'reserved', 'created_at' => now('UTC'),
            ]);
        }, 3);
    }

    public function finish(int $reservationId, int $actualUnits, float $estimatedCost): void
    {
        DB::transaction(function () use ($reservationId, $actualUnits, $estimatedCost) {
            $row = DB::table('cost_reservations')->where('id', $reservationId)->lockForUpdate()->first();
            if (! $row || $row->status !== 'reserved') return;
            if ($actualUnits < 0 || $actualUnits > $row->reserved_units || $estimatedCost < 0 || $estimatedCost > (float) $row->reserved_cost + 0.0001) {
                throw new DiscoveryProviderException('COST_RESERVATION_EXCEEDED', 'Actual use exceeded its reservation.', false);
            }
            DB::table('cost_reservations')->where('id', $reservationId)->update(['actual_units' => $actualUnits, 'reserved_cost' => round($estimatedCost, 4), 'status' => 'completed', 'finished_at' => now('UTC')]);
        });
    }

    public function cancelUnstarted(int $reservationId): void
    {
        DB::table('cost_reservations')->where('id', $reservationId)->where('status', 'reserved')
            ->update(['status' => 'cancelled', 'actual_units' => 0, 'reserved_units' => 0, 'reserved_cost' => 0, 'finished_at' => now('UTC')]);
    }
}
