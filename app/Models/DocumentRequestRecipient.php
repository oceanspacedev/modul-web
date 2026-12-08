<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Nomor WhatsApp pengelola yang menerima kabar Permintaan Dokumen baru. Nomor disimpan dalam format 62…. Nomor yang
 * diberi kategori hanya dikabari pengajuan kategori itu; tanpa kategori berarti semua kategori.
 */
class DocumentRequestRecipient extends Model
{
    public const MAX = 10;

    protected $guarded = ['id'];

    /** @return BelongsToMany<DocumentCategory, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(DocumentCategory::class, 'document_category_recipients')->orderBy('sort')->orderBy('document_categories.id');
    }

    /**
     * Nomor yang dikabari pengajuan kategori ini: yang memilih kategori itu, atau yang tidak memilih kategori apa pun.
     *
     * @param  Builder<DocumentRequestRecipient>  $query
     */
    public function scopeForCategory(Builder $query, ?int $categoryId): void
    {
        $query->where(fn (Builder $q) => $q->whereDoesntHave('categories')
            ->when($categoryId, fn (Builder $q) => $q->orWhereHas('categories', fn (Builder $c) => $c->whereKey($categoryId))));
    }
}
