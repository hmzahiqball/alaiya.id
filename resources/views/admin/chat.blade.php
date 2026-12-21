@extends('layouts.admin')

@section('title', 'Inbox Live Chat — Admin alaiya.id')

@section('content')
    @php
        $activeId = $activeConversation?->id ?? 0;
        $lastMessageId = (int) ($activeConversation?->messages?->last()?->id ?? 0);
        $totalUnread = (int) $conversations->sum('unread_count');
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 border-b border-zinc-200 pb-4">
            <div>
                <h1 class="font-display font-bold text-2xl sm:text-3xl text-zinc-900">Inbox Live Chat Pelanggan</h1>
                <p class="text-sm text-zinc-600 mt-1">
                    Pantau pesan masuk secara real-time tanpa refresh halaman dan balas langsung pelanggan (FR-08).
                </p>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full border border-zinc-200 bg-white text-xs font-semibold text-zinc-700 self-start sm:self-auto">
                <span id="admin-live-dot" class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span id="admin-live-status">Live Polling Aktif</span>
                <span id="admin-total-unread"
                      class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold {{ $totalUnread > 0 ? 'bg-rose-100 text-rose-800' : 'bg-zinc-100 text-zinc-600' }}">
                    {{ $totalUnread }} belum dibaca
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Sidebar Daftar Percakapan (Inbox Live) --}}
            <div class="lg:col-span-4 bg-white rounded-2xl border border-zinc-200 p-4 space-y-3">
                <div class="flex items-center justify-between px-1">
                    <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500">
                        Percakapan (<span id="admin-conv-count">{{ $conversations->count() }}</span>)
                    </div>
                    <span class="text-[11px] text-zinc-400">Terbaru di atas</span>
                </div>

                <input id="admin-inbox-search"
                       type="search"
                       placeholder="Cari nama atau email pelanggan..."
                       class="w-full px-3 py-2 rounded-lg border border-zinc-200 bg-zinc-50 text-xs focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">

                <div id="admin-inbox-list"
                     data-inbox-url="{{ route('admin.chat.inbox') }}"
                     data-active-id="{{ $activeId }}"
                     class="space-y-1.5 max-h-[460px] overflow-y-auto">
                    @forelse($conversations as $conv)
                        @php
                            $isActive = $activeConversation && $activeConversation->id === $conv->id;
                            $unread = (int) ($conv->unread_count ?? 0);
                            $latestMsg = $conv->latestMessage;
                        @endphp
                        <a href="{{ route('admin.chat.index', ['conversation_id' => $conv->id]) }}"
                           data-conv-id="{{ $conv->id }}"
                           data-search-text="{{ strtolower($conv->user->name . ' ' . $conv->user->email) }}"
                           class="block p-3 rounded-xl border transition {{ $isActive ? 'bg-brand-soft border-brand/20 text-brand' : 'border-transparent hover:bg-zinc-50 text-zinc-800' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-sm truncate">{{ $conv->user->name }}</span>
                                @if($unread > 0)
                                    <span class="px-2 py-0.5 rounded-full bg-brand text-white text-[10px] font-bold tabular-nums flex-shrink-0">
                                        {{ $unread }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-zinc-500 truncate mt-0.5">
                                {{ $latestMsg?->body ?? 'Belum ada pesan' }}
                            </div>
                            <div class="text-[10px] text-zinc-400 mt-1">
                                {{ ($latestMsg?->created_at ?? $conv->updated_at)->timezone('Asia/Jakarta')->format('d M, H:i') }} WIB
                            </div>
                        </a>
                    @empty
                        <div class="text-xs text-zinc-500 p-4 text-center">Belum ada percakapan pelanggan.</div>
                    @endforelse
                </div>
            </div>

            {{-- Panel Percakapan Aktif --}}
            <div class="lg:col-span-8 bg-white rounded-2xl border border-zinc-200 overflow-hidden">
                @if($activeConversation)
                    <div class="px-6 py-4 border-b border-zinc-200 flex items-center justify-between gap-3">
                        <div>
                            <div class="font-display font-bold text-base text-zinc-900">
                                {{ $activeConversation->user->name }}
                            </div>
                            <div class="text-xs text-zinc-500">
                                {{ $activeConversation->user->email }}
                                @if($activeConversation->user->phone)
                                    • {{ $activeConversation->user->phone }}
                                @endif
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-md bg-zinc-100 text-zinc-700 text-xs font-medium">
                            ID Ruang #{{ $activeConversation->id }}
                        </span>
                    </div>

                    <div id="admin-chat-messages"
                         data-poll-url="{{ route('admin.chat.messages', $activeConversation) }}"
                         data-send-url="{{ route('admin.chat.send', $activeConversation) }}"
                         data-last-id="{{ $lastMessageId }}"
                         class="p-6 bg-zinc-50 space-y-3 min-h-[340px] max-h-[440px] overflow-y-auto">
                        @forelse($activeConversation->messages as $msg)
                            @php $isAdmin = $msg->sender->isAdmin(); @endphp
                            <div class="flex {{ $isAdmin ? 'justify-end' : 'justify-start' }}" data-message-id="{{ $msg->id }}">
                                <div class="max-w-md rounded-2xl px-4 py-2.5 text-sm {{ $isAdmin ? 'bg-brand text-white' : 'bg-white border border-zinc-200 text-zinc-900' }}">
                                    <div class="flex items-center justify-between gap-3 text-[11px] font-semibold mb-0.5 {{ $isAdmin ? 'text-slate-200' : 'text-brand' }}">
                                        <span>{{ $isAdmin ? 'Admin' : $activeConversation->user->name }} • {{ $msg->created_at->timezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                                        @if($isAdmin)
                                            <span class="chat-read-indicator text-[10px] font-medium {{ $msg->read_at ? 'text-emerald-300' : 'text-slate-300' }}">
                                                {{ $msg->read_at ? 'Dibaca' : 'Terkirim' }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="leading-relaxed whitespace-pre-wrap break-words">{{ $msg->body }}</p>
                                </div>
                            </div>
                        @empty
                            <div id="admin-chat-empty" class="text-center text-xs text-zinc-500 py-10">
                                Belum ada pesan dalam percakapan ini.
                            </div>
                        @endforelse
                    </div>

                    <div id="admin-chat-error" class="hidden px-6 py-2.5 bg-rose-50 border-t border-rose-200 text-xs font-medium text-rose-800"></div>

                    <form id="admin-chat-form" method="POST" action="{{ route('admin.chat.send', $activeConversation) }}"
                          class="p-4 border-t border-zinc-200 space-y-2">
                        @csrf
                        <div class="flex gap-3">
                            <input id="admin-chat-input"
                                   name="body"
                                   type="text"
                                   required
                                   maxlength="2000"
                                   autocomplete="off"
                                   placeholder="Tulis balasan untuk pelanggan (maks. 2.000 karakter)..."
                                   class="flex-1 px-4 py-2.5 rounded-lg border border-zinc-300 bg-zinc-50 text-sm focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand">
                            <button id="admin-chat-submit"
                                    type="submit"
                                    class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brand-dark disabled:opacity-60 disabled:cursor-not-allowed text-white text-sm font-semibold transition">
                                Kirim Balasan
                            </button>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-zinc-500 px-1">
                            <span>Balasan langsung muncul di layar pelanggan tanpa reload.</span>
                            <span id="admin-char-count" class="tabular-nums">0 / 2.000</span>
                        </div>
                    </form>
                @else
                    <div class="p-12 text-center text-sm text-zinc-500">
                        Pilih percakapan di sebelah kiri untuk mulai membalas pesan pelanggan.
                    </div>
                @endif
            </div>
        </div>
    </div>

    <script>
        (function () {
            const csrfToken = @json(csrf_token());
            const inboxList = document.getElementById('admin-inbox-list');
            const searchInput = document.getElementById('admin-inbox-search');
            const convCountEl = document.getElementById('admin-conv-count');
            const totalUnreadEl = document.getElementById('admin-total-unread');
            const liveDot = document.getElementById('admin-live-dot');
            const liveStatus = document.getElementById('admin-live-status');

            const msgContainer = document.getElementById('admin-chat-messages');
            const form = document.getElementById('admin-chat-form');
            const input = document.getElementById('admin-chat-input');
            const submitBtn = document.getElementById('admin-chat-submit');
            const errorBox = document.getElementById('admin-chat-error');
            const charCount = document.getElementById('admin-char-count');

            const activeConvId = parseInt(inboxList?.dataset.activeId || '0', 10) || 0;
            const inboxUrl = inboxList?.dataset.inboxUrl || '';
            const pollMsgUrl = msgContainer?.dataset.pollUrl || '';
            const sendUrl = msgContainer?.dataset.sendUrl || '';

            let lastId = parseInt(msgContainer?.dataset.lastId || '0', 10) || 0;
            let isPolling = false;
            const renderedIds = new Set();

            if (msgContainer) {
                msgContainer.querySelectorAll('[data-message-id]').forEach((el) => {
                    const id = parseInt(el.dataset.messageId || '0', 10);
                    if (id > 0) {
                        renderedIds.add(id);
                        if (id > lastId) lastId = id;
                    }
                });
                msgContainer.scrollTop = msgContainer.scrollHeight;
            }

            function scrollToBottom(force = false) {
                if (!msgContainer) return;
                const dist = msgContainer.scrollHeight - msgContainer.scrollTop - msgContainer.clientHeight;
                if (force || dist < 120) {
                    msgContainer.scrollTop = msgContainer.scrollHeight;
                }
            }

            function showError(msg) {
                if (!errorBox) return;
                if (!msg) {
                    errorBox.classList.add('hidden');
                    errorBox.textContent = '';
                    return;
                }
                errorBox.textContent = msg;
                errorBox.classList.remove('hidden');
            }

            // Anti-XSS (AC-40): Selalu bangun elemen DOM via textContent
            function buildBubble(msg) {
                const wrapper = document.createElement('div');
                wrapper.className = 'flex ' + (msg.is_admin ? 'justify-end' : 'justify-start');
                wrapper.dataset.messageId = String(msg.id);

                const card = document.createElement('div');
                card.className = 'max-w-md rounded-2xl px-4 py-2.5 text-sm ' + (
                    msg.is_admin
                        ? 'bg-brand text-white'
                        : 'bg-white border border-zinc-200 text-zinc-900'
                );

                const meta = document.createElement('div');
                meta.className = 'flex items-center justify-between gap-3 text-[11px] font-semibold mb-0.5 ' + (
                    msg.is_admin ? 'text-slate-200' : 'text-brand'
                );

                const senderSpan = document.createElement('span');
                senderSpan.textContent = `${msg.sender_label} • ${msg.time_wib}`;
                meta.appendChild(senderSpan);

                if (msg.is_admin) {
                    const readSpan = document.createElement('span');
                    readSpan.className = 'chat-read-indicator text-[10px] font-medium ' + (
                        msg.is_read ? 'text-emerald-300' : 'text-slate-300'
                    );
                    readSpan.textContent = msg.is_read ? 'Dibaca' : 'Terkirim';
                    meta.appendChild(readSpan);
                }

                const bodyP = document.createElement('p');
                bodyP.className = 'leading-relaxed whitespace-pre-wrap break-words';
                bodyP.textContent = msg.body;

                card.appendChild(meta);
                card.appendChild(bodyP);
                wrapper.appendChild(card);

                return wrapper;
            }

            function appendMessage(msg, forceScroll = false) {
                if (!msgContainer || !msg || !msg.id || renderedIds.has(msg.id)) return;
                renderedIds.add(msg.id);
                if (msg.id > lastId) lastId = msg.id;

                const emptyEl = document.getElementById('admin-chat-empty');
                if (emptyEl) emptyEl.remove();

                msgContainer.appendChild(buildBubble(msg));
                scrollToBottom(forceScroll);
            }

            function updateReadIndicators(readIds) {
                if (!msgContainer || !Array.isArray(readIds)) return;
                readIds.forEach((id) => {
                    const el = msgContainer.querySelector(`[data-message-id="${id}"] .chat-read-indicator`);
                    if (el && el.textContent !== 'Dibaca') {
                        el.textContent = 'Dibaca';
                        el.className = 'chat-read-indicator text-[10px] font-medium text-emerald-300';
                    }
                });
            }

            function renderInbox(conversations, totalUnread) {
                if (!inboxList || !Array.isArray(conversations)) return;

                if (convCountEl) convCountEl.textContent = String(conversations.length);
                if (totalUnreadEl) {
                    totalUnreadEl.textContent = `${totalUnread} belum dibaca`;
                    totalUnreadEl.className = 'ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold ' + (
                        totalUnread > 0 ? 'bg-rose-100 text-rose-800' : 'bg-zinc-100 text-zinc-600'
                    );
                }

                const keyword = (searchInput?.value || '').trim().toLowerCase();
                inboxList.replaceChildren();

                const filtered = conversations.filter((c) => {
                    if (!keyword) return true;
                    return `${c.customer_name} ${c.customer_email}`.toLowerCase().includes(keyword);
                });

                if (filtered.length === 0) {
                    const emptyDiv = document.createElement('div');
                    emptyDiv.className = 'text-xs text-zinc-500 p-4 text-center';
                    emptyDiv.textContent = keyword ? 'Pelanggan tidak ditemukan.' : 'Belum ada percakapan pelanggan.';
                    inboxList.appendChild(emptyDiv);
                    return;
                }

                filtered.forEach((conv) => {
                    const isActive = conv.id === activeConvId;
                    const a = document.createElement('a');
                    a.href = conv.url;
                    a.dataset.convId = String(conv.id);
                    a.dataset.searchText = `${conv.customer_name} ${conv.customer_email}`.toLowerCase();
                    a.className = 'block p-3 rounded-xl border transition ' + (
                        isActive
                            ? 'bg-brand-soft border-brand/20 text-brand'
                            : 'border-transparent hover:bg-zinc-50 text-zinc-800'
                    );

                    const topRow = document.createElement('div');
                    topRow.className = 'flex items-center justify-between gap-2';

                    const nameEl = document.createElement('span');
                    nameEl.className = 'font-semibold text-sm truncate';
                    nameEl.textContent = conv.customer_name;
                    topRow.appendChild(nameEl);

                    if (conv.unread_count > 0) {
                        const badge = document.createElement('span');
                        badge.className = 'px-2 py-0.5 rounded-full bg-brand text-white text-[10px] font-bold tabular-nums flex-shrink-0';
                        badge.textContent = String(conv.unread_count);
                        topRow.appendChild(badge);
                    }

                    const previewEl = document.createElement('div');
                    previewEl.className = 'text-xs text-zinc-500 truncate mt-0.5';
                    previewEl.textContent = conv.last_message;

                    const timeEl = document.createElement('div');
                    timeEl.className = 'text-[10px] text-zinc-400 mt-1';
                    timeEl.textContent = conv.last_message_at;

                    a.appendChild(topRow);
                    a.appendChild(previewEl);
                    a.appendChild(timeEl);
                    inboxList.appendChild(a);
                });
            }

            async function pollAll() {
                if (isPolling || document.hidden) return;
                isPolling = true;
                try {
                    if (pollMsgUrl) {
                        const msgRes = await fetch(`${pollMsgUrl}?after_id=${encodeURIComponent(lastId)}`, {
                            headers: { 'Accept': 'application/json' },
                        });
                        if (msgRes.ok) {
                            const msgData = await msgRes.json();
                            if (Array.isArray(msgData.messages)) {
                                msgData.messages.forEach((m) => appendMessage(m, false));
                            }
                            if (typeof msgData.last_id === 'number' && msgData.last_id > lastId) {
                                lastId = msgData.last_id;
                            }
                            updateReadIndicators(msgData.read_sent_ids);
                        }
                    }

                    if (inboxUrl) {
                        const inboxRes = await fetch(inboxUrl, {
                            headers: { 'Accept': 'application/json' },
                        });
                        if (inboxRes.ok) {
                            const inboxData = await inboxRes.json();
                            renderInbox(inboxData.conversations, inboxData.total_unread || 0);
                        }
                    }

                    if (liveDot) liveDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
                    if (liveStatus) liveStatus.textContent = 'Live Polling Aktif';
                } catch (err) {
                    if (liveDot) liveDot.className = 'w-2 h-2 rounded-full bg-amber-400';
                    if (liveStatus) liveStatus.textContent = 'Menyambung ulang...';
                } finally {
                    isPolling = false;
                }
            }

            searchInput?.addEventListener('input', () => {
                const keyword = searchInput.value.trim().toLowerCase();
                inboxList?.querySelectorAll('a[data-conv-id]').forEach((item) => {
                    const hay = item.dataset.searchText || '';
                    item.classList.toggle('hidden', keyword !== '' && !hay.includes(keyword));
                });
            });

            input?.addEventListener('input', () => {
                if (charCount) {
                    charCount.textContent = `${input.value.length.toLocaleString('id-ID')} / 2.000`;
                }
            });

            form?.addEventListener('submit', async (e) => {
                e.preventDefault();
                showError('');

                const rawText = input.value;
                if (rawText.trim() === '') {
                    showError('Isi balasan tidak boleh kosong atau hanya berisi spasi.');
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
                        const firstErr = data.errors?.body?.[0] || data.message || 'Balasan gagal dikirim.';
                        showError(firstErr);
                        return;
                    }

                    appendMessage(data.message, true);
                    input.value = '';
                    if (charCount) charCount.textContent = '0 / 2.000';
                    input.focus();
                    pollAll();
                } catch (err) {
                    showError('Koneksi terputus saat mengirim balasan. Silakan coba lagi.');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                }
            });

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) pollAll();
            });

            setInterval(pollAll, 3000);
        })();
    </script>
@endsection
