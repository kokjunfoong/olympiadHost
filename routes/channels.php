<?php

use App\Models\Translation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Live poll tallies and states; the same data the voting pages already show to anyone signed in.
Broadcast::channel('polls', fn ($user) => $user->can('view'));

// Who is in this translation's editor. An array (not true) makes a presence channel, and the client is given only id and name.
Broadcast::channel('translation.{translation}', function (User $user, Translation $translation) {
    if (! $translation->isVisibleTo($user)) {
        return false;
    }

    return ['id' => (int) $user->id, 'name' => (string) $user->name];
});
