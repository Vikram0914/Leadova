<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    private const SORTS = ['name', 'email', 'role', 'status', 'joined_at', 'last_login_at'];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(['admin', 'staff'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = User::query()->where('workspace_id', $request->user()->workspace_id);
        if ($search = trim($data['search'] ?? '')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('mobile', 'like', "%{$search}%"));
        }
        foreach (['role', 'status'] as $filter) {
            if (isset($data[$filter])) {
                $query->where($filter, $data[$filter]);
            }
        }
        $page = $query->orderBy($data['sort'] ?? 'name', $data['direction'] ?? 'asc')
            ->orderBy('id')->paginate($data['per_page'] ?? 20);

        return response()->json(['data' => $page->getCollection()->map(fn (User $user) => $this->item($user)),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'mobile' => ['required', 'regex:/^[6-9][0-9]{9}$/'],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        $user = DB::transaction(function () use ($request, $data): User {
            $user = User::query()->create([
                'workspace_id' => $request->user()->workspace_id,
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'mobile' => $data['mobile'] ?? null,
                'role' => $data['role'],
                'status' => $data['status'],
                'password_hash' => Hash::make($data['password']),
                'joined_at' => now('UTC')->toDateString(),
            ]);
            AdminAudit::record($request, 'staff.created', 'user', $user->id, ['role' => $user->role]);

            return $user;
        });

        return response()->json(['data' => $this->item($user)], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->item($this->find($request, $id))]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->find($request, $id);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile' => ['nullable', 'regex:/^[6-9][0-9]{9}$/'],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'confirmed', Password::min(12)],
        ]);
        if ($user->id === $request->user()->id && ($data['role'] !== 'admin' || $data['status'] !== 'active')) {
            return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'You cannot remove your own admin access.']], 409);
        }
        if ($user->role === 'admin' && ($data['role'] !== 'admin' || $data['status'] !== 'active') && $this->activeAdminCount($request) <= 1) {
            return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'At least one active admin is required.']], 409);
        }

        DB::transaction(function () use ($request, $user, $data): void {
            $user->fill([
                'name' => trim($data['name']), 'email' => strtolower(trim($data['email'])),
                'mobile' => $data['mobile'] ?? null, 'role' => $data['role'], 'status' => $data['status'],
            ]);
            if (! empty($data['password'])) {
                $user->password_hash = Hash::make($data['password']);
                $user->remember_token = Str::random(60);
            }
            $user->save();
            if (! empty($data['password']) || $user->status === 'inactive') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            AdminAudit::record($request, 'staff.updated', 'user', $user->id, ['role' => $user->role, 'status' => $user->status, 'password_changed' => ! empty($data['password'])]);
        });

        return response()->json(['data' => $this->item($user)]);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $user = $this->find($request, $id);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);
        if ($data['status'] === 'inactive' && ($user->id === $request->user()->id || ($user->role === 'admin' && $this->activeAdminCount($request) <= 1))) {
            return response()->json(['error' => ['code' => 'CONFLICT', 'message' => 'At least one active admin is required.']], 409);
        }
        DB::transaction(function () use ($request, $user, $data): void {
            $user->update(['status' => $data['status']]);
            if ($user->status === 'inactive') {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            AdminAudit::record($request, 'staff.status_changed', 'user', $user->id, ['status' => $user->status]);
        });

        return response()->json(['data' => $this->item($user)]);
    }

    public function activity(Request $request, string $id): JsonResponse
    {
        $user = $this->find($request, $id);
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = DB::table('activities')->where('workspace_id', $user->workspace_id)->where('user_id', $user->id)
            ->orderByDesc('created_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20);

        $records = collect($page->items())->map(fn ($row) => [
            'id' => (string) $row->id, 'kind' => $row->kind, 'summary' => $row->summary,
            'business_id' => (string) $row->business_id,
            'opportunity_id' => $row->opportunity_id === null ? null : (string) $row->opportunity_id,
            'created_at' => CarbonImmutable::parse($row->created_at, 'UTC')->toIso8601String(),
        ]);

        return response()->json(['data' => $records, 'meta' => ['page' => $page->currentPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function assignments(Request $request, string $id): JsonResponse
    {
        $user = $this->find($request, $id);
        $workspace = $user->workspace_id;
        $businesses = DB::table('businesses')->where('workspace_id', $workspace)->where('owner_id', $user->id)
            ->orderBy('name')->get(['id', 'name', 'industry', 'area']);
        $opportunities = DB::table('opportunities as o')->join('businesses as b', 'b.id', '=', 'o.business_id')
            ->where('o.workspace_id', $workspace)->where('o.owner_id', $user->id)
            ->orderByDesc('o.score')->get(['o.id', 'o.service', 'o.status', 'o.score', 'b.name as business_name']);
        $followUps = DB::table('follow_ups')->where('workspace_id', $workspace)->where('owner_id', $user->id)
            ->orderBy('due_at')->get(['id', 'title', 'due_at', 'completed_at']);

        return response()->json(['data' => [
            'businesses' => $businesses->map(fn ($row) => [...(array) $row, 'id' => (string) $row->id]),
            'opportunities' => $opportunities->map(fn ($row) => [...(array) $row, 'id' => (string) $row->id]),
            'follow_ups' => $followUps->map(fn ($row) => [...(array) $row, 'id' => (string) $row->id]),
        ]]);
    }

    private function find(Request $request, string $id): User
    {
        return User::query()->where('workspace_id', $request->user()->workspace_id)->findOrFail($id);
    }

    private function activeAdminCount(Request $request): int
    {
        return User::query()->where('workspace_id', $request->user()->workspace_id)->where('role', 'admin')->where('status', 'active')->count();
    }

    private function item(User $user): array
    {
        return ['id' => (string) $user->id, 'name' => $user->name, 'email' => $user->email,
            'mobile' => $user->mobile, 'role' => $user->role, 'status' => $user->status,
            'joined_at' => $user->joined_at, 'last_login_at' => $user->last_login_at
                ? CarbonImmutable::parse($user->last_login_at, 'UTC')->toIso8601String() : null];
    }
}
