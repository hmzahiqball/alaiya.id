<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ChatController extends Controller
{
    public const MAX_MESSAGE_LENGTH = 2000;

    /**
     * Halaman Live Chat Pelanggan (1 percakapan aktif per pelanggan — BR-07 poin 1).
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return redirect()->route('admin.chat.index');
        }

        $conversation = Conversation::firstOrCreate(['user_id' => $user->id]);
        $conversation->markIncomingAsReadFor($user);
        $conversation->load('messages.sender');

        return view('customer.chat', compact('conversation'));
    }

    /**
     * Polling inkremental pesan baru untuk pelanggan pemilik percakapan (AC-18, AC-39).
     */
    public function pollMessages(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->isAdmin(), 403, 'Admin mengakses percakapan melalui panel Inbox Admin.');

        $conversation = Conversation::firstOrCreate(['user_id' => $user->id]);
        $afterId = max(0, $request->integer('after_id'));

        // Tandai pesan Admin yang masuk sebagai terbaca (read_at)
        $conversation->markIncomingAsReadFor($user);

        $newMessages = $conversation->messages()
            ->with('sender')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->get();

        // Sekalian kirim ID pesan milik pelanggan yang sudah dibaca Admin agar indikator "Dibaca" live
        $readSentIds = $conversation->messages()
            ->where('sender_id', $user->id)
            ->whereNotNull('read_at')
            ->pluck('id')
            ->all();

        $lastId = $newMessages->last()?->id ?? $afterId;

        return response()->json([
            'conversation_id' => $conversation->id,
            'messages' => $newMessages->map(fn (Message $m) => $this->serializeMessage($m, $user))->values(),
            'last_id' => (int) $lastId,
            'read_sent_ids' => $readSentIds,
            'server_time_wib' => now('Asia/Jakarta')->format('H:i') . ' WIB',
        ]);
    }

    /**
     * Kirim pesan dari Pelanggan (mendukung AJAX JSON & form standar — AC-18, AC-40).
     */
    public function send(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isAdmin(), 403, 'Admin mengirim balasan melalui panel Inbox Admin.');

        $body = $this->validateMessageBody($request);

        $message = DB::transaction(function () use ($user, $body): Message {
            $conversation = Conversation::firstOrCreate(['user_id' => $user->id]);

            $msg = $conversation->messages()->create([
                'sender_id' => $user->id,
                'body' => $body,
            ]);

            // Pastikan percakapan naik ke urutan teratas Inbox Admin (BR-07 poin 5)
            $conversation->touch();

            return $msg->load('sender');
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->serializeMessage($message, $user),
                'last_id' => $message->id,
            ], 201);
        }

        return back()->with('success', 'Pesan terkirim.');
    }

    /**
     * Halaman Inbox Live Chat Admin (diurutkan aktivitas terbaru + unread count — BR-07 poin 5).
     */
    public function adminIndex(Request $request): View
    {
        $admin = $request->user();
        $conversations = $this->queryAdminInbox($admin);

        $selectedId = $request->integer('conversation_id');
        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        if ($activeConversation) {
            $activeConversation->markIncomingAsReadFor($admin);
            $activeConversation->load(['user', 'messages.sender']);
            $activeConversation->unread_count = 0;
        }

        return view('admin.chat', compact('conversations', 'activeConversation'));
    }

    /**
     * Polling daftar Inbox Admin secara live (urutan terbaru & unread count — AC-18, AC-39).
     */
    public function adminPollInbox(Request $request): JsonResponse
    {
        $admin = $request->user();
        $conversations = $this->queryAdminInbox($admin);

        return response()->json([
            'conversations' => $conversations->map(function (Conversation $conv): array {
                $latest = $conv->latestMessage;

                return [
                    'id' => $conv->id,
                    'customer_name' => (string) $conv->user->name,
                    'customer_email' => (string) $conv->user->email,
                    'last_message' => $latest ? (string) $latest->body : 'Belum ada pesan',
                    'last_message_at' => $latest
                        ? $latest->created_at->timezone('Asia/Jakarta')->format('d M, H:i') . ' WIB'
                        : $conv->updated_at->timezone('Asia/Jakarta')->format('d M, H:i') . ' WIB',
                    'unread_count' => (int) ($conv->unread_count ?? 0),
                    'url' => route('admin.chat.index', ['conversation_id' => $conv->id]),
                ];
            })->values(),
            'total_unread' => (int) $conversations->sum('unread_count'),
            'server_time_wib' => now('Asia/Jakarta')->format('H:i') . ' WIB',
        ]);
    }

    /**
     * Polling inkremental pesan baru untuk 1 percakapan aktif di Admin Panel (AC-18, AC-39).
     */
    public function adminPollMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $admin = $request->user();
        $afterId = max(0, $request->integer('after_id'));

        $conversation->markIncomingAsReadFor($admin);

        $newMessages = $conversation->messages()
            ->with('sender')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->get();

        $readSentIds = $conversation->messages()
            ->where('sender_id', $admin->id)
            ->whereNotNull('read_at')
            ->pluck('id')
            ->all();

        $lastId = $newMessages->last()?->id ?? $afterId;

        return response()->json([
            'conversation_id' => $conversation->id,
            'messages' => $newMessages->map(fn (Message $m) => $this->serializeMessage($m, $admin))->values(),
            'last_id' => (int) $lastId,
            'read_sent_ids' => $readSentIds,
            'server_time_wib' => now('Asia/Jakarta')->format('H:i') . ' WIB',
        ]);
    }

    /**
     * Kirim balasan dari Admin (mendukung AJAX JSON & form standar — AC-18, AC-40).
     */
    public function adminSend(Request $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $admin = $request->user();
        $body = $this->validateMessageBody($request);

        $message = DB::transaction(function () use ($conversation, $admin, $body): Message {
            $conversation->markIncomingAsReadFor($admin);

            $msg = $conversation->messages()->create([
                'sender_id' => $admin->id,
                'body' => $body,
            ]);
            $conversation->touch();

            return $msg->load('sender');
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->serializeMessage($message, $admin),
                'last_id' => $message->id,
            ], 201);
        }

        return redirect()->route('admin.chat.index', ['conversation_id' => $conversation->id])
            ->with('success', 'Balasan terkirim ke pelanggan.');
    }

    /**
     * Validasi isi pesan (AC-40): wajib non-kosong setelah trim, maksimal 2.000 karakter.
     */
    private function validateMessageBody(Request $request): string
    {
        $data = $request->validate([
            'body' => [
                'required',
                'string',
                'max:' . self::MAX_MESSAGE_LENGTH,
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (!is_string($value) || trim($value) === '') {
                        $fail('Isi pesan tidak boleh kosong atau hanya berisi spasi.');
                    }
                },
            ],
        ], [
            'body.required' => 'Isi pesan tidak boleh kosong.',
            'body.max' => 'Panjang pesan maksimal 2.000 karakter.',
        ]);

        return trim($data['body']);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Conversation>
     */
    private function queryAdminInbox(User $admin)
    {
        return Conversation::query()
            ->with(['user', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn ($query) => $query
                    ->where('sender_id', '!=', $admin->id)
                    ->whereNull('read_at'),
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMessage(Message $message, User $viewer): array
    {
        $isSenderAdmin = (bool) $message->sender?->isAdmin();
        $isMine = $message->sender_id === $viewer->id;

        if ($viewer->isAdmin()) {
            $senderLabel = $isSenderAdmin ? 'Admin' : (string) ($message->sender?->name ?? 'Pelanggan');
        } else {
            $senderLabel = $isMine ? 'Anda' : 'Admin alaiya.id';
        }

        return [
            'id' => $message->id,
            'sender_id' => $message->sender_id,
            'is_mine' => $isMine,
            'is_admin' => $isSenderAdmin,
            'sender_label' => $senderLabel,
            'body' => (string) $message->body,
            'time_wib' => $message->created_at->timezone('Asia/Jakarta')->format('H:i') . ' WIB',
            'date_wib' => $message->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
            'is_read' => $message->read_at !== null,
        ];
    }
}
