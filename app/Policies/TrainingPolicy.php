<?php

namespace App\Policies;

use App\Models\Training;
use App\Models\User;

class TrainingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('ViewAny:Training');
    }

    public function view(User $user, Training $training): bool
    {
        return $user->checkPermissionTo('View:Training');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:Training');
    }

    /**
     * Covers every management action on a training: participants, quiz, attendance, WhatsApp, Zoom.
     */
    public function update(User $user, Training $training): bool
    {
        return $user->checkPermissionTo('Update:Training');
    }

    public function delete(User $user, Training $training): bool
    {
        return $user->checkPermissionTo('Delete:Training');
    }
}
