<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Setelah gagal simpan, pesan validasi muncul di bawah kolomnya (bukan hanya di daftar atas halaman)
// dan kolom wajib ditandai *.
class FormFieldErrorTest extends TestCase
{
    private function admin(): User
    {
        return User::where('username', 'admin')->first();
    }

    /** Kirim form yang gagal validasi, lalu buka lagi halamannya dan pastikan tiap pesan tampil di bawah kolomnya. */
    private function assertFieldErrorsShown(string $page, string $method, string $action, array $data, array $fields): void
    {
        // assertSessionHasErrors() sengaja tidak dipakai: ia mengganti error yang di-flash, sehingga halaman berikutnya kosong.
        $this->actingAs($this->admin())->from($page)->{$method}($action, $data)->assertRedirect($page);

        $bag = session('errors');
        $messages = $bag instanceof ViewErrorBag ? $bag->getBag('default')->toArray() : $bag['default']['messages'];
        $html = $this->actingAs($this->admin())->get($page)->assertOk()->getContent();

        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $messages);
            $this->assertStringContainsString(
                '<div class="invalid-feedback d-block">'.e($messages[$field][0]).'</div>',
                $html,
                "Pesan error kolom {$field} tidak tampil di bawah kolomnya."
            );
        }
        $this->assertStringContainsString('is-invalid', $html);
    }

    public function test_component_reads_array_names_and_item_errors(): void
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag(['role_id.0' => ['Jabatan tidak valid.'], 'quiz.mode' => ['Mode wajib.']]));
        view()->share('errors', $bag);

        $this->assertStringContainsString('Jabatan tidak valid.', Blade::render('<x-field-error name="role_id[]" />'));
        $this->assertStringContainsString('Mode wajib.', Blade::render('<x-field-error name="quiz[mode]" />'));
        $this->assertSame('', trim(Blade::render('<x-field-error name="title" />')));
    }

    public function test_training_create_marks_required_fields_and_shows_errors(): void
    {
        $html = $this->actingAs($this->admin())->get('/training/create')->assertOk()->getContent();
        foreach (['Judul', 'Pemateri', 'Tanggal', 'Mulai', 'Selesai'] as $label) {
            $this->assertStringContainsString($label.' <span class="text-danger">*</span>', $html);
        }

        $this->assertFieldErrorsShown('/training/create', 'post', '/training', ['title' => '', 'training_date' => ''], ['title', 'training_date', 'trainer_id']);

        // Nama kolom di pesan memakai label form, bukan nama kolom database.
        $this->actingAs($this->admin())->from('/training/create')->post('/training', []);
        $this->actingAs($this->admin())->get('/training/create')
            ->assertSee('Pemateri wajib diisi.')
            ->assertSee('Jam mulai wajib diisi.')
            ->assertDontSee('Trainer id');
    }

    public function test_document_edit_marks_required_fields_keeps_input_and_shows_errors(): void
    {
        $document = Document::create([
            'name' => 'SOP PENJUALAN',
            'divisi_id' => 1,
            'role_id' => Role::findByName('STAFF', 'web')->id,
            'document_type' => 1,
            'path' => 'sop-penjualan-v1.pdf',
            'version' => 1,
        ]);
        $page = "/document/{$document->id}/edit";

        $html = $this->actingAs($this->admin())->get($page)->assertOk()->getContent();
        foreach (['Tipe Dokumen', 'Divisi', 'Jabatan'] as $label) {
            $this->assertStringContainsString($label.' <span class="text-danger">*</span>', $html);
        }

        $this->assertFieldErrorsShown($page, 'put', "/document/{$document->id}", [
            'document_type' => 999, 'divisi_id' => 1, 'role_id' => 0, 'change_note' => 'Revisi bab 2',
        ], ['document_type']);

        // Catatan yang sudah diketik tidak hilang.
        $this->actingAs($this->admin())->from($page)->put("/document/{$document->id}", ['document_type' => 999, 'change_note' => 'Revisi bab 2']);
        $this->actingAs($this->admin())->get($page)->assertSee('value="Revisi bab 2"', false);
    }

    public function test_learning_module_form_shows_errors(): void
    {
        $this->assertFieldErrorsShown('/learning-module/create', 'post', '/learning-module', ['title' => ''], ['title']);
    }

    public function test_user_form_shows_errors(): void
    {
        $this->assertFieldErrorsShown('/user/create', 'post', '/user', ['nama_lengkap' => '', 'area_id' => '', 'username' => ''], ['nama_lengkap', 'area_id', 'username']);
    }

    public function test_role_form_shows_errors(): void
    {
        $this->assertFieldErrorsShown('/roles/create', 'post', '/roles', ['name' => ''], ['name']);
    }
}
