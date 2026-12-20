<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;

class ChatSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();

        $conv = Conversation::firstOrCreate(['user_id' => $siti->id]);

        if ($conv->messages()->doesntExist()) {
            Message::create([
                'conversation_id' => $conv->id,
                'sender_id' => $siti->id,
                'body' => 'Halo Admin, untuk Alaiya Daily Voal Scarf warna Sage Green ukurannya berapa cm ya?',
                'read_at' => now()->subMinutes(50),
            ]);

            Message::create([
                'conversation_id' => $conv->id,
                'sender_id' => $admin->id,
                'body' => 'Halo Kak Siti! Ukurannya 115 × 115 cm (all size standar harian), bahan Voal Ultrafine adem & tidak menerawang. Kuota Batch PO #12 masih tersisa 65 pcs ya.',
                'read_at' => now()->subMinutes(45),
            ]);

            Message::create([
                'conversation_id' => $conv->id,
                'sender_id' => $siti->id,
                'body' => 'Baik kak, saya sudah konfirmasi PO-2026-001 dan upload bukti transfer BCA.',
                'read_at' => null,
            ]);
        }
    }
}