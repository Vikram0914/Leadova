<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class InterpretationIntegrity
{
    public function current(object $row): object
    {
        if ($row->status !== 'complete') return $row;
        $ids = json_decode($row->evidence_ids ?? '[]', true);
        $refs = json_decode($row->evidence_refs ?? '[]', true);
        try {
            if (! is_array($ids) || ! is_array($refs) || count($ids) !== count($refs)
                || !$ids || array_column($refs, 'id') !== $ids) throw new InvalidArgumentException('Evidence references are incomplete.');
            if (DB::table('opportunities')->where('workspace_id', $row->workspace_id)->where('id', $row->opportunity_id)
                ->where('review_state', 'rejected')->exists()) throw new InvalidArgumentException('Opportunity was rejected.');
            app(DiscoveryGovernance::class)->assertEvidence((int) $row->workspace_id, (int) $row->business_id, $ids, (int) $row->opportunity_id);
        } catch (InvalidArgumentException) {
            $this->invalidate((int) $row->id);
            return DB::table('ai_interpretations')->where('id', $row->id)->first();
        }
        return $row;
    }

    public function invalidateForFinding(int $workspace, int $findingId): void
    {
        $evidenceIds = DB::table('evidence')->where('workspace_id', $workspace)->where('finding_id', $findingId)->pluck('id')->map(fn ($id) => (string) $id)->all();
        if (! $evidenceIds) return;
        foreach (DB::table('ai_interpretations')->where('workspace_id', $workspace)->where('status', 'complete')->get(['id', 'evidence_ids']) as $row) {
            $ids = json_decode($row->evidence_ids ?? '[]', true);
            if (is_array($ids) && array_intersect($ids, $evidenceIds)) $this->invalidate((int) $row->id);
        }
    }

    public function invalidateForOpportunity(int $workspace, int $opportunityId): void
    {
        foreach (DB::table('ai_interpretations')->where('workspace_id', $workspace)
            ->where('opportunity_id', $opportunityId)->where('status', 'complete')->pluck('id') as $id) {
            $this->invalidate((int) $id);
        }
    }

    public function invalidate(int $id): void
    {
        DB::table('ai_interpretations')->where('id', $id)->where('status', 'complete')->update([
            'status' => 'invalidated', 'explanation' => null, 'next_action' => null,
            'evidence_ids' => json_encode([]), 'evidence_refs' => json_encode([]),
            'error_code' => 'EVIDENCE_NO_LONGER_VALID',
        ]);
    }
}
