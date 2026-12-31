<?php

namespace App\Jobs;

use App\Models\DocumentDraft;
use App\Services\DocumentBuilderAiService;

/**
 * Dokumen Builder: AI menyusun isi draf dari jawaban form bertahap. Menunggu Gemini bisa sampai beberapa menit, jadi
 * dikerjakan worker AI; halaman proses mengambil hasilnya lewat polling (DocumentBuilderController::aiStatus).
 */
class GenerateDocumentDraft extends AiTask
{
    public function __construct(string $token, public int $draftId)
    {
        parent::__construct($token);
    }

    protected function run(): array
    {
        $draft = DocumentDraft::with(['category', 'odDocument.documentRequest'])->findOrFail($this->draftId);

        // Bagian yang tidak disusun AI tetap tersimpan: Wewenang saat level Staff dan bagian draf lama di luar template.
        $content = (new DocumentBuilderAiService)->compose($draft);
        $draft->update(['content' => [...$draft->content ?? [], ...$content], 'edit_token' => $this->token]);

        // Isi draf sekarang jadi sumber kebenarannya, jadi token tidak perlu digantung lagi. Hanya dibersihkan kalau
        // masih token pekerjaan ini; penyusunan baru yang sudah dimulai jangan sampai kehilangan tokennya.
        DocumentDraft::whereKey($draft->getKey())->where('ai_token', $this->token)->update(['ai_token' => null]);

        // Halaman proses sudah tahu alamat editornya; cukup tandai selesai.
        return [];
    }
}
