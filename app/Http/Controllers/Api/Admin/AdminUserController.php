<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('admin'),
            403,
            'Admin access only.'
        );
    }

    /**
     * User list
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $query = User::query()
            ->with('roles:id,name,slug')
            ->withCount('createdOrders');

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($role = $request->query('role')) {
            $query->whereHas('roles', function ($q) use ($role) {
                $q->where('slug', $role);
            });
        }

        $users = $query
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    /**
     * User detail
     */
    public function show(Request $request, User $user)
    {
        $this->authorizeAdmin($request);

        $user->load([
            'roles:id,name,slug,description',
            'customerProfile',
        ]);

        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    /**
     * Update user profile
     */
    public function update(Request $request, User $user)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ]);

        $emailChanged = strtolower($user->email) !== strtolower($validated['email']);

        $user->name = $validated['name'];
        $user->email = strtolower($validated['email']);

        // Email ပြောင်းလဲလျှင် verification ပြန်လိုအပ်စေမယ်။
        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'User profile updated successfully.',
            'data' => $user->fresh()->load('roles:id,name,slug'),
        ]);
    }

    /**
     * Available roles
     */
    public function roles(Request $request)
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'success' => true,
            'data' => Role::query()
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description']),
        ]);
    }

    /**
     * Replace user's roles
     */
    public function syncRoles(Request $request, User $user)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'role_ids' => ['required', 'array'],
            'role_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('roles', 'id'),
            ],
        ]);

        $roleIds = array_map('intval', $validated['role_ids']);

        DB::transaction(function () use ($request, $user, $roleIds) {
            $user->load('roles');

            $currentRoleIds = $user->roles->pluck('id')
                ->map(fn($id) => (int) $id)
                ->all();

            $adminRole = Role::where('slug', 'admin')->first();

            // Prevent removing your own admin access.
            if (
                $request->user()->id === $user->id &&
                $adminRole &&
                in_array($adminRole->id, $currentRoleIds, true) &&
                !in_array($adminRole->id, $roleIds, true)
            ) {
                throw ValidationException::withMessages([
                    'role_ids' => 'ကိုယ့် Admin Role ကို ကိုယ်တိုင်ဖယ်ရှားလို့မရပါ။',
                ]);
            }

            // Prevent removing the last admin.
            if (
                $adminRole &&
                in_array($adminRole->id, $currentRoleIds, true) &&
                !in_array($adminRole->id, $roleIds, true)
            ) {
                $adminCount = User::whereHas('roles', function ($query) {
                    $query->where('slug', 'admin');
                })->count();

                if ($adminCount <= 1) {
                    throw ValidationException::withMessages([
                        'role_ids' => 'နောက်ဆုံးကျန်ရှိနေသော Admin Role ကို ဖယ်ရှားလို့မရပါ။',
                    ]);
                }
            }

            $user->roles()->sync($roleIds);
        });

        return response()->json([
            'success' => true,
            'message' => 'User roles updated successfully.',
            'data' => $user->fresh()->load('roles:id,name,slug'),
        ]);
    }
}
