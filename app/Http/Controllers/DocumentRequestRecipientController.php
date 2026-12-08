<?php

namespace App\Http\Controllers;

use App\Models\DocumentRequestRecipient;
use App\Support\WhatsAppNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Nomor WhatsApp pengelola Permintaan Dokumen (di halaman Kategori Dokumen), beserta kategori yang dipegangnya.
 */
class DocumentRequestRecipientController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // 0812… / +62 812… disimpan sebagai 62812…; isian yang bukan nomor dibiarkan supaya kena pesan "tidak valid".
        $raw = (string) $request->input('whatsapp');
        $request->merge(['whatsapp' => WhatsAppNumber::normalize($raw) ?: $raw]);

        $data = $request->validateWithBag('recipient', [
            'recipient_name' => ['required', 'string', 'max:60'],
            'whatsapp' => ['required', 'regex:/^628\d{8,12}$/', Rule::unique('document_request_recipients', 'whatsapp')],
            ...self::categoryRules(),
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'whatsapp.unique' => 'Nomor ini sudah terdaftar.',
        ], ['recipient_name' => 'nama', 'whatsapp' => 'nomor WhatsApp', 'category_ids.*' => 'kategori']);

        if (DocumentRequestRecipient::count() >= DocumentRequestRecipient::MAX) {
            return back()->with('error', 'Maksimal '.DocumentRequestRecipient::MAX.' nomor pengelola.');
        }

        $recipient = DocumentRequestRecipient::create(['name' => $data['recipient_name'], 'whatsapp' => $data['whatsapp']]);
        $recipient->categories()->sync($data['category_ids'] ?? []);

        return back()->with('success', "Nomor {$data['recipient_name']} ditambahkan.");
    }

    /** Ubah kategori yang dikabarkan ke nomor ini; tanpa kategori = semua kategori. */
    public function update(Request $request, DocumentRequestRecipient $recipient): RedirectResponse
    {
        $data = $request->validate(self::categoryRules(), [], ['category_ids.*' => 'kategori']);

        $recipient->categories()->sync($data['category_ids'] ?? []);

        return back()->with('success', "Kategori untuk {$recipient->name} disimpan.");
    }

    public function destroy(DocumentRequestRecipient $recipient): RedirectResponse
    {
        $recipient->delete();

        return back()->with('success', "Nomor {$recipient->name} dihapus.");
    }

    /** @return array<string, mixed> */
    private static function categoryRules(): array
    {
        return [
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists('document_categories', 'id')],
        ];
    }
}
