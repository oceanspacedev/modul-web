<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\User;
use Tests\TestCase;

// Konfirmasi aksi memakai dialog aplikasi (atribut data-confirm), bukan kotak confirm() bawaan browser.
class ConfirmDialogTest extends TestCase
{
    public function test_admin_views_no_longer_use_the_browser_confirm_box(): void
    {
        // Halaman peserta (kuis, game) tidak memuat skrip admin, dan pemilih peserta menampilkan daftar nama panjang,
        // jadi empat tempat itu sengaja tetap memakai confirm() bawaan.
        $allowed = ['learning_module/portal/quiz.blade.php', 'learning_module/portal/quiz_game.blade.php',
            'training/portal/quiz.blade.php', 'training/partials/participant-picker.blade.php'];

        $offenders = collect(glob(resource_path('views/{,*/,*/*/,*/*/*/}*.blade.php'), GLOB_BRACE))
            ->reject(fn ($path) => in_array(strtr(substr($path, strlen(resource_path('views')) + 1), DIRECTORY_SEPARATOR, '/'), $allowed, true))
            ->filter(fn ($path) => preg_match('/(?<![\w.])confirm\(/', file_get_contents($path)))
            ->map(fn ($path) => basename(dirname($path)).'/'.basename($path))
            ->values()
            ->all();

        $this->assertSame([], $offenders, 'Pakai data-confirm atau window.confirmAction().');
    }

    public function test_delete_form_carries_an_escaped_confirm_message(): void
    {
        Area::create(['name' => 'PT "KUTIP" <B>']);

        $this->actingAs(User::where('username', 'admin')->first())->get('/area')
            ->assertOk()
            ->assertSee('data-confirm="Hapus area PT &quot;KUTIP&quot; &lt;B&gt;?"', false)
            ->assertDontSee('onsubmit="return confirm(', false);
    }

    public function test_the_dialog_script_is_loaded_on_admin_pages(): void
    {
        $this->actingAs(User::where('username', 'admin')->first())->get('/area')->assertSee('script.js', false);
        $this->assertStringContainsString('window.confirmAction = function', file_get_contents(public_path('script.js')));
    }
}
