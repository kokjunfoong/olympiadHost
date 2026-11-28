<!-- resources/views/users/create.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <h1 class="flex items-center justify-start mb-4 ml-4">
            <a href="{{ route('users.index') }}" class="text-white hover:text-gray-300 mr-4" style="font-size: 24px;">
                &lt;
            </a>
        </h1>

        <div class="flex items-center">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Create New User
            </h2>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="container mx-auto">
            <div class="max-w-7xl mx-auto bg-white shadow-sm sm:rounded-lg p-6">
                <form action="{{ route('users.store') }}" method="POST">
                    @csrf

                    <div class="mb-4">
                        <label for="name" class="block text-gray-700 text-sm font-bold mb-2">Name</label>
                        <input type="text" name="name" id="name"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('name') }}" required
                            autofocus />
                    </div>

                    <div class="mb-4">
                        <label for="email" class="block text-gray-700 text-sm font-bold mb-2">Email</label>
                        <input type="email" name="email" id="email"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('email') }}"
                            required />
                    </div>
                    <div class="mb-4">
                        <label for="username" class="block text-gray-700 text-sm font-bold mb-2">Username (optional)</label>
                        <input type="text" name="username" id="username" maxlength="50" autocapitalize="none" spellcheck="false"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('username') }}"
                            placeholder="Blank: the part of the email before @" />
                        <p class="mt-1 text-xs text-gray-500">3-50 characters: a-z, 0-9, dot, underscore, dash; no @. Used to log in instead of the email.</p>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="block text-gray-700 text-sm font-bold mb-2">Password</label> <x-help key="users.password" />
                        <input type="password" name="password" id="password"
                            class="form-control rounded-md shadow-sm mt-1 w-full" required />
                    </div>

                    <div class="mb-4">
                        <label for="team" class="block text-gray-700 text-sm font-bold mb-2">Delegation</label> <x-help key="users.delegation_field" />
                        <input type="text" name="team" id="team"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('team') }}"
                            required />
                    </div>

                    <div class="mb-4">
                        <label for="role_id" class="block text-gray-700 text-sm font-bold mb-2">Role</label> <x-help key="users.role_field" />
                        <select name="role_id" id="role_id" class="form-select rounded-md shadow-sm mt-1 w-full">
                            <option value="2">Admin</option>
                            <option value="3">Leader</option>
                            <option value="4">Examiner</option>
                            <option value="">None: assign per-delegation grants afterwards</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Create User
                    </button>
                    @if ($errors->any())
                        <div class="mt-4">
                            <ul class="list-disc list-inside text-red-500">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
