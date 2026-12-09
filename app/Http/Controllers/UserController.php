<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UserIndexRequest;
use App\Http\Requests\User\UserStoreRequest;
use App\Http\Requests\User\UserUpdateRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;

class UserController extends Controller
{

    public function __construct()
    {

        $this->middleware('can:manage-users');

        $this->middleware('permission:create user', ['only' => ['create', 'store']]);
        $this->middleware('permission:read user', ['only' => ['index', 'show']]);
        $this->middleware('permission:update user', ['only' => ['edit', 'update']]);
        $this->middleware('permission:delete user', ['only' => ['destroy', 'destroyBulk']]);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(UserIndexRequest $request)
    {
        $users = User::query();
        if ($request->has('search')) {
            $users->where(function ($query) use ($request) {
                $query->where('name', 'LIKE', "%" . $request->search . "%")
                    ->orWhere('email', 'LIKE', "%" . $request->search . "%");
            });
        }
        if ($request->has(['field', 'order'])) {
            $users->orderBy($request->field, $request->order);
        }
        $perPage = $request->has('perPage') ? $request->perPage : 20;
        $role = auth()->user()->roles->pluck('name')[0];
        $roles = Role::get();
        if ($role != 'superadmin') {
            $users->whereHas('roles', fn ($query) => $query->where('name', 'operator'))
                ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['admin', 'superadmin']));
            $roles = Role::where('name', 'operator')->get();
        }
        return Inertia::render('User/Index', [
            'title'         => __('app.label.user'),
            'filters'       => $request->all(['search', 'field', 'order']),
            'perPage'       => (int) $perPage,
            'users'         => $users->with('roles')->paginate($perPage),
            'roles'         => $roles,
            'breadcrumbs'   => [['label' => __('app.label.user'), 'href' => route('user.index')]],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(UserStoreRequest $request)
    {
        $this->authorize('create', User::class);
        abort_unless((new \App\Policies\UserPolicy)->assignRole($request->user(), $request->string('role')->toString()), 403);
        DB::beginTransaction();
        try {
            $this->lockAdministrationState();
            $this->authorize('create', User::class);
            abort_unless((new \App\Policies\UserPolicy)->assignRole($request->user(), $request->string('role')->toString()), 403);
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);
            $user->assignRole($request->role);
            DB::commit();
            return back()->with('success', __('app.label.created_successfully', ['name' => $user->name]));
        } catch (\Throwable $th) {
            DB::rollback();
            return $this->operationFailed($th);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(UserUpdateRequest $request, $id)
    {
        $target = User::findOrFail($id);
        $this->authorize('update', $target);
        abort_unless((new \App\Policies\UserPolicy)->assignRole($request->user(), $request->string('role')->toString(), $target), 403);
        DB::beginTransaction();
        try {
            // Serialize root-account mutations; policy is rechecked under the lock.
            $this->lockAdministrationState();
            $user = User::findOrFail($id);
            $this->authorize('update', $user);
            abort_unless((new \App\Policies\UserPolicy)->assignRole($request->user(), $request->string('role')->toString(), $user), 403);
            $user->fill([
                'name'      => $request->name,
                'email'     => $request->email,
                'password'  => $request->password ? Hash::make($request->password) : $user->password,
            ]);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
            $user->syncRoles($request->role);
            DB::commit();
            return back()->with('success', __('app.label.updated_successfully', ['name' => $user->name]));
        } catch (\Throwable $th) {
            DB::rollback();
            return $this->operationFailed($th);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(User $user)
    {
        $this->authorize('delete', $user);
        try {
            DB::transaction(function () use ($user) {
                $this->lockAdministrationState();
                $this->authorize('delete', $user->fresh());
                $user->delete();
            });
            return back()->with('success', __('app.label.deleted_successfully', ['name' => $user->name]));
        } catch (\Throwable $th) {
            return $this->operationFailed($th);
        }
    }

    public function destroyBulk(Request $request)
    {
        $data = $request->validate(['id' => ['required', 'array', 'min:1', 'max:100'], 'id.*' => ['required', 'integer', 'distinct', 'exists:users,id']]);
        try {
            DB::transaction(function () use ($data) {
                $this->lockAdministrationState();
                $users = User::whereIn('id', $data['id'])->get();
                foreach ($users as $user) {
                    $this->authorize('delete', $user);
                }
                foreach ($users as $user) {
                    $user->delete();
                }
            });
            return back()->with('success', __('app.label.deleted_successfully', ['name' => count($request->id) . ' ' . __('app.label.user')]));
        } catch (\Throwable $th) {
            return $this->operationFailed($th);
        }
    }
    private function lockAdministrationState(): void
    {
        User::orderBy('id')->lockForUpdate()->get(['id']);
        // Re-evaluate roles revoked by another request before this lock was acquired.
        auth()->user()->unsetRelation('roles')->unsetRelation('permissions');
    }
}
