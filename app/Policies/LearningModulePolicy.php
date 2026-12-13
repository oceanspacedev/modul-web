<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\LearningModule;
use App\Models\LearningModuleItem;
use App\Models\User;

/**
 * Modul Belajar biasa dikelola dengan hak akses LearningModule; kuis milik video/dokumen dikelola oleh yang boleh
 * mengubah video/dokumen tersebut (Update:Video, Update:Document).
 */
class LearningModulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('ViewAny:LearningModule');
    }

    public function view(User $user, LearningModule $module): bool
    {
        return $this->allows($user, $module, 'View');
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('Create:LearningModule');
    }

    /**
     * Covers every management action on a module: materials, questions, publishing, results.
     */
    public function update(User $user, LearningModule $module): bool
    {
        return $this->allows($user, $module, 'Update');
    }

    public function delete(User $user, LearningModule $module): bool
    {
        return ! $module->isOwned() && $this->allows($user, $module, 'Delete');
    }

    /**
     * Modul biasa: hanya yang dipublikasikan dan menyasar divisi serta jabatan user. Kuis video: setiap user login
     * (galeri video publik). Kuis dokumen: yang boleh melihat dokumen itu.
     */
    public function take(User $user, LearningModule $module): bool
    {
        if (! $module->isOwned()) {
            return $user->checkPermissionTo('View:MyLearningModules') && $module->isVisibleTo($user);
        }

        if (! $module->is_published) {
            return false;
        }

        if ($module->isOwnedByVideo()) {
            return true;
        }

        if ($module->source_type === LearningModuleItem::TYPE_DOCUMENT) {
            $module->loadMissing('source');

            return $module->source instanceof Document && $user->can('view', $module->source);
        }

        return false;
    }

    private function allows(User $user, LearningModule $module, string $action): bool
    {
        return $user->checkPermissionTo(match ($module->source_type) {
            LearningModuleItem::TYPE_VIDEO => 'Update:Video',
            LearningModuleItem::TYPE_DOCUMENT => 'Update:Document',
            default => $action.':LearningModule',
        });
    }
}
