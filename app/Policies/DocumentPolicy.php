<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('ViewAny:Document');
    }

    public function view(User $user, Document $document): bool
    {
        return $user->checkPermissionTo('View:Document');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:Document');
    }

    public function update(User $user, Document $document): bool
    {
        return $user->checkPermissionTo('Update:Document');
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->checkPermissionTo('Delete:Document');
    }

    /**
     * Memulihkan dokumen yang dihapus; tanpa model dipakai untuk menampilkan tab "Terhapus".
     */
    public function restore(User $user, ?Document $document = null): bool
    {
        return $user->checkPermissionTo('Restore:Document');
    }
}
