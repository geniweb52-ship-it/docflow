<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $roles = Role::query()->with('permissions')->orderBy('label')->get()->map(fn (Role $r) => [
            'code' => $r->name,
            'label' => $r->getAttribute('label'),
            'mfa_required' => (bool) $r->getAttribute('mfa_required'),
            'permissions' => $r->permissions->pluck('name')->sort()->values(),
        ]);

        return response()->json(['data' => $roles]);
    }
}
