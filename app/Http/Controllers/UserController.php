<?php

// app/Http/Controllers/UserController.php
namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        $users = User::all();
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
        // Validate the request data
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'team' => 'nullable|required_with:role_id|string|max:255',
            'role_id' => 'nullable|string|in:2,3,4',
        ]);

        // Convert the team value to uppercase
        $team = isset($validatedData['team']) ? strtoupper($validatedData['team']) : null;

        // Create the user with the validated data and uppercase team value
        $user = User::create([
            'name' => $validatedData['name'],
            'email' => $validatedData['email'],
            'password' => bcrypt($validatedData['password']),
            'team' => $team, // Use the uppercase team value
            'role_id' => $validatedData['role_id'] ?? null,
        ]);

        // Redirect or return response
        return redirect()->route('users.create')->with('success', 'User (' . $validatedData['name'] . ') created successfully!');
    }

    public function destroy(User $user)
    {
        // Delete the user
        $user->delete();

        // Redirect with success message
        return redirect()->route('users.index')->with('success', 'User deleted successfully!');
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

        $code = strtoupper($validatedData['tag']) . (isset($validatedData['number']) ? '-' . $validatedData['number'] : '');
        if (Delegation::where('code', $code)->exists()) {
            return back()->withInput()->withErrors(['number' => "Delegation $code already exists."]);
        }

        Delegation::create([
            'name' => $validatedData['name'],
            'tag' => $validatedData['tag'],
            'country_code' => strtoupper($validatedData['tag']),
            'number' => $validatedData['number'] ?? null,
            'code' => $code,
        ]);

        // Redirect or return response
        return redirect()->route('delegations.create')->with('success', 'Delegation (' . $validatedData['name'] . ') created successfully!');
    }

    public function destroyDelegation(Delegation $delegation)
    {
        // Delete the user
        $delegation->delete();

        // Redirect with success message
        return redirect()->route('delegations.index')->with('success', 'User deleted successfully!');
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
            'role' => 'required|string|in:' . implode(',', array_keys(Permissions::BUNDLES)),
            'delegation_id' => 'nullable|integer|exists:delegations,id',
        ]);

        $user->grantRole($data['role'], $data['delegation_id'] ?? null);

        return redirect()->route('users.grants', $user)->with('success', 'Grant added.');
    }

    public function destroyGrant(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => 'required|string|in:' . implode(',', array_keys(Permissions::BUNDLES)),
            'team_id' => 'required|integer|min:0',
        ]);

        $user->revokeRoles([$data['role']], (int) $data['team_id']);

        return redirect()->route('users.grants', $user)->with('success', 'Grant removed.');
    }
}
