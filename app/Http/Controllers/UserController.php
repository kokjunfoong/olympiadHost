<?php

// app/Http/Controllers/UserController.php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\User;
use App\Support\Audit;
use App\Support\LeaderGrantRefused;
use App\Support\Permissions;
use App\Support\Username;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('role')->get();

        return view('users.index', compact('users'));
    }

    public function delegationIndex()
    {
        $delegations = Delegation::all();

        return view('delegations.index', compact('delegations'));
    }

    public function create()
    {
        return view('users.create');
    }

    public function store(Request $request)
    {
        if ($request->filled('username')) {
            $request->merge(['username' => Username::normalize($request->input('username'))]);
        }

        // Validate the request data
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'username' => Username::rules(),
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'team' => 'nullable|required_with:role_id|string|max:255',
            'role_id' => 'nullable|string|in:2,3,4',
        ]);

        // Convert the team value to uppercase
        $team = isset($validatedData['team']) ? strtoupper($validatedData['team']) : null;

        // Create the user with the validated data and uppercase team value
        DB::transaction(function () use (&$validatedData, $team) {
            $user = User::create([
                'name' => $validatedData['name'],
                // Blank: the User model derives one from the email.
                'username' => $validatedData['username'] ?? null,
                'email' => $validatedData['email'],
                'password' => bcrypt($validatedData['password']),
                'team' => $team, // Use the uppercase team value
                'role_id' => $validatedData['role_id'] ?? null,
            ]);
            Audit::record('user.create', 'user', $user->id, null, null, ['name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'team' => $user->team, 'role_id' => $user->role_id]);
            $validatedData['username'] = $user->username;
        });

        // Redirect or return response
        return redirect()->route('users.create')->with('success', __('common.user_created', ['name' => $validatedData['name'], 'username' => $validatedData['username']]));
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            return redirect()->route('users.index')->with('error', __('admin.cannot_delete_yourself'));
        }
        if ($this->isLastGlobalHost($user)) {
            return redirect()->route('users.index')->with('error', __('admin.cannot_delete_last_host'));
        }

        DB::transaction(function () use ($user) {
            Audit::record('user.delete', 'user', $user->id, null, ['name' => $user->name, 'email' => $user->email, 'team' => $user->team, 'role_id' => $user->role_id, 'grants' => $user->grants()->all()]);
            $user->delete();
        });

        // Redirect with success message
        return redirect()->route('users.index')->with('success', __('admin.user_deleted_successfully'));
    }

    /** Holds the host bundle site-wide and no other user does: deleting them would leave nobody to run the site. */
    private function isLastGlobalHost(User $user): bool
    {
        $t = config('permission.table_names');
        $globalHosts = DB::table($t['model_has_roles'].' as m')->join($t['roles'].' as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_type', User::class)->where('r.name', 'host')->where('m.team_id', Permissions::GLOBAL_TEAM);

        return (clone $globalHosts)->where('m.model_id', $user->id)->exists()
            && ! $globalHosts->where('m.model_id', '!=', $user->id)->exists();
    }

    public function createDelegation()
    {
        return view('delegations.create');
    }

    public function storeDelegation(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'tag' => 'required|string|max:3',
            'number' => 'nullable|integer|min:1|max:9999',
        ]);

        $code = strtoupper($validatedData['tag']).(isset($validatedData['number']) ? '-'.$validatedData['number'] : '');
        if (Delegation::where('code', $code)->exists()) {
            return back()->withInput()->withErrors(['number' => __('common.delegation_exists', ['code' => $code])]);
        }

        DB::transaction(function () use ($validatedData, $code) {
            $delegation = Delegation::create([
                'name' => $validatedData['name'],
                'tag' => $validatedData['tag'],
                'country_code' => strtoupper($validatedData['tag']),
                'number' => $validatedData['number'] ?? null,
                'code' => $code,
            ]);
            Audit::record('delegation.create', 'delegation', $delegation->id, $delegation, null, ['name' => $delegation->name, 'code' => $delegation->code]);
        });

        // Redirect or return response
        return redirect()->route('delegations.create')->with('success', __('common.delegation_created', ['name' => $validatedData['name']]));
    }

    public function destroyDelegation(Delegation $delegation)
    {
        DB::transaction(function () use ($delegation) {
            Audit::record('delegation.delete', 'delegation', $delegation->id, $delegation, ['name' => $delegation->name, 'code' => $delegation->code]);
            $delegation->delete();
        });

        // Redirect with success message
        return redirect()->route('delegations.index')->with('success', __('admin.user_deleted_successfully'));
    }

    public function grants(User $user)
    {
        return view('users.grants', [
            'user' => $user,
            'grants' => $user->grants(),
            'delegations' => Delegation::orderBy('code')->get()->keyBy('id'),
            'bundles' => Permissions::BUNDLES,
        ]);
    }

    public function storeGrant(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => 'required|string|in:'.implode(',', array_keys(Permissions::BUNDLES)),
            'delegation_id' => 'nullable|integer|exists:delegations,id',
        ]);

        try {
            DB::transaction(function () use ($user, $data) {
                $user->grantRole($data['role'], $data['delegation_id'] ?? null);
                Audit::record('grant.add', 'user', $user->id, $data['delegation_id'] ?? null, null, ['role' => $data['role'], 'team_id' => (int) ($data['delegation_id'] ?? Permissions::GLOBAL_TEAM)]);
            });
        } catch (LeaderGrantRefused $e) {
            return redirect()->route('users.grants', $user)->withErrors(['role' => $e->getMessage()])->withInput();
        }

        return redirect()->route('users.grants', $user)->with('success', __('admin.grant_added'));
    }

    public function destroyGrant(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => 'required|string|in:'.implode(',', array_keys(Permissions::BUNDLES)),
            'team_id' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->revokeRoles([$data['role']], (int) $data['team_id']);
            Audit::record('grant.remove', 'user', $user->id, (int) $data['team_id'] ?: null, ['role' => $data['role'], 'team_id' => (int) $data['team_id']]);
        });

        return redirect()->route('users.grants', $user)->with('success', __('admin.grant_removed'));
    }
}
