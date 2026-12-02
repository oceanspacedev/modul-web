<?php

namespace Tests\Feature;

use App\Models\DocumentCategory;
use App\Models\OdActivity;
use App\Models\OdDocument;
use App\Models\OdDocumentStatus;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Halaman tambah/edit memakai kerangka yang sama: judul "Tambah …" / "Edit …", tombol "Kembali" di kanan atas,
// dan di bawah form "Batal" + "Simpan" (tambah) atau "Simpan Perubahan" (edit).
class FormPageLayoutTest extends TestCase
{
    private const BACK_BUTTON = '<i class="fas fa-arrow-left"></i> Kembali</a>';

    private function admin(): User
    {
        return User::where('username', 'admin')->first();
    }

    private function odLeader(): User
    {
        $user = User::factory()->staff()->create(['nama_lengkap' => 'LEADER OD']);
        $user->setOdReportAccess(User::OD_LEADER);

        return $user->fresh();
    }

    public function test_training_create_says_tambah_and_has_a_back_button(): void
    {
        $this->actingAs($this->admin())->get('/training/create')
            ->assertOk()
            ->assertSee('<title>Tambah Pelatihan', false)
            ->assertSee('Tambah Pelatihan')
            ->assertSee(self::BACK_BUTTON, false)
            ->assertDontSee('Buat Pelatihan')
            ->assertDontSee('Simpan Pelatihan');
    }

    public function test_od_report_edit_pages_say_edit_with_back_and_cancel_buttons(): void
    {
        $leader = $this->odLeader();
        $document = OdDocument::create([
            'title' => 'SOP Cuti', 'jenis' => 'SOP', 'pic_user_id' => $leader->id, 'submitted_at' => today(), 'month' => today()->format('Y-m'),
            'od_document_status_id' => OdDocumentStatus::firstOfType(OdDocumentStatus::TYPE_OPEN)->id,
        ]);
        $activity = OdActivity::create(['user_id' => $leader->id, 'date' => today(), 'name' => 'Rapat SOP', 'result' => OdActivity::RESULT_DONE]);

        foreach ([[route('od-report.documents.edit', $document), 'Edit Dokumen'], [route('od-report.daily.edit', $activity), 'Edit Aktivitas']] as [$url, $title]) {
            $this->actingAs($leader)->get($url)
                ->assertOk()
                ->assertSee($title)
                ->assertDontSee('Ubah Dokumen')
                ->assertDontSee('Ubah Aktivitas')
                ->assertSee(self::BACK_BUTTON, false)
                ->assertSeeInOrder(['>Batal</a>', 'Simpan Perubahan</button>'], false);
        }
    }

    public function test_category_edit_says_edit_with_back_and_cancel_buttons(): void
    {
        $category = DocumentCategory::create(['code' => 'KEB', 'name' => 'Kebijakan', 'is_active' => true, 'sort' => 99]);

        $this->actingAs($this->admin())->get(route('document-category.edit', $category))
            ->assertOk()
            ->assertSee('Edit Kategori')
            ->assertSee(self::BACK_BUTTON, false)
            ->assertSeeInOrder(['>Batal</a>', 'Simpan Perubahan</button>'], false);
    }

    public function test_save_buttons_use_the_short_labels(): void
    {
        $admin = $this->admin();
        $staff = Role::findByName('STAFF', 'web');

        $this->actingAs($admin)->get('/roles/create')->assertOk()
            ->assertSeeInOrder(['>Batal</a>', 'Simpan'], false)
            ->assertDontSee('Simpan Jabatan Baru');
        $this->actingAs($admin)->get("/roles/{$staff->id}/edit")->assertOk()
            ->assertSeeInOrder(['>Batal</a>', 'Simpan Perubahan'], false)
            ->assertDontSee('Simpan Perubahan Hak Akses');
        $this->actingAs($admin)->get('/video-manage/create')->assertOk()
            ->assertSee(self::BACK_BUTTON, false)
            ->assertDontSee('Kembali ke Galeri')
            ->assertDontSee('Simpan Video');
    }
}
