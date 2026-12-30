<?php

use Illuminate\Support\Facades\Broadcast;

// Admins of an organisation receive live gate activity for all its branches.
Broadcast::channel('organisation.{organisationId}', function ($user, int $organisationId) {
    return $user->isAdmin() && $user->active && $user->organisation_id === $organisationId;
});
