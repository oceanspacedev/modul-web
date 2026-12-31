<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * File dari pemohon Permintaan Dokumen untuk satu dokumen: lampiran pendukung uraian, template yang sudah diisi
 * (kategori bertemplate seperti Jobdesk), atau file dari kolom tambahan Form Pengajuan (field_key). Hanya tim OD yang
 * bisa membukanya.
 */
class OdDocumentAttachment extends Model
{
    public const KIND_LAMPIRAN = 'lampiran';

    public const KIND_TEMPLATE = 'template';

    /* Jenis dan batas file diatur per kolom di Form Pengajuan kategori (DocumentRequestField). */

    protected $guarded = ['id'];

    /** @return BelongsTo<OdDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(OdDocument::class, 'od_document_id')->withTrashed();
    }

    /** File yang bisa dibaca AI Dokumen Builder sebagai sumber (mis. jobdesk yang diisi pemohon). */
    public function isBuilderSource(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), DocumentDraft::SOURCE_EXTENSIONS, true);
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1, ',', '.').' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }

    public function icon(): string
    {
        return match (strtolower(pathinfo($this->name, PATHINFO_EXTENSION))) {
            'pdf' => 'fa-file-pdf',
            'doc', 'docx' => 'fa-file-word',
            'xls', 'xlsx' => 'fa-file-excel',
            'vsd', 'vsdx' => 'fa-project-diagram',
            'ppt', 'pptx' => 'fa-file-powerpoint',
            'jpg', 'jpeg', 'png' => 'fa-file-image',
            'zip', 'rar' => 'fa-file-archive',
            'txt', 'csv' => 'fa-file-alt',
            default => 'fa-file',
        };
    }
}
