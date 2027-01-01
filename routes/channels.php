<?php

use App\Models\Lot;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Admins of an organisation receive live gate activity for all its branches.
Broadcast::channel('organisation.{organisationId}', function ($user, int $organisationId) {
    return $user->isAdmin() && $user->active && $user->organisation_id === $organisationId;
});

// Who is at a branch right now. Its attendants join from the gate app; the admin joins to watch.
Broadcast::channel('branch.{lotId}', function (User $user, int $lotId) {
    $allowed = $user->active && ($user->isAdmin()
        ? Lot::whereKey($lotId)->where('organisation_id', $user->organisation_id)->exists()
        : $user->lot_id === $lotId);

    return $allowed ? ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value] : false;
});
