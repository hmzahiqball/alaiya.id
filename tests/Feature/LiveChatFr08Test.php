<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveChatFr08Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $siti;

    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@alaiya.id')->firstOrFail();
        $this->siti = User::where('email', 'siti@mahasiswa.ac.id')->firstOrFail();
        $this->rina = User::where('email', 'rina@pegawai.id')->firstOrFail();
    }

    public function test_ac18_live_ajax_polling_incremental_after_id_unread_count_inbox_order_and_persistence(): void
    {
        // Pastikan percakapan Siti lebih lama dari pesan baru Rina
        $sitiConv = Conversation::firstOrCreate(['user_id' => $this->siti->id]);
        $sitiConv->forceFill(['updated_at' => now()->subHour()])->save();

        // 1. Rina mengirim pesan via AJAX JSON -> membuat percakapan 1:1 & naik ke urutan paling atas Inbox Admin
        $sendRes = $this->actingAs($this->rina)
            ->postJson(route('chat.send'), [
                'body' => 'Halo Admin, apakah Pashmina warna Mocha masih ada kuota?',
            ])
            ->assertCreated()
            ->assertJsonPath('message.is_mine', true)
            ->assertJsonPath('message.body', 'Halo Admin, apakah Pashmina warna Mocha masih ada kuota?');

        $rinaMsgId = (int) $sendRes->json('last_id');
        $rinaConv = Conversation::where('user_id', $this->rina->id)->firstOrFail();
        $this->assertEquals(1, Conversation::where('user_id', $this->rina->id)->count());

        // 2. Inbox Admin menampilkan Rina di urutan #1 dengan unread_count = 1 tanpa reload
        $inboxRes = $this->actingAs($this->admin)
            ->getJson(route('admin.chat.inbox'))
            ->assertOk();

        $convs = $inboxRes->json('conversations');
        $this->assertEquals($rinaConv->id, $convs[0]['id']);
        $this->assertEquals(1, $convs[0]['unread_count']);
        $this->assertStringContainsString('WIB', $convs[0]['last_message_at']);

        // 3. Admin mem-poll pesan percakapan Rina -> pesan masuk & read_at pesan Rina otomatis terisi
        $adminPoll = $this->actingAs($this->admin)
            ->getJson(route('admin.chat.messages', ['conversation' => $rinaConv->id, 'after_id' => 0]))
            ->assertOk()
            ->assertJsonPath('last_id', $rinaMsgId);

        $this->assertCount(1, $adminPoll->json('messages'));
        $this->assertNotNull(Message::findOrFail($rinaMsgId)->read_at);

        // Unread count Rina di Inbox Admin otomatis turun menjadi 0
        $inboxAfterRead = $this->actingAs($this->admin)->getJson(route('admin.chat.inbox'))->assertOk();
        $rinaInboxItem = collect($inboxAfterRead->json('conversations'))->firstWhere('id', $rinaConv->id);
        $this->assertEquals(0, $rinaInboxItem['unread_count']);

        // 4. Admin membalas via AJAX JSON
        $replyRes = $this->actingAs($this->admin)
            ->postJson(route('admin.chat.send', $rinaConv), [
                'body' => 'Halo Kak Rina, warna Mocha masih tersedia 30 pcs ya!',
            ])
            ->assertCreated()
            ->assertJsonPath('message.is_admin', true);

        $adminReplyId = (int) $replyRes->json('last_id');
        $this->assertNull(Message::findOrFail($adminReplyId)->read_at);

        // 5. Pelanggan (Rina) melakukan polling inkremental (after_id = pesan terakhirnya) -> hanya menerima balasan baru Admin
        $customerPoll = $this->actingAs($this->rina)
            ->getJson(route('chat.messages', ['after_id' => $rinaMsgId]))
            ->assertOk()
            ->assertJsonPath('last_id', $adminReplyId);

        $polledMsgs = $customerPoll->json('messages');
        $this->assertCount(1, $polledMsgs);
        $this->assertEquals($adminReplyId, $polledMsgs[0]['id']);
        $this->assertEquals('Halo Kak Rina, warna Mocha masih tersedia 30 pcs ya!', $polledMsgs[0]['body']);
        $this->assertStringContainsString('WIB', $polledMsgs[0]['time_wib']);
        $this->assertContains($rinaMsgId, $customerPoll->json('read_sent_ids'));

        // Balasan Admin otomatis ditandai read_at saat pelanggan mem-poll
        $this->assertNotNull(Message::findOrFail($adminReplyId)->read_at);

        // Polling ulang dengan after_id terbaru mengembalikan array kosong (zero duplikasi)
        $this->actingAs($this->rina)
            ->getJson(route('chat.messages', ['after_id' => $adminReplyId]))
            ->assertOk()
            ->assertJsonCount(0, 'messages');

        // 6. Setelah reload halaman, seluruh riwayat tetap tampil persisten di kedua sisi
        $this->actingAs($this->rina)
            ->get(route('chat.index'))
            ->assertOk()
            ->assertSee('Halo Admin, apakah Pashmina warna Mocha masih ada kuota?')
            ->assertSee('Halo Kak Rina, warna Mocha masih tersedia 30 pcs ya!');

        $this->actingAs($this->admin)
            ->get(route('admin.chat.index', ['conversation_id' => $rinaConv->id]))
            ->assertOk()
            ->assertSee('Halo Admin, apakah Pashmina warna Mocha masih ada kuota?')
            ->assertSee('Halo Kak Rina, warna Mocha masih tersedia 30 pcs ya!');
    }

    public function test_ac39_strict_rbac_and_privacy_isolation_for_guest_and_other_customers(): void
    {
        $rinaConv = Conversation::firstOrCreate(['user_id' => $this->rina->id]);
        $rinaConv->messages()->create([
            'sender_id' => $this->rina->id,
            'body' => 'Pesan rahasia milik Rina saja.',
        ]);

        // 1. Guest diarahkan ke halaman login pada seluruh route chat
        $this->get(route('chat.index'))->assertRedirect(route('login'));
        $this->get(route('chat.messages'))->assertRedirect(route('login'));
        $this->post(route('chat.send'), ['body' => 'Guest'])->assertRedirect(route('login'));
        $this->get(route('admin.chat.index'))->assertRedirect(route('login'));
        $this->get(route('admin.chat.inbox'))->assertRedirect(route('login'));
        $this->get(route('admin.chat.messages', $rinaConv))->assertRedirect(route('login'));
        $this->post(route('admin.chat.send', $rinaConv), ['body' => 'Guest'])->assertRedirect(route('login'));

        // 2. Pelanggan A (Siti) ditolak 403 saat mencoba mengakses Inbox Admin atau percakapan Pelanggan B (Rina)
        $this->actingAs($this->siti)->get(route('admin.chat.index'))->assertForbidden();
        $this->actingAs($this->siti)->getJson(route('admin.chat.inbox'))->assertForbidden();
        $this->actingAs($this->siti)->getJson(route('admin.chat.messages', $rinaConv))->assertForbidden();
        $this->actingAs($this->siti)->postJson(route('admin.chat.send', $rinaConv), [
            'body' => 'Siti menyusup ke chat Rina',
        ])->assertForbidden();

        // Pesan Rina tidak berubah & tidak muncul di endpoint polling milik Siti
        $this->assertDatabaseMissing('messages', ['body' => 'Siti menyusup ke chat Rina']);
        $sitiPoll = $this->actingAs($this->siti)->getJson(route('chat.messages', ['after_id' => 0]))->assertOk();
        $this->assertStringNotContainsString('Pesan rahasia milik Rina saja.', (string) $sitiPoll->getContent());

        // 3. Admin yang membuka /live-chat diarahkan ke Inbox Admin (tidak membuat ruang chat dukungan untuk akun admin)
        $this->actingAs($this->admin)->get(route('chat.index'))->assertRedirect(route('admin.chat.index'));
        $this->assertDatabaseMissing('conversations', ['user_id' => $this->admin->id]);
    }

    public function test_ac40_validates_empty_whitespace_length_and_escapes_xss_payloads(): void
    {
        $rinaConv = Conversation::firstOrCreate(['user_id' => $this->rina->id]);
        $countBefore = Message::count();

        // 1. Tolak pesan kosong, hanya spasi/whitespace, dan melebihi 2.000 karakter (Pelanggan & Admin)
        $this->actingAs($this->rina)->postJson(route('chat.send'), ['body' => ''])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->actingAs($this->rina)->postJson(route('chat.send'), ['body' => "   \t\n   "])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->actingAs($this->rina)->postJson(route('chat.send'), ['body' => str_repeat('A', 2001)])->assertStatus(422)->assertJsonValidationErrors('body');

        $this->actingAs($this->admin)->postJson(route('admin.chat.send', $rinaConv), ['body' => '   '])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->actingAs($this->admin)->postJson(route('admin.chat.send', $rinaConv), ['body' => str_repeat('B', 2001)])->assertStatus(422)->assertJsonValidationErrors('body');

        $this->assertEquals($countBefore, Message::count());

        // Pesan tepat 2.000 karakter diterima
        $this->actingAs($this->rina)->postJson(route('chat.send'), ['body' => str_repeat('X', 2000)])->assertCreated();

        // 2. Payload XSS tersimpan sebagai teks biasa & di-escape aman di HTML (tidak mengeksekusi script)
        $xssPayload = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        $this->actingAs($this->rina)->postJson(route('chat.send'), ['body' => $xssPayload])->assertCreated();

        $customerHtml = $this->actingAs($this->rina)->get(route('chat.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString($xssPayload, $customerHtml);
        $this->assertStringContainsString(e($xssPayload), $customerHtml);

        $adminHtml = $this->actingAs($this->admin)
            ->get(route('admin.chat.index', ['conversation_id' => $rinaConv->id]))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString($xssPayload, $adminHtml);
        $this->assertStringContainsString(e($xssPayload), $adminHtml);
    }
}
