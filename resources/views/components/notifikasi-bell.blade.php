<div x-data="{
    open: false,
    unreadCount: 0,
    notifications: [],
    toasts: [],
    loading: false,
    filter: 'all',
    ver: null,
    initialized: false,
    seenIds: {},
    timer: null,
    channel: null,
    soundEnabled: localStorage.getItem('sibimbel_notif_sound') !== 'off',
    desktopPermission: (typeof Notification !== 'undefined') ? Notification.permission : 'unsupported',
    bellRing: false,

    init() {
        this.pulse(true);

        // Polling ringan berbasis Redis version (O(1) tanpa query DB saat tidak ada perubahan)
        this.timer = setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.pulse(false);
            }
        }, 3500);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.pulse(false);
            }
        });

        // Sinkronisasi antar-tab browser secara instan
        if (typeof BroadcastChannel !== 'undefined') {
            try {
                this.channel = new BroadcastChannel('sibimbel-rt-notif-{{ auth()->id() }}');
                this.channel.onmessage = (ev) => {
                    const msg = ev.data || {};
                    if (msg.type === 'sync') {
                        this.ver = msg.ver;
                        this.unreadCount = msg.unread_count ?? this.unreadCount;
                        if (Array.isArray(msg.notifications)) {
                            this.notifications = msg.notifications;
                            msg.notifications.forEach(n => { this.seenIds[n.id] = true; });
                        }
                    } else if (msg.type === 'mark_all_read') {
                        this.unreadCount = 0;
                        this.notifications = this.notifications.map(n => ({ ...n, is_read: true }));
                    }
                };
            } catch (e) {}
        }
    },

    get filteredNotifications() {
        if (this.filter === 'unread') {
            return this.notifications.filter(n => !n.is_read);
        }
        return this.notifications;
    },

    pulse(isInitial = false) {
        const baseUrl = '{{ route('notifikasi.lms.pulse', [], false) }}';
        const url = (!isInitial && this.ver !== null) ? `${baseUrl}?ver=${encodeURIComponent(this.ver)}` : baseUrl;

        fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            cache: 'no-store'
        })
        .then(res => {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(data => {
            if (typeof data.ver !== 'undefined' && data.ver !== null) {
                this.ver = data.ver;
            }
            if (!data.changed && !isInitial) {
                return;
            }

            const list = Array.isArray(data.notifications) ? data.notifications : [];
            const newItems = [];

            if (this.initialized) {
                list.forEach(item => {
                    if (!this.seenIds[item.id] && !item.is_read) {
                        newItems.push(item);
                    }
                });
            }

            list.forEach(item => { this.seenIds[item.id] = true; });
            this.notifications = list;
            this.unreadCount = data.unread_count ?? 0;
            this.initialized = true;

            if (newItems.length > 0) {
                this.triggerBellAnimation();
                this.playChime();
                newItems.slice(0, 3).reverse().forEach(item => {
                    this.pushToast(item);
                    this.showDesktopNotif(item);
                });
            }

            if (this.channel) {
                try {
                    this.channel.postMessage({
                        type: 'sync',
                        ver: this.ver,
                        unread_count: this.unreadCount,
                        notifications: this.notifications
                    });
                } catch (e) {}
            }
        })
        .catch(() => {});
    },

    toggleOpen() {
        this.open = !this.open;
        if (this.open) {
            this.fetchRecent();
        }
    },

    fetchRecent() {
        this.loading = true;
        fetch('{{ route('notifikasi.lms.recent', [], false) }}', {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            cache: 'no-store'
        })
        .then(res => {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(data => {
            const list = Array.isArray(data.notifications) ? data.notifications : [];
            list.forEach(item => { this.seenIds[item.id] = true; });
            this.notifications = list;
            this.unreadCount = data.unread_count ?? 0;
            if (typeof data.ver !== 'undefined' && data.ver !== null) {
                this.ver = data.ver;
            }
            this.initialized = true;
        })
        .catch(err => {
            console.error('Gagal mengambil daftar notifikasi:', err);
        })
        .finally(() => {
            this.loading = false;
        });
    },

    markAllRead() {
        fetch('{{ route('notifikasi.lms.tandai_semua', [], false) }}', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
        .then(res => {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(data => {
            if (data.success) {
                this.unreadCount = 0;
                this.notifications = this.notifications.map(n => ({ ...n, is_read: true }));
                if (this.channel) {
                    try { this.channel.postMessage({ type: 'mark_all_read' }); } catch (e) {}
                }
            }
        })
        .catch(err => {
            console.error('Gagal menandai notifikasi telah dibaca:', err);
        });
    },

    toggleSound() {
        this.soundEnabled = !this.soundEnabled;
        localStorage.setItem('sibimbel_notif_sound', this.soundEnabled ? 'on' : 'off');
        if (this.soundEnabled) {
            this.playChime();
        }
    },

    requestDesktopPermission() {
        if (typeof Notification === 'undefined') return;
        Notification.requestPermission().then(perm => {
            this.desktopPermission = perm;
        }).catch(() => {});
    },

    triggerBellAnimation() {
        this.bellRing = true;
        setTimeout(() => { this.bellRing = false; }, 1200);
    },

    pushToast(item) {
        const toastId = item.id + '_' + Date.now();
        this.toasts.unshift({ ...item, _toastId: toastId });
        if (this.toasts.length > 3) {
            this.toasts = this.toasts.slice(0, 3);
        }
        setTimeout(() => {
            this.dismissToast(toastId);
        }, 7000);
    },

    dismissToast(toastId) {
        this.toasts = this.toasts.filter(t => t._toastId !== toastId);
    },

    showDesktopNotif(item) {
        if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
        try {
            const n = new Notification(item.title || 'Notifikasi Baru', {
                body: item.message || '',
                tag: item.id
            });
            n.onclick = () => {
                window.focus();
                if (item.url) window.location.href = item.url;
                n.close();
            };
        } catch (e) {}
    },

    playChime() {
        if (!this.soundEnabled) return;
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const now = ctx.currentTime;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(660, now);
            osc.frequency.exponentialRampToValueAtTime(880, now + 0.12);
            gain.gain.setValueAtTime(0.001, now);
            gain.gain.exponentialRampToValueAtTime(0.12, now + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.28);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now);
            osc.stop(now + 0.3);
        } catch (e) {}
    },

    accentBadgeClass(accent) {
        const map = {
            emerald: 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400',
            amber:   'bg-amber-100 dark:bg-amber-900/50 text-amber-600 dark:text-amber-400',
            rose:    'bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-400',
            sky:     'bg-sky-100 dark:bg-sky-900/50 text-sky-600 dark:text-sky-400',
            violet:  'bg-violet-100 dark:bg-violet-900/50 text-violet-600 dark:text-violet-400',
            teal:    'bg-teal-100 dark:bg-teal-900/50 text-teal-600 dark:text-teal-400',
            indigo:  'bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400'
        };
        return map[accent] || map.indigo;
    },

    categoryLabel(cat) {
        const map = {
            akademik:    'Akademik',
            pembayaran:  'Pembayaran',
            absensi:     'Absensi',
            ujian:       'Ujian CBT',
            pengumuman:  'Pengumuman',
            jadwal:      'Jadwal',
            pendaftaran: 'Pendaftaran'
        };
        return map[cat] || 'Sistem';
    }
}"
class="relative shrink-0"
@click.outside="open = false"
@keydown.escape.window="open = false">

    <!-- Tombol Lonceng Notifikasi Realtime -->
    <button type="button"
            @click="toggleOpen()"
            class="relative inline-flex items-center justify-center p-2.5 rounded-2xl text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-100 hover:bg-slate-100 dark:hover:bg-zinc-800 transition-all duration-200 focus:outline-none cursor-pointer"
            :class="{ 'animate-bounce': bellRing }"
            :aria-expanded="open"
            aria-label="Notifikasi Realtime"
            title="Notifikasi Realtime">

        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                  d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
        </svg>

        <!-- Badge Counter Unread -->
        <template x-if="unreadCount > 0">
            <span class="absolute top-1.5 right-1.5 flex h-4 min-w-4 items-center justify-center pointer-events-none">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                <span class="relative inline-flex items-center justify-center h-4 min-w-4 px-1 rounded-full bg-rose-600 text-[10px] font-black text-white shadow-xs"
                      x-text="unreadCount > 99 ? '99+' : unreadCount"></span>
            </span>
        </template>
    </button>

    <!-- Popover Dropdown Notifikasi -->
    <div x-show="open"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95 translate-y-1"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 scale-95 translate-y-1"
         class="absolute right-0 mt-3 w-[calc(100vw-2rem)] sm:w-96 max-w-sm rounded-3xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-2xl shadow-slate-300/40 dark:shadow-zinc-950/80 overflow-hidden z-50 focus:outline-none"
         x-cloak>

        <!-- Header Panel -->
        <div class="px-5 pt-4 pb-3 border-b border-slate-100 dark:border-zinc-800 bg-slate-50/70 dark:bg-zinc-900/80">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div class="flex items-center gap-2 min-w-0">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white truncate">Pusat Notifikasi</h3>
                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[9px] font-bold rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-900/40" title="Terhubung Realtime">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Live
                    </span>
                    <template x-if="unreadCount > 0">
                        <span class="px-2 py-0.5 text-[10px] font-black rounded-full bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400 border border-rose-200/50 dark:border-rose-900/40"
                              x-text="unreadCount + ' baru'"></span>
                    </template>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <!-- Toggle Suara -->
                    <button type="button"
                            @click="toggleSound()"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-zinc-200 hover:bg-slate-200/60 dark:hover:bg-zinc-800 transition-colors cursor-pointer"
                            :title="soundEnabled ? 'Matikan suara notifikasi' : 'Aktifkan suara notifikasi'">
                        <template x-if="soundEnabled">
                            <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/></svg>
                        </template>
                        <template x-if="!soundEnabled">
                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15zm11.414-6l4 4m0-4l-4 4"/></svg>
                        </template>
                    </button>

                    <!-- Aktifkan Notifikasi Desktop (jika belum granted) -->
                    <template x-if="desktopPermission === 'default'">
                        <button type="button"
                                @click="requestDesktopPermission()"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 hover:bg-slate-200/60 dark:hover:bg-zinc-800 transition-colors cursor-pointer"
                                title="Aktifkan notifikasi browser desktop">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        </button>
                    </template>

                    <template x-if="unreadCount > 0">
                        <button type="button"
                                @click="markAllRead()"
                                class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors cursor-pointer shrink-0 inline-flex items-center gap-1 hover:underline">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Dibaca
                        </button>
                    </template>
                </div>
            </div>

            <!-- Quick Filter Tabs -->
            <div class="flex items-center gap-1 p-1 rounded-xl bg-slate-200/60 dark:bg-zinc-800 text-xs font-bold">
                <button type="button"
                        @click="filter = 'all'"
                        class="flex-1 py-1 rounded-lg transition-all text-center cursor-pointer"
                        :class="filter === 'all' ? 'bg-white dark:bg-zinc-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 dark:text-zinc-400 hover:text-slate-800 dark:hover:text-zinc-200'">
                    Semua (<span x-text="notifications.length"></span>)
                </button>
                <button type="button"
                        @click="filter = 'unread'"
                        class="flex-1 py-1 rounded-lg transition-all text-center inline-flex items-center justify-center gap-1.5 cursor-pointer"
                        :class="filter === 'unread' ? 'bg-white dark:bg-zinc-700 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 dark:text-zinc-400 hover:text-slate-800 dark:hover:text-zinc-200'">
                    <span>Belum Dibaca</span>
                    <template x-if="unreadCount > 0">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                    </template>
                </button>
            </div>
        </div>

        <!-- Body / Notification List -->
        <div class="max-h-80 overflow-y-auto divide-y divide-slate-100 dark:divide-zinc-800/60">
            <!-- Loading Indicator -->
            <template x-if="loading">
                <div class="py-8 flex flex-col items-center justify-center text-slate-400 text-xs">
                    <svg class="animate-spin h-6 w-6 text-indigo-500 mb-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>Memuat notifikasi...</span>
                </div>
            </template>

            <!-- Empty State -->
            <template x-if="!loading && filteredNotifications.length === 0">
                <div class="py-10 px-4 text-center">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-slate-100 dark:bg-zinc-800 flex items-center justify-center text-slate-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                        </svg>
                    </div>
                    <p class="mt-3 text-xs font-bold text-slate-700 dark:text-zinc-200"
                       x-text="filter === 'unread' ? 'Semua notifikasi sudah dibaca' : 'Belum ada notifikasi baru'"></p>
                    <p class="text-[11px] text-slate-400 mt-0.5"
                       x-text="filter === 'unread' ? 'Tidak ada pemberitahuan baru yang tertunda' : 'Materi, tugas, pembayaran, absensi & info sistem akan muncul realtime di sini'"></p>
                </div>
            </template>

            <!-- Cards -->
            <template x-if="!loading && filteredNotifications.length > 0">
                <div>
                    <template x-for="item in filteredNotifications" :key="item.id">
                        <a :href="item.url"
                           class="group relative flex gap-3.5 p-4 transition-colors hover:bg-slate-50 dark:hover:bg-zinc-800/50"
                           :class="{'bg-indigo-50/40 dark:bg-indigo-950/20': !item.is_read}">

                            <!-- Icon Indicator -->
                            <div class="shrink-0 mt-0.5">
                                <div class="w-9 h-9 rounded-2xl flex items-center justify-center shadow-xs"
                                     :class="accentBadgeClass(item.accent)">
                                    <!-- Book (Materi) -->
                                    <template x-if="item.icon === 'book'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                                    </template>
                                    <!-- Clipboard (Tugas) -->
                                    <template x-if="item.icon === 'clipboard'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                                    </template>
                                    <!-- Upload (Pengumpulan) -->
                                    <template x-if="item.icon === 'upload'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                    </template>
                                    <!-- Check / Badge Check (Nilai / Verifikasi) -->
                                    <template x-if="item.icon === 'check-circle' || item.icon === 'badge-check'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </template>
                                    <!-- Wallet (Pembayaran) -->
                                    <template x-if="item.icon === 'wallet'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                    </template>
                                    <!-- X Circle (Ditolak) -->
                                    <template x-if="item.icon === 'x-circle'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </template>
                                    <!-- QR / Absensi -->
                                    <template x-if="item.icon === 'qr-code'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/></svg>
                                    </template>
                                    <!-- Academic Cap (Ujian) -->
                                    <template x-if="item.icon === 'academic-cap'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                                    </template>
                                    <!-- Megaphone (Pengumuman) -->
                                    <template x-if="item.icon === 'megaphone'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                                    </template>
                                    <!-- Calendar (Jadwal) -->
                                    <template x-if="item.icon === 'calendar'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </template>
                                    <!-- User Plus (Pendaftaran) -->
                                    <template x-if="item.icon === 'user-plus'">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                    </template>
                                    <!-- Default Bell -->
                                    <template x-if="!['book','clipboard','upload','check-circle','badge-check','wallet','x-circle','qr-code','academic-cap','megaphone','calendar','user-plus'].includes(item.icon)">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </template>
                                </div>
                            </div>

                            <!-- Content -->
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-1">
                                    <h4 class="text-xs font-bold text-slate-800 dark:text-zinc-100 truncate group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors"
                                        x-text="item.title"></h4>
                                    <span class="text-[10px] font-medium text-slate-400 shrink-0" x-text="item.time_ago"></span>
                                </div>
                                <p class="text-xs text-slate-600 dark:text-zinc-400 mt-1 line-clamp-2" x-text="item.message"></p>

                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-zinc-800 text-slate-500 dark:text-zinc-400"
                                          x-text="categoryLabel(item.category)"></span>

                                    <template x-if="item.due_at">
                                        <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/40 px-2 py-0.5 rounded-md">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span x-text="'Tenggat: ' + item.due_at"></span>
                                        </span>
                                    </template>
                                </div>
                            </div>

                            <!-- Unread Dot -->
                            <template x-if="!item.is_read">
                                <div class="shrink-0 flex items-center">
                                    <span class="w-2 h-2 rounded-full bg-indigo-600 dark:bg-indigo-400"></span>
                                </div>
                            </template>
                        </a>
                    </template>
                </div>
            </template>
        </div>

        <!-- Footer Panel -->
        <div class="px-5 py-3 border-t border-slate-100 dark:border-zinc-800 bg-slate-50/80 dark:bg-zinc-900/80 text-center">
            <a href="{{ route('notifikasi.lms.index', [], false) }}"
               class="text-xs font-bold text-slate-600 dark:text-zinc-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                Buka Seluruh Riwayat Notifikasi &rarr;
            </a>
        </div>
    </div>

    <!-- Realtime Floating Toast Stack -->
    <template x-teleport="body">
        <div style="position: fixed; bottom: 1.25rem; right: 1.25rem; z-index: 9999; max-width: 24rem; width: calc(100vw - 2.5rem);"
             class="flex flex-col gap-2.5 pointer-events-none">
            <template x-for="toast in toasts" :key="toast._toastId">
                <div x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 translate-y-3 scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                     x-transition:leave-end="opacity-0 translate-y-2 scale-95"
                     class="pointer-events-auto rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-700 shadow-2xl p-3.5 flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl shrink-0 flex items-center justify-center"
                         :class="accentBadgeClass(toast.accent)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                    </div>
                    <a :href="toast.url" class="flex-1 min-w-0 group">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-400"
                                  x-text="categoryLabel(toast.category)"></span>
                            <span class="text-[10px] text-slate-400">&bull; Baru saja</span>
                        </div>
                        <p class="text-xs font-bold text-slate-900 dark:text-white truncate mt-0.5 group-hover:text-indigo-600 dark:group-hover:text-indigo-400"
                           x-text="toast.title"></p>
                        <p class="text-xs text-slate-600 dark:text-zinc-400 line-clamp-2 mt-0.5"
                           x-text="toast.message"></p>
                    </a>
                    <button type="button"
                            @click="dismissToast(toast._toastId)"
                            class="shrink-0 p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-zinc-200 hover:bg-slate-100 dark:hover:bg-zinc-800 cursor-pointer"
                            aria-label="Tutup">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </template>
        </div>
    </template>
</div>
