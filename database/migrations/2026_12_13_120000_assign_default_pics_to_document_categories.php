<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pembagian PIC bawaan Kategori Dokumen tim OD (dikonfirmasi 13 Desember 2026), supaya saat rilis cukup `migrate`:
 * JD, IK ke Rizal; SE, MEMO, SOP ke Sekar; Dokumen Lainnya ke keduanya (bergiliran, lihat DocumentCategory::nextPic).
 *
 * Sebelumnya tidak ada kategori yang punya PIC bawaan, jadi setiap pengajuan masuk tanpa PIC dan hanya terlihat oleh
 * OD Leader. Migrasi ini juga memberi PIC ke dokumen pengajuan lama yang belum punya, mengikuti kategorinya.
 *
 * Hanya mengisi yang masih kosong: kategori yang sudah diatur dari halaman Kategori Dokumen dan dokumen yang sudah
 * ber-PIC dibiarkan. Di instalasi tanpa kedua akun ini (tes, instalasi baru) tidak ada yang berubah.
 */
return new class extends Migration
{
    private const RIZAL = 'rizalhamdi';

    private const SEKAR = 'sekarayuningsrikandi';

    /** Kode kategori => username PIC bawaannya. */
    private const PICS = [
        'JD' => [self::RIZAL],
        'IK' => [self::RIZAL],
        'SE' => [self::SEKAR],
        'MEMO' => [self::SEKAR],
        'SOP' => [self::SEKAR],
        'Dokumen Lainnya' => [self::RIZAL, self::SEKAR],
    ];

    public function up(): void
    {
        $userIds = DB::table('users')->whereIn('username', [self::RIZAL, self::SEKAR])->whereNull('deleted_at')->pluck('id', 'username');

        foreach (self::PICS as $code => $usernames) {
            $categoryId = DB::table('document_categories')->where('code', $code)->value('id');
            $picIds = array_values(array_filter(array_map(fn (string $username) => $userIds[$username] ?? null, $usernames)));

            if (! $categoryId || count($picIds) !== count($usernames)) {
                continue;
            }

            if (DB::table('document_category_pics')->where('document_category_id', $categoryId)->exists()) {
                continue;
            }

            DB::table('document_category_pics')->insert(
                array_map(fn ($userId) => ['document_category_id' => $categoryId, 'user_id' => $userId], $picIds)
            );

            // Pengajuan lama: hanya kategori ber-PIC tunggal. Kategori bersama dibagi leader dari halaman pengajuan.
            if (count($picIds) === 1) {
                DB::table('od_documents')->whereNotNull('document_request_id')->whereNull('pic_user_id')->where('jenis', $code)
                    ->update(['pic_user_id' => $picIds[0]]);
            }
        }
    }

    /**
     * Tidak ada yang dikembalikan: migrasi hanya mengisi yang kosong, dan PIC setelahnya bisa saja sudah diubah tim OD.
     */
    public function down(): void {}
};
