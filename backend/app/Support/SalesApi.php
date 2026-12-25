<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SalesApi
{
    public const SERVICES = ['website', 'seo', 'business-profile', 'google-ads', 'meta-ads'];
    public const STAGES = ['new', 'qualified', 'contacted', 'interested', 'negotiation', 'converted', 'lost'];

    public static function workspace(Request $request): int { return (int) $request->user()->workspace_id; }

    public static function find(Request $request, string $table, string|int $id): object
    {
        abort_unless(ctype_digit((string) $id), 404);
        $row = DB::table($table)->where('workspace_id', self::workspace($request))->where('id', $id)->first();
        abort_unless($row, 404);
        return $row;
    }

    public static function owner(Request $request, ?int $id): ?int
    {
        if ($id === null) return null;
        $valid = DB::table('users')->where('workspace_id', self::workspace($request))->where('id', $id)->where('status', 'active')->exists();
        if (! $valid) throw ValidationException::withMessages(['owner_id' => 'Choose an active staff member in this workspace.']);
        return $id;
    }

    public static function opportunity(Request $request, ?int $id, int $businessId): ?object
    {
        if ($id === null) return null;
        $row = self::find($request, 'opportunities', $id);
        if ((int) $row->business_id !== $businessId) throw ValidationException::withMessages(['opportunity_id' => 'Opportunity does not belong to this business.']);
        return $row;
    }

    public static function activity(Request $request, int $businessId, ?int $opportunityId, string $kind, string $summary, array $metadata = []): void
    {
        DB::table('activities')->insert([
            'workspace_id' => self::workspace($request), 'business_id' => $businessId,
            'opportunity_id' => $opportunityId, 'user_id' => $request->user()->id,
            'kind' => $kind, 'summary' => $summary, 'metadata' => json_encode($metadata), 'created_at' => now('UTC'),
        ]);
    }

    public static function page($page, callable $map): array
    {
        return ['data' => collect($page->items())->map($map)->values(), 'meta' => [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]];
    }

    public static function iso(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value, 'UTC')->toIso8601String() : null;
    }

    public static function id(?int $value): ?string { return $value === null ? null : (string) $value; }
}
