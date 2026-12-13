<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VideoComment;

class VideoCommentPolicy
{
    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:VideoComment');
    }

    /**
     * Authors may remove their own comments; moderators (Delete:VideoComment) may remove anyone's.
     */
    public function delete(User $user, VideoComment $comment): bool
    {
        return $comment->user_id === $user->id || $user->checkPermissionTo('Delete:VideoComment');
    }
}
