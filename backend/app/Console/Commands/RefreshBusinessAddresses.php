<?php

namespace App\Console\Commands;

use App\Services\Discovery\DiscoveryProviderException;
use App\Services\Discovery\GeoapifyAddressRefresh;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RefreshBusinessAddresses extends Command
{
    protected $signature = 'leadova:refresh-business-addresses {--workspace= : Workspace ID} {--limit=20 : Maximum businesses per batch} {--after-id=0 : Continue after this business ID}';
    protected $description = 'Refresh missing street addresses from Geoapify Place Details within configured caps';

    public function handle(GeoapifyAddressRefresh $refresh): int
    {
        $workspace = (int) $this->option('workspace');
        $limit = (int) $this->option('limit');
        $after = (int) $this->option('after-id');
        if ($workspace < 1 || $limit < 1 || $limit > 100 || $after < 0 || ! DB::table('workspaces')->where('id', $workspace)->exists()) {
            $this->error('Provide an existing --workspace, --limit from 1 to 100, and nonnegative --after-id.');
            return self::FAILURE;
        }
        $ids = DB::table('businesses as b')->where('b.workspace_id', $workspace)->where('b.id', '>', $after)
            ->whereNull('b.full_address')->whereExists(fn ($q) => $q->selectRaw('1')->from('business_sources as bs')
                ->join('sources as s', 's.id', '=', 'bs.source_id')->whereColumn('bs.business_id', 'b.id')
                ->where('bs.workspace_id', $workspace)->where('s.provider', 'geoapify')
                ->where('s.retention_expires_at', '>', now('UTC')))
            ->orderBy('b.id')->limit($limit)->pluck('b.id');
        $counts = ['updated' => 0, 'unavailable' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($ids as $id) {
            try { $counts[$refresh->refresh($workspace, (int) $id)]++; }
            catch (DiscoveryProviderException $e) {
                $this->error("Stopped at business {$id}: {$e->getMessage()}");
                $this->info('Counts: '.json_encode($counts).". Resume with --after-id={$after} after resolving the configuration or cap.");
                return self::FAILURE;
            } catch (Throwable $e) {
                report($e); $counts['failed']++;
            }
            $after = (int) $id;
        }
        $this->info('Counts: '.json_encode($counts).". Continue with --after-id={$after} if more remain.");
        return self::SUCCESS;
    }
}
