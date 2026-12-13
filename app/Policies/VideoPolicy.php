<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Video;

class VideoPolicy
{
    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:Video');
    }

    public function update(User $user, Video $video): bool
    {
        return $user->checkPermissionTo('Update:Video');
    }

    public function delete(User $user, Video $video): bool
    {
        return $user->checkPermissionTo('Delete:Video');
    }
}
