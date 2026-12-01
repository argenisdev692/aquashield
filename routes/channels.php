<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast channels
|--------------------------------------------------------------------------
|
| AI generation progress (Campaigns, SocialMedia, Post) is broadcast on the
| causer's own private channel. Private channels are authorized here, not by
| the client: without this callback the subscription is refused and the
| progress UI silently falls back to polling.
|
| The check is identity, not capability: the channel carries progress for
| work the user themselves started, so a user may only listen to their own id.
|
*/

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->getKey() === $id;
});
