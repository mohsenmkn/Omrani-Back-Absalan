<?php

namespace Modules\User\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Modules\Acl\App\Models\Group;
use Modules\Auth\App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Validation\Rule;

class UserController extends Controller
{

public function index(Request $request)
{
    $perPage = max(1, min((int) $request->input('per_page', 15), 100));
    $search = trim((string) $request->input('search', ''));

    $users = User::query()
        ->with('roles')
        ->when($search !== '', function ($query) use ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('national_code', 'like', "%{$search}%")
                    ->orWhere('personnel_code', 'like', "%{$search}%");
            });
        })
        ->when($request->filled('employee_type'), fn ($query) => $query->where('employee_type', $request->input('employee_type')))
        ->when($request->has('is_active') && $request->input('is_active') !== '', fn ($query) => $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)))
        ->latest('id')
        ->get();

    $statutes = User::employeeStatutesFor($users->pluck('personnel_code')->all());
    $rows = $users->map(function (User $user) use ($statutes) {
        $position = User::formatEmployeePosition($statutes[(string) $user->personnel_code] ?? null);
        if (!$position) {
            return null;
        }

        return [
            'id' => $user->id,
            'personnel_code' => $user->personnel_code,
            'post_title' => $position->post_title,
            'job_title' => $position->job_title,
            'unit' => $position->unit,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'mobile' => $user->mobile,
                'national_code' => $user->national_code,
                'personnel_code' => $user->personnel_code,
                'email' => $user->email,
                'employee_type' => $user->employee_type,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->map(fn ($role) => ['id' => $role->id, 'name' => $role->name])->values(),
            ],
        ];
    })->filter()->filter(function (array $row) use ($request, $search) {
        if ($request->filled('unit_id') && (string) ($row['unit']->id ?? '') !== (string) $request->input('unit_id')) {
            return false;
        }

        return $search === ''
            || stripos((string) $row['post_title'], $search) !== false
            || stripos((string) $row['job_title'], $search) !== false;
    })->values();

    return response()->json($this->paginateRows($rows, $request, $perPage));
}

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => [
                'required',
                'regex:/^09\d{9}$/',
                Rule::unique('users', 'mobile'),
            ],
            'password' => ['required', 'string', 'min:6'],
            'national_code' => [
                'nullable',
                'digits:10',
                Rule::unique('users', 'national_code'),
            ],
            'personnel_code' => [
                'nullable',
                'digits_between:1,20',
                Rule::unique('users', 'personnel_code'),
            ],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'exists:roles,name'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:groups,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name'           => $validated['name'],
            'mobile'         => $validated['mobile'],
            'password'       => Hash::make($validated['password']),
            'national_code'  => $validated['national_code'] ?? null,
            'personnel_code' => $validated['personnel_code'] ?? null,
            'employee_type'  => 'personnel',
            'is_active'      => array_key_exists('is_active', $validated)
                ? (bool) $validated['is_active']
                : true,
        ]);
        if ($request->has('group_ids')) {
            $user->groups()->sync(
                collect($validated['group_ids'] ?? [])
                    ->mapWithKeys(fn ($id) => [
                        $id => [
                            'assigned_by' => auth()->id(),
                            'assigned_at' => now(),
                        ]
                    ])
            );
            app(\Modules\Acl\App\Services\GroupSyncService::class)
                ->syncUserRoles($user);
        }


        if ($request->has('roles')) {
            $user->syncRoles($validated['roles'] ?? []);
        }

        return response()->json([
            'message' => 'کاربر با موفقیت ایجاد شد',
            'user'    => $user->load('roles'),
        ], 201);
    }

    // نمایش یک کاربر خاص
    public function show(User $user)
    {
        return response()->json($user);
    }

    // ویرایش کاربر
    public function update(Request $request, $id)
    {
        try {
            $user = User::findOrFail($id);

            $validated = $request->validate([
                'name'           => ['sometimes', 'required', 'string', 'max:255'],
                'mobile'         => [
                    'sometimes',
                    'required',
                    'regex:/^09\d{9}$/',
                    Rule::unique('users', 'mobile')->ignore($user->id),
                ],
                'password'       => ['nullable', 'string', 'min:6'],
                'national_code'  => [
                    'nullable',
                    'digits:10',
                    Rule::unique('users', 'national_code')->ignore($user->id),
                ],
                'personnel_code' => [
                    'nullable',
                    'digits_between:1,20',
                    Rule::unique('users', 'personnel_code')->ignore($user->id),
                ],
                'roles'          => ['nullable', 'array'],
                'roles.*'        => ['string', 'exists:roles,name'],
                'is_active'      => ['nullable', 'boolean'],
            ]);

            /**
             * فقط فیلدهایی که ارسال شده‌اند آپدیت شوند
             */
            $dataToUpdate = collect($validated)
                ->only([
                    'name',
                    'mobile',
                    'national_code',
                    'personnel_code',
                ])
                ->toArray();
            if ($request->has('group_ids')) {
                $user->groups()->sync(
                    collect($validated['group_ids'] ?? [])
                        ->mapWithKeys(fn ($id) => [
                            $id => [
                                'assigned_by' => auth()->id(),
                                'assigned_at' => now(),
                            ]
                        ])
                );
                app(\Modules\Acl\App\Services\GroupSyncService::class)
                    ->syncUserRoles($user);
            }

            if (!empty($validated['password'])) {
                $dataToUpdate['password'] = Hash::make($validated['password']);
            }

            /**
             * مدیریت وضعیت فعال/غیرفعال
             */
            if (array_key_exists('is_active', $validated)) {
                $newStatus = (bool) $validated['is_active'];

                // پیمانکار نباید فعال شود
                if ($user->isContractor() && $newStatus) {
                    return response()->json([
                        'message' => 'امکان فعال‌سازی پیمانکار وجود ندارد',
                    ], 403);
                }

                // کاربر نباید بتواند خودش را غیرفعال کند
                if (
                    $user->id === auth()->id()
                    && !$newStatus
                ) {
                    return response()->json([
                        'message' => 'شما نمی‌توانید حساب کاربری خودتان را غیرفعال کنید',
                    ], 403);
                }

                $dataToUpdate['is_active'] = $newStatus;
            }

            /**
             * اگر پیمانکار است، وضعیت همیشه غیرفعال باقی بماند
             */
            if ($user->isContractor()) {
                $dataToUpdate['is_active'] = false;
            }

            $user->update($dataToUpdate);

            /**
             * فقط زمانی نقش‌ها را sync کن که فیلد roles ارسال شده باشد
             */
            if ($request->has('roles')) {
                $user->syncRoles($validated['roles'] ?? []);
            }

            /**
             * اگر کاربر غیرفعال شد، توکن‌های او حذف شود
             */
            if (isset($dataToUpdate['is_active']) && !$dataToUpdate['is_active']) {
                $user->tokens()->delete();
            }

            return response()->json([
                'message' => 'کاربر با موفقیت ویرایش شد',
                'user'    => $user->fresh()->load('roles'),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'خطای اعتبارسنجی',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // حذف کاربر
    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->delete();
        return response()->json(['message' => 'کاربر با موفقیت حذف شد'],200);
    }



    /**
     * دریافت لیست کاربران قابل انتخاب برای گروه‌ها
     * با قابلیت فیلتر بر اساس سمت، واحد و جستجوی عمومی
     */
    public function selectable(Request $request)
{
    $request->validate([
        'search' => ['nullable', 'string', 'max:100'],
        'position_search' => ['nullable', 'string', 'max:100'],
        'unit_id' => ['nullable', 'integer'],
        'is_active' => ['nullable', 'boolean'],
        'exclude_group' => ['nullable', 'integer', 'exists:groups,id'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
    ]);

    $perPage = min((int) $request->input('per_page', 100), 200);
    $search = trim((string) $request->input('search', ''));
    $positionSearch = trim((string) $request->input('position_search', ''));

    $users = User::query()
        ->where('is_active', true)
        ->where('employee_type', '!=', 'contractor')
        ->when($search !== '', function ($query) use ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('national_code', 'like', "%{$search}%")
                    ->orWhere('personnel_code', 'like', "%{$search}%");
            });
        })
        ->when($request->filled('exclude_group'), fn ($query) => $query->whereDoesntHave('groups', fn ($groups) => $groups->where('groups.id', $request->input('exclude_group'))))
        ->orderBy('name')
        ->get();

    $statutes = User::employeeStatutesFor($users->pluck('personnel_code')->all());
    $rows = $users->map(function (User $user) use ($statutes) {
        $position = User::formatEmployeePosition($statutes[(string) $user->personnel_code] ?? null);
        if (!$position) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'personnel_code' => $user->personnel_code,
            'post_title' => $position->post_title,
            'job_title' => $position->job_title,
            'unit_id' => $position->organizational_unit_id,
            'unit_title' => $position->unit?->title,
            'display_label' => sprintf('%s — %s — %s', $user->name, $position->post_title ?: $position->job_title ?: 'بدون سمت', $position->unit?->title ?: 'بدون واحد'),
        ];
    })->filter()->filter(function (array $row) use ($request, $positionSearch) {
        if ($request->filled('unit_id') && (string) ($row['unit_id'] ?? '') !== (string) $request->input('unit_id')) {
            return false;
        }

        return $positionSearch === ''
            || stripos((string) $row['post_title'], $positionSearch) !== false
            || stripos((string) $row['job_title'], $positionSearch) !== false;
    })->values();

    return response()->json($this->paginateRows($rows, $request, $perPage));
}

    public function positions()
{
    $codes = User::query()->whereNotNull('personnel_code')->pluck('personnel_code')->all();
    $positions = collect(User::employeeStatutesFor($codes))
        ->pluck('PostTitle')
        ->filter(fn ($title) => is_string($title) && trim($title) !== '')
        ->unique()
        ->sort()
        ->take(100)
        ->values();

    return response()->json(['data' => $positions]);
}



    // در Modules/Acl/App/Http/Controllers/GroupController.php

    public function users(Group $group): JsonResponse
{
    $users = $group->users()->get(['users.*']);
    $statutes = User::employeeStatutesFor($users->pluck('personnel_code')->all());

    $data = $users->map(function (User $user) use ($statutes) {
        $position = User::formatEmployeePosition($statutes[(string) $user->personnel_code] ?? null);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'personnel_code' => $user->personnel_code,
            'post_title' => $position?->post_title,
            'job_title' => $position?->job_title,
            'unit_title' => $position?->unit?->title,
            'is_active' => (bool) $user->is_active,
            'assigned_at' => $user->pivot->assigned_at,
            'assigned_by' => $user->pivot->assigned_by,
        ];
    });

    return response()->json(['data' => $data]);
}



    // در فایل UserController.php

    private function paginateRows($rows, Request $request, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input('page', 1));
        $rows = collect($rows);

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
    }
    public function search(Request $request): JsonResponse
    {
        $query = User::query()->where('is_active', true);

        if ($request->filled('q')) {
            $search = trim($request->input('q'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('personnel_code', 'like', "%{$search}%")
                    ->orWhere('national_code', 'like', "%{$search}%");
            });
        }

        $users = $query->select('id', 'name', 'mobile', 'personnel_code', 'national_code')
            ->limit(20)
            ->get();

        return response()->json(['data' => $users]);
    }

}
