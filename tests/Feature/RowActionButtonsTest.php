<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\DocumentDraft;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

// Tombol aksi per baris tabel memakai satu gaya: tombol teks kecil "Edit" / "Hapus", bukan ikon saja.
class RowActionButtonsTest extends TestCase
{
    private function odLeader(): User
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $user->assignRole(Role::OD_LEADER);

        return $user->fresh();
    }

    private function assertTextRowActions(string $html): void
    {
        // Hanya isi tabel: ikon di menu samping atau kotak unggah tidak dihitung.
        $rows = implode('', array_map(fn ($part) => explode('</tbody>', $part)[0], array_slice(explode('<tbody>', $html), 1)));

        $this->assertMatchesRegularExpression('/class="btn btn-default btn-xs">Edit<\/a>/', $rows);
        $this->assertMatchesRegularExpression('/class="btn btn-default btn-xs text-danger"[^>]*>Hapus<\/button>/', $rows);
        $this->assertStringNotContainsString('fa-pen', $rows);
        $this->assertStringNotContainsString('fa-trash', $rows);
    }

    public function test_od_report_documents_use_text_row_actions(): void
    {
        $leader = $this->odLeader();
        OdDocument::create([
            'title' => 'SOP Cuti "Tahunan"',
            'jenis' => 'SOP',
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
            'pic_user_id' => $leader->id,
            'submitted_at' => today(),
            'month' => today()->format('Y-m'),
        ]);

        $html = $this->actingAs($leader)->get(route('od-report.documents.index'))->assertOk()->getContent();

        $this->assertTextRowActions($html);
        // Nama dokumen ikut di pesan konfirmasi hapus, aman untuk tanda kutip.
        $this->assertStringContainsString('data-confirm="Hapus dokumen SOP Cuti &quot;Tahunan&quot;?"', $html);
    }

    public function test_document_builder_uses_text_row_actions(): void
    {
        $leader = $this->odLeader();
        $category = DocumentCategory::create(['code' => 'KEB', 'name' => 'Kebijakan', 'is_active' => true, 'sort' => 99]);
        DocumentDraft::create(['document_category_id' => $category->id, 'user_id' => $leader->id, 'title' => 'Kebijakan Cuti', 'content' => ['objective' => 'Mengatur hak cuti karyawan.']]);

        $html = $this->actingAs($leader)->get(route('document-builder.index'))->assertOk()->getContent();

        $this->assertTextRowActions($html);
        $this->assertStringContainsString('btn-xs">Word</a>', $html);
    }

    public function test_document_categories_say_edit_like_the_other_lists(): void
    {
        DocumentCategory::create(['code' => 'KEB', 'name' => 'Kebijakan', 'is_active' => true, 'sort' => 99]);

        $html = $this->actingAs(User::where('username', 'admin')->first())->get(route('document-category.index'))->assertOk()->getContent();

        $this->assertTextRowActions($html);
        $this->assertStringNotContainsString('>Ubah</a>', $html);
    }

    public function test_od_report_status_settings_use_text_row_actions(): void
    {
        $html = $this->actingAs($this->odLeader())->get(route('od-report.settings.index'))->assertOk()->getContent();

        $statusRows = explode('</tbody>', explode('<tbody>', $html)[1])[0];

        $this->assertStringContainsString('class="btn btn-default btn-xs">Simpan</button>', $statusRows);
        $this->assertStringNotContainsString('fa-save', $statusRows);
        $this->assertStringNotContainsString('fa-trash', $statusRows);
    }
}
