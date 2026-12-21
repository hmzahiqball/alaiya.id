@extends('layouts.app')

@section('title', 'Live Chat Bantuan — alaiya.id')

@section('content')
    @php
        $lastId = (int) ($conversation->messages->last()?->id ?? 0);
    @endphp

    <section class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="bg-white rounded-2xl border border-zinc-200 overflow-hidden shadow-sm">
            {{-- Header --}}
            <div class="bg-brand px-6 py-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="font-display font-bold text-lg text-white">Live Chat Bantuan alaiya.id</h1>
                    <p class="text-xs text-slate-200 mt-0.5">
                        Terhubung langsung dengan Admin • Riwayat pesan tersimpan otomatis (FR-08)
                    </p>
                </div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-white text-xs font-semibold self-start sm:self-auto">
                    <span id="chat-live-dot" class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span id="chat-live-status">Live • Sinkron otomatis</span>
                </div>
            </div>

            {{-- Message List --}}
            <div id="chat-messages"
                 data-poll-url="{{ route('chat.messages') }}"
                 data-send-url="{{ route('chat.send') }}"
                 data-last-id="{{ $lastId }}"
                 class="p-6 bg-zinc-50 space-y-4 min-h-[360px] max-h-[480px] overflow-y-auto">
                @forelse($conversation->messages as $msg)
                    @php $isMe = $msg->sender_id === auth()->id(); @endphp
                    <div class="flex {{ $isMe ? 'justify-end' : 'justify-start' }}" data-message-id="{{ $msg->id }}">
                        <div class="max-w-md rounded-2xl px-4 py-3 text-sm {{ $isMe ? 'bg-brand text-white' : 'bg-white border border-zinc-200 text-zinc-900' }}">
                            <div class="flex items-center justify-between gap-3 text-[11px] font-semibold mb-1 {{ $isMe ? 'text-slate-200' : 'text-brand' }}">
                                <span>{{ $isMe ? 'Anda' : 'Admin alaiya.id' }} • {{ $msg->created_at->timezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                                @if($isMe)
                                    <span class="chat-read-indicator text-[10px] font-medium {{ $msg->read_at ? 'text-emerald-300' : 'text-slate-300' }}">
                                        {{ $msg->read_at ? 'Dibaca' : 'Terkirim' }}
                                    </span>
                                @endif
                            </div>
                            <p class="leading-relaxed whitespace-pre-wrap break-words">{{ $msg->body }}</p>
                        </div>
                    </div>
                @empty
                    <div id="chat-empty-state" class="text-center text-sm text-zinc-500 py-12">
                        Belum ada pesan. Silakan kirim pertanyaan mengenai bahan, ukuran, atau pesanan PO Anda.
                    </div>
                @endforelse
            </div>

            {{-- Inline Error Banner --}}
            <div id="chat-error" class="hidden px-6 py-2.5 bg-rose-50 border-t border-rose-200 text-xs font-medium text-rose-800"></div>

            {{-- Input Form --}}
            <form id="chat-form" method="POST" action="{{ route('chat.send') }}" class="p-4 bg-white border-t border-zinc-200 space-y-2">
                @csrf
                <div class="flex gap-3">
                    <input id="chat-input"
                           name="body"
                           type="text"
                           required
                           maxlength="2000"
                           autocomplete="off"
                           placeholder="Tulis pesan untuk Admin (maks. 2.000 karakter)..."
                           class="flex-1 px-4 py-2.5 rounded-lg border border-zinc-300 bg-zinc-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                    <button id="chat-submit"
                            type="submit"
                            class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brand-dark disabled:opacity-60 disabled:cursor-not-allowed text-white text-sm font-semibold transition">
                        Kirim Pesan
                    </button>
                </div>
                <div class="flex items-center justify-between text-[11px] text-zinc-500 px-1">
                    <span>Pesan baru muncul otomatis tanpa refresh halaman.</span>
                    <span id="chat-char-count" class="tabular-nums">0 / 2.000</span>
                </div>
            </form>
        </div>
    </section>

    <script>
        (function () {
            const container = document.getElementById('chat-messages');
            const form = document.getElementById('chat-form');
            const input = document.getElementById('chat-input');
            const submitBtn = document.getElementById('chat-submit');
            const errorBox = document.getElementById('chat-error');
            const charCount = document.getElementById('chat-char-count');
            const liveDot = document.getElementById('chat-live-dot');
            const liveStatus = document.getElementById('chat-live-status');
            const csrfToken = @json(csrf_token());

            if (!container || !form || !input) return;

            const pollUrl = container.dataset.pollUrl;
            const sendUrl = container.dataset.sendUrl;
            let lastId = parseInt(container.dataset.lastId || '0', 10) || 0;
            let isPolling = false;
            const renderedIds = new Set();

            container.querySelectorAll('[data-message-id]').forEach((el) => {
                const id = parseInt(el.dataset.messageId || '0', 10);
                if (id > 0) {
                    renderedIds.add(id);
                    if (id > lastId) lastId = id;
                }
            });

            function scrollToBottom(force = false) {
                const distanceFromBottom = container.scrollHeight - container.scrollTop - container.clientHeight;
                if (force || distanceFromBottom < 120) {
                    container.scrollTop = container.scrollHeight;
                }
            }
            scrollToBottom(true);

            function showError(msg) {
                if (!msg) {
                    errorBox.classList.add('hidden');
                    errorBox.textContent = '';
                    return;
                }
                errorBox.textContent = msg;
                errorBox.classList.remove('hidden');
            }

            function buildMessageBubble(msg) {
                const wrapper = document.createElement('div');
                wrapper.className = 'flex ' + (msg.is_mine ? 'justify-end' : 'justify-start');
                wrapper.dataset.messageId = String(msg.id);

                const card = document.createElement('div');
                card.className = 'max-w-md rounded-2xl px-4 py-3 text-sm ' + (
                    msg.is_mine
                        ? 'bg-brand text-white'
                        : 'bg-white border border-zinc-200 text-zinc-900'
                );

                const meta = document.createElement('div');
                meta.className = 'flex items-center justify-between gap-3 text-[11px] font-semibold mb-1 ' + (
                    msg.is_mine ? 'text-slate-200' : 'text-brand'
                );

                const senderSpan = document.createElement('span');
                senderSpan.textContent = `${msg.sender_label} • ${msg.time_wib}`;
                meta.appendChild(senderSpan);

                if (msg.is_mine) {
                    const readSpan = document.createElement('span');
                    readSpan.className = 'chat-read-indicator text-[10px] font-medium ' + (
                        msg.is_read ? 'text-emerald-300' : 'text-slate-300'
                    );
                    readSpan.textContent = msg.is_read ? 'Dibaca' : 'Terkirim';
                    meta.appendChild(readSpan);
                }

                // Anti-XSS (AC-40): Wajib textContent, tidak pernah innerHTML
                const bodyP = document.createElement('p');
                bodyP.className = 'leading-relaxed whitespace-pre-wrap break-words';
                bodyP.textContent = msg.body;

                card.appendChild(meta);
                card.appendChild(bodyP);
                wrapper.appendChild(card);

                return wrapper;
            }

            function appendMessage(msg, forceScroll = false) {
                if (!msg || !msg.id || renderedIds.has(msg.id)) return;
                renderedIds.add(msg.id);
                if (msg.id > lastId) lastId = msg.id;

                const emptyEl = document.getElementById('chat-empty-state');
                if (emptyEl) emptyEl.remove();

                container.appendChild(buildMessageBubble(msg));
                scrollToBottom(forceScroll);
            }

            function updateReadIndicators(readIds) {
                if (!Array.isArray(readIds)) return;
                readIds.forEach((id) => {
                    const el = container.querySelector(`[data-message-id="${id}"] .chat-read-indicator`);
                    if (el && el.textContent !== 'Dibaca') {
                        el.textContent = 'Dibaca';
                        el.className = 'chat-read-indicator text-[10px] font-medium text-emerald-300';
                    }
                });
            }

            async function pollMessages() {
                if (isPolling || document.hidden) return;
                isPolling = true;
                try {
                    const res = await fetch(`${pollUrl}?after_id=${encodeURIComponent(lastId)}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!res.ok) throw new Error('Polling gagal');
                    const data = await res.json();

                    if (Array.isArray(data.messages)) {
                        data.messages.forEach((m) => appendMessage(m, false));
                    }
                    if (typeof data.last_id === 'number' && data.last_id > lastId) {
                        lastId = data.last_id;
                    }
                    updateReadIndicators(data.read_sent_ids);

                    liveDot.className = 'w-2 h-2 rounded-full bg-emerald-400';
                    liveStatus.textContent = 'Live • Sinkron otomatis';
                } catch (err) {
                    liveDot.className = 'w-2 h-2 rounded-full bg-amber-400';
                    liveStatus.textContent = 'Menyambung ulang...';
                } finally {
                    isPolling = false;
                }
            }

            input.addEventListener('input', () => {
                charCount.textContent = `${input.value.length.toLocaleString('id-ID')} / 2.000`;
            });

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                showError('');

                const rawText = input.value;
                if (rawText.trim() === '') {
                    showError('Isi pesan tidak boleh kosong atau hanya berisi spasi.');
                    return;
                }
                if (rawText.length > 2000) {
                    showError('Panjang pesan maksimal 2.000 karakter.');
                    return;
                }

                submitBtn.disabled = true;
                const origLabel = submitBtn.textContent;
                submitBtn.textContent = 'Mengirim...';

                try {
                    const res = await fetch(sendUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ body: rawText }),
                    });
                    const data = await res.json();

                    if (!res.ok) {
                        const firstErr = data.errors?.body?.[0] || data.message || 'Pesan gagal dikirim.';
                        showError(firstErr);
                        return;
                    }

                    appendMessage(data.message, true);
                    input.value = '';
                    charCount.textContent = '0 / 2.000';
                    input.focus();
                } catch (err) {
                    showError('Koneksi terputus saat mengirim pesan. Silakan coba lagi.');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                }
            });

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) pollMessages();
            });

            setInterval(pollMessages, 3000);
        })();
    </script>
@endsection
