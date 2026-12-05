@extends('layouts.admin', ['title' => 'Pusat Pantau Ujian'])
@section('content')
<div x-data="monitorCenter(@js([
        'url' => route('api.monitor.center'),
        'bulkUrl' => route('api.monitor.bulk', ['action' => '__ACTION__']),
        'actionUrl' => route('api.monitor.action', ['attempt' => '__ID__', 'action' => '__ACTION__']),
        'detailUrl' => route('api.monitor.detail', ['attempt' => '__ID__']),
        'csrf' => csrf_token(),
        'pollSec' => (int) config('kitaq.realtime.monitor_poll_sec', 4),
    ]))">
    <x-ui.page-header title="Pusat Pantau Ujian" :crumbs="['Dashboard' => route('admin.dashboard'), 'Monitoring Live']">
        <x-slot:subtitle>
            <span x-text="schedules.length ? (countFor('all') + ' peserta dari ' + schedules.length + ' sesi · diperbarui tiap {{ (int) config('kitaq.realtime.monitor_poll_sec', 4) }} detik') : 'Memuat sesi…'"></span>
        </x-slot:subtitle>
        <x-slot:actions>
            <span class="pp-live" :class="error && 'off'"><i></i><span x-text="error ? 'Terputus — mencoba lagi…' : 'Live'"></span></span>
            <button type="button" class="btn btn-secondary" x-show="notifPerm === 'default'" x-cloak x-on:click="requestNotif()"><x-ui.icon name="bell" />Izinkan notifikasi</button>
            <button type="button" class="btn btn-secondary" x-on:click="toggleMute()" :aria-label="muted ? 'Nyalakan alarm' : 'Bisukan alarm'">
                <svg class="ico" x-show="!muted"><use href="#i-volume"/></svg><svg class="ico" x-show="muted" x-cloak><use href="#i-volumeoff"/></svg>
                <span x-text="muted ? 'Alarm mati' : 'Alarm'"></span>
            </button>
            <div class="pp-bell" style="position:relative" x-on:click.outside="notifOpen = false">
                <button type="button" class="btn btn-secondary" x-on:click="notifOpen = !notifOpen" aria-label="Riwayat notifikasi">
                    <x-ui.icon name="bell" />Notifikasi
                </button>
                <span class="n" x-show="unread" x-cloak x-text="unread > 99 ? '99+' : unread"></span>
                <div class="pp-notifs" x-show="notifOpen" x-cloak x-transition>
                    <div class="head"><b>Notifikasi</b><button type="button" class="btn btn-ghost sm" x-on:click="markAllRead()" x-show="unread">Tandai dibaca</button></div>
                    <template x-for="n in notifications" :key="n.id">
                        <div class="pp-notif" :class="!n.read && 'unread'" x-on:click="openNotif(n)">
                            <div class="ic" :class="n.tone === 'error' ? 'tone-danger' : 'tone-warning'" style="width:30px;height:30px;border-radius:9px;display:grid;place-items:center;flex:none"><svg class="ico sm"><use :href="n.kind === 'locked' ? '#i-lock' : (n.kind === 'heartbeat_gap' ? '#i-wifioff' : '#i-warn')"/></svg></div>
                            <div class="min-w-0"><b x-text="n.title"></b><small x-text="n.message"></small><small x-text="(n.where || '') + (n.time ? ' · ' + n.time : '')"></small></div>
                        </div>
                    </template>
                    <p class="muted text-sm p-4" x-show="!notifications.length">Belum ada notifikasi sejak halaman dibuka. Siswa terkunci, login ganda, dan siswa terputus akan muncul di sini.</p>
                </div>
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Perlu tindakan: siswa terkunci — buka langsung dari sini --}}
    <section class="pp-need" x-show="lockedCards.length" x-cloak aria-live="polite">
        <div class="pp-need-head">
            <h2><x-ui.icon name="lock" /> <span x-text="lockedCards.length + ' siswa terkunci — perlu tindakan'"></span></h2>
            <button type="button" class="btn btn-danger sm" x-on:click="openBulk('unlock', lockedCards.map(c => c.attempt_id))"><x-ui.icon name="unlock" /><span x-text="'Buka semua (' + lockedCards.length + ')'"></span></button>
        </div>
        <div class="pp-need-list">
            <template x-for="c in lockedCards.slice(0, 12)" :key="'n' + c.key">
                <div class="pp-need-item">
                    <template x-if="c.photo"><img :src="c.photo" alt="" class="avatar" style="object-fit:cover"></template>
                    <template x-if="!c.photo"><span class="avatar" x-text="c.initials"></span></template>
                    <div class="min-w-0">
                        <b class="truncate" x-text="c.name"></b>
                        <small class="truncate" x-text="(c.class || c.schedule_class) + ' · ' + c.exam"></small>
                        <small class="truncate why" x-text="c.lock_reason || 'Pelanggaran terdeteksi'"></small>
                    </div>
                    <div class="flex flex-col gap-1">
                        <button type="button" class="btn btn-danger sm" x-on:click="open('unlock', c)"><x-ui.icon name="unlock" />Buka</button>
                        <button type="button" class="btn btn-ghost sm" x-on:click="showDetail(c)">Log</button>
                    </div>
                </div>
            </template>
        </div>
        <p class="muted text-xs mt-2" x-show="lockedCards.length > 12" x-text="'+' + (lockedCards.length - 12) + ' siswa lain — klik chip Terkunci di bawah untuk melihat semuanya.'"></p>
    </section>

    <div class="mon">
        <div id="pp-list" style="scroll-margin-top:80px">
            {{-- Ringkasan status (chip = filter) --}}
            <div class="sumchips">
                <template x-for="[key, label, color] in [['all','Semua','var(--info)'],['in_progress','Mengerjakan','var(--success)'],['warned','Peringatan','var(--warning)'],['locked','Terkunci','var(--accent)'],['disconnected','Terputus','#475569'],['not_started','Belum masuk','#64748b'],['submitted','Selesai','var(--info)']]" :key="key">
                    <button type="button" class="sumchip" :class="status === key && 'on'" :style="'--c:' + color" x-on:click="status = key">
                        <b class="tabular" x-text="countFor(key)"></b><small x-text="label"></small>
                    </button>
                </template>
            </div>

            {{-- Filter --}}
            <div class="pp-filters">
                <div class="input-ico"><svg class="ico"><use href="#i-search"/></svg><input class="input" style="height:38px" placeholder="Cari nama, NISN, atau ujian…" x-model.debounce.200ms="search" aria-label="Cari siswa"></div>
                <select class="select" x-model="schedule" aria-label="Filter sesi">
                    <option value="">Semua sesi</option>
                    <template x-for="s in schedules" :key="s.id"><option :value="String(s.id)" x-text="s.exam + ' · ' + s.class"></option></template>
                </select>
                <select class="select" x-model="klass" aria-label="Filter kelas">
                    <option value="">Semua kelas</option>
                    <template x-for="k in classes" :key="k"><option :value="k" x-text="k"></option></template>
                </select>
                <select class="select" x-model="sort" aria-label="Urutkan">
                    <option value="priority">Urut: perlu perhatian</option>
                    <option value="name">Urut: nama</option>
                    <option value="class">Urut: kelas</option>
                    <option value="violations">Urut: pelanggaran terbanyak</option>
                    <option value="progress">Urut: progres terendah</option>
                    <option value="time">Urut: sisa waktu tersedikit</option>
                </select>
                <button type="button" class="pp-flag" :class="onlyViolations && 'on'" x-on:click="onlyViolations = !onlyViolations"><x-ui.icon name="warn" /><span x-text="'Ada pelanggaran (' + (summary.with_violations || 0) + ')'"></span></button>
                <button type="button" class="pp-flag" :class="onlyPending && 'on'" x-on:click="onlyPending = !onlyPending" x-show="summary.pending_students" x-cloak><x-ui.icon name="upload" /><span x-text="'Jawaban tertunda (' + (summary.pending_students || 0) + ')'"></span></button>
                <div class="pp-toggle" role="group" aria-label="Tampilan">
                    <button type="button" :class="effectiveView === 'cards' && 'on'" x-on:click="view = 'cards'"><x-ui.icon name="grid" />Kartu</button>
                    <button type="button" :class="effectiveView === 'table' && 'on'" x-on:click="view = 'table'"><x-ui.icon name="bars" />Tabel</button>
                </div>
                <button type="button" class="btn btn-ghost sm" x-show="filtersActive" x-cloak x-on:click="resetFilters()"><x-ui.icon name="x" />Reset filter</button>
            </div>
            <p class="muted text-sm mb-3" x-show="lastOk" x-cloak>
                <span x-text="'Menampilkan ' + Math.min(limit, filtered.length) + ' dari ' + filtered.length + ' peserta'"></span>
                <span x-show="filtered.length && effectiveView === 'table'"> · centang siswa untuk aksi massal</span>
            </p>

            {{-- Tampilan kartu --}}
            <div class="g-students" x-show="effectiveView === 'cards'">
                <template x-for="c in visible" :key="c.key">
                    <div class="sc" :class="[statusClass(c.status), c.status === 'locked' && 'locked']">
                        <div class="top">
                            <template x-if="c.photo"><img :src="c.photo" alt="" class="avatar" style="object-fit:cover"></template>
                            <template x-if="!c.photo"><span class="avatar" x-text="c.initials"></span></template>
                            <div class="min-w-0"><b class="truncate block" x-text="c.name"></b><small class="tabular" x-text="c.nisn + ' · ' + (c.class || c.schedule_class)"></small></div>
                            <input type="checkbox" class="check" style="margin-left:auto" x-show="c.attempt_id" :checked="isSelected(c)" x-on:change="toggleSelect(c)" :aria-label="'Pilih ' + c.name">
                        </div>
                        <span class="where" x-text="c.exam"></span>
                        <div class="row"><span class="status" :class="statusClass(c.status)"><svg class="ico sm"><use :href="'#i-' + statusIcon(c.status)"/></svg><span x-text="statusLabel(c.status) + (c.status === 'warned' ? ' ' + c.warnings + '/' + c.max_warnings : '')"></span></span>
                            <b class="tabular" x-text="c.status === 'submitted' ? (c.score !== null ? 'Nilai ' + Math.round(c.score) : 'Selesai') : mmss(c.remaining)"></b></div>
                        <div class="prog"><div class="progress"><i :style="'width:' + (c.total ? c.answered / c.total * 100 : 0) + '%'"></i></div></div>
                        <div class="row"><span><span x-text="c.answered"></span>/<span x-text="c.total"></span> soal</span><span :style="c.warnings ? 'color:var(--warning);font-weight:700' : ''"><span x-text="c.warnings"></span> pelanggaran</span></div>
                        <p class="text-xs mt-1" style="color:var(--warning)" x-show="c.pending > 0" x-text="c.pending + ' jawaban belum terkirim dari HP'"></p>
                        <p class="text-xs mt-2" style="color:var(--accent)" x-show="c.lock_reason" x-text="c.lock_reason"></p>
                        <div class="foot" x-show="c.attempt_id">
                            <button type="button" class="btn btn-danger sm" x-show="c.status === 'locked'" x-on:click="open('unlock', c)"><svg class="ico sm"><use href="#i-unlock"/></svg>Buka</button>
                            <button type="button" class="btn btn-secondary sm" x-on:click="showDetail(c)">Log</button>
                            <div class="dropdown" x-data="kqDropdown" x-on:click.outside="close()">
                                <button type="button" x-ref="trigger" class="btn btn-secondary sm" x-on:click.stop="toggle()" aria-label="Aksi lain">⋯</button>
                                <div class="dropdown-menu" x-ref="menu" x-show="open" x-cloak x-transition.opacity.duration.120ms :style="menuStyle" x-on:click="close()">
                                    <button type="button" x-on:click="open('message', c)"><svg class="ico"><use href="#i-message"/></svg>Kirim pesan</button>
                                    <button type="button" x-on:click="open('extend', c)" x-show="c.status !== 'submitted'"><svg class="ico"><use href="#i-clock"/></svg>Tambah waktu</button>
                                    <button type="button" x-on:click="open('reset-login', c)"><svg class="ico"><use href="#i-refresh"/></svg>Reset login</button>
                                    <button type="button" class="danger" x-on:click="open('force-submit', c)" x-show="c.status !== 'submitted'"><svg class="ico"><use href="#i-check"/></svg>Kumpulkan paksa</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Tampilan tabel (padat, untuk ratusan peserta) --}}
            <div class="card" x-show="effectiveView === 'table'" x-cloak style="overflow:hidden">
                <div class="table-wrap" style="max-height:none">
                    <table class="pp-table">
                        <thead><tr>
                            <th style="width:36px"><input type="checkbox" class="check" :checked="allVisibleSelected" x-on:change="toggleSelectVisible()" aria-label="Pilih semua yang tampil"></th>
                            <th>Siswa</th><th>Kelas · Ujian</th><th>Status</th><th>Progres</th><th>Pelanggaran</th><th>Sisa</th><th>Aktif</th><th></th>
                        </tr></thead>
                        <tbody>
                            <template x-for="c in visible" :key="'t' + c.key">
                                <tr :class="[isSelected(c) && 'sel', c.status === 'locked' && 'locked']">
                                    <td><input type="checkbox" class="check" x-show="c.attempt_id" :checked="isSelected(c)" x-on:change="toggleSelect(c)" :aria-label="'Pilih ' + c.name"></td>
                                    <td><div class="who"><span class="avatar" style="width:30px;height:30px;font-size:11px" x-text="c.initials"></span><div class="min-w-0"><b class="truncate" x-text="c.name"></b><small class="tabular" x-text="c.nisn"></small></div></div></td>
                                    <td><div class="min-w-0" style="max-width:220px"><b class="truncate block" style="font-weight:600" x-text="c.class || c.schedule_class"></b><small class="muted truncate block" x-text="c.exam"></small></div></td>
                                    <td>
                                        <span class="status" :class="statusClass(c.status)"><svg class="ico sm"><use :href="'#i-' + statusIcon(c.status)"/></svg><span x-text="statusLabel(c.status)"></span></span>
                                        <small class="block mt-1" style="color:var(--accent)" x-show="c.lock_reason" x-text="c.lock_reason"></small>
                                        <small class="block mt-1" style="color:var(--warning)" x-show="c.pending > 0" x-text="c.pending + ' jawaban tertunda'"></small>
                                    </td>
                                    <td><div class="flex items-center gap-2"><div class="progress mini"><i :style="'width:' + (c.total ? c.answered / c.total * 100 : 0) + '%'"></i></div><small class="tabular" x-text="c.answered + '/' + c.total"></small></div></td>
                                    <td><b class="tabular" :style="c.warnings ? 'color:var(--warning)' : 'color:var(--text-muted)'" x-text="c.warnings + (c.max_warnings ? ' / ' + c.max_warnings : '')"></b></td>
                                    <td class="tabular" x-text="c.status === 'submitted' ? (c.score !== null ? 'Nilai ' + Math.round(c.score) : 'Selesai') : mmss(c.remaining)"></td>
                                    <td class="tabular muted" x-text="c.last_seen !== null ? c.last_seen + ' dtk' : '-'"></td>
                                    <td class="text-right" style="white-space:nowrap">
                                        <template x-if="c.attempt_id">
                                            <div class="flex gap-1 justify-end">
                                                <button type="button" class="btn btn-danger sm" x-show="c.status === 'locked'" x-on:click="open('unlock', c)"><svg class="ico sm"><use href="#i-unlock"/></svg>Buka</button>
                                                <button type="button" class="btn btn-secondary sm" x-on:click="showDetail(c)">Log</button>
                                                <div class="dropdown" x-data="kqDropdown" x-on:click.outside="close()">
                                                    <button type="button" x-ref="trigger" class="btn btn-secondary sm" x-on:click.stop="toggle()" aria-label="Aksi lain">⋯</button>
                                                    <div class="dropdown-menu" x-ref="menu" x-show="open" x-cloak x-transition.opacity.duration.120ms :style="menuStyle" x-on:click="close()">
                                                        <button type="button" x-on:click="open('message', c)"><svg class="ico"><use href="#i-message"/></svg>Kirim pesan</button>
                                                        <button type="button" x-on:click="open('extend', c)" x-show="c.status !== 'submitted'"><svg class="ico"><use href="#i-clock"/></svg>Tambah waktu</button>
                                                        <button type="button" x-on:click="open('reset-login', c)"><svg class="ico"><use href="#i-refresh"/></svg>Reset login</button>
                                                        <button type="button" class="danger" x-on:click="open('force-submit', c)" x-show="c.status !== 'submitted'"><svg class="ico"><use href="#i-check"/></svg>Kumpulkan paksa</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="text-center mt-4" x-show="filtered.length > limit" x-cloak>
                <button type="button" class="btn btn-secondary" x-on:click="limit += 150" x-text="'Tampilkan lebih banyak (' + (filtered.length - limit) + ' lagi)'"></button>
            </div>
            <div x-show="lastOk && !schedules.length" x-cloak><x-ui.card><x-ui.empty-state icon="activity" title="Tidak ada sesi untuk dipantau" text="Sesi yang berlangsung dan sesi hari ini akan muncul di sini otomatis." /></x-ui.card></div>
            <div x-show="lastOk && schedules.length && !filtered.length" x-cloak><x-ui.card><x-ui.empty-state icon="filter" title="Tidak ada peserta yang cocok" text="Ubah atau reset filter untuk melihat peserta lain." /></x-ui.card></div>
            <div x-show="!lastOk && !error"><x-ui.skeleton :rows="6" /></div>

            {{-- Bilah aksi massal --}}
            <div class="bulkbar" :class="selected.length && 'show'" role="region" aria-label="Aksi massal">
                <b x-text="selected.length + ' dipilih'"></b>
                <button type="button" class="btn btn-ghost sm" x-on:click="openBulk('unlock', selectedLocked)"><x-ui.icon name="unlock" /><span x-text="'Buka kunci (' + selectedLocked.length + ')'"></span></button>
                <button type="button" class="btn btn-ghost sm" x-on:click="openBulk('message', selected)"><x-ui.icon name="message" />Kirim pesan</button>
                <button type="button" class="btn btn-ghost sm" x-on:click="openBulk('extend', selectedActive)"><x-ui.icon name="clock" />Tambah waktu</button>
                <button type="button" class="btn btn-ghost sm" x-on:click="clearSelection()">Batal</button>
            </div>
        </div>

        <div class="space-y-4">
            {{-- Daftar sesi --}}
            <x-ui.card :padding="false">
                <div class="card-head"><div><h2>Sesi</h2><p>Klik untuk menyaring · buka detail per kelas</p></div></div>
                <div class="pp-sess mt-2">
                    <template x-for="s in schedules" :key="'s' + s.id">
                        <div class="pp-sess-item" :class="String(schedule) === String(s.id) && 'on'" x-on:click="schedule = String(schedule) === String(s.id) ? '' : String(s.id)">
                            <div class="flex justify-between items-start gap-2">
                                <div class="min-w-0"><b class="truncate block" x-text="s.exam"></b><small x-text="s.class + ' · ' + s.time"></small></div>
                                <span class="status" :class="s.status === 'open' ? 'st-active' : (s.status === 'paused' ? 'st-warned' : (s.status === 'closed' ? 'st-done' : 'st-idle'))" x-text="s.status_label"></span>
                            </div>
                            <div class="pp-sess-stats tabular">
                                <span style="color:var(--success)" title="Mengerjakan" class="inline-flex items-center gap-1"><svg class="ico sm"><use href="#i-pencil"/></svg><span x-text="(s.summary.in_progress || 0) + (s.summary.warned || 0)"></span></span>
                                <span style="color:var(--accent)" title="Terkunci" x-show="s.summary.locked" class="inline-flex items-center gap-1"><svg class="ico sm"><use href="#i-lock"/></svg><span x-text="s.summary.locked"></span></span>
                                <span style="color:var(--text-muted)" title="Terputus" x-show="s.summary.disconnected" class="inline-flex items-center gap-1"><svg class="ico sm"><use href="#i-wifioff"/></svg><span x-text="s.summary.disconnected"></span></span>
                                <span style="color:var(--info)" title="Selesai" class="inline-flex items-center gap-1"><svg class="ico sm"><use href="#i-checkc"/></svg><span x-text="(s.summary.submitted || 0) + '/' + (s.summary.all || 0)"></span></span>
                            </div>
                            <div class="flex justify-between items-center mt-2">
                                <small class="tabular" x-show="s.token" x-text="s.token ? 'Token ' + s.token.token + (s.token.required ? '' : ' (opsional)') : ''"></small>
                                <a :href="s.url" class="btn btn-ghost sm" x-on:click.stop>Detail kelas →</a>
                            </div>
                        </div>
                    </template>
                    <p class="muted text-sm p-4" x-show="!schedules.length">Belum ada sesi.</p>
                </div>
                <div class="p-3" style="border-top:1px solid var(--border)">
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" class="check" x-model="showClosed"> Tampilkan sesi yang sudah selesai hari ini</label>
                </div>
            </x-ui.card>

            {{-- Feed pelanggaran semua sesi --}}
            <x-ui.card :padding="false">
                <div class="card-head"><div><h2>Feed pelanggaran</h2><p>Semua sesi · terbaru di atas</p></div></div>
                <div class="tabs" style="margin:8px 12px 0">
                    <button type="button" class="tab" :class="feedFilter === 'all' && 'on'" x-on:click="feedFilter = 'all'">Semua</button>
                    <button type="button" class="tab" :class="feedFilter === 'warn' && 'on'" x-on:click="feedFilter = 'warn'">Peringatan</button>
                    <button type="button" class="tab" :class="feedFilter === 'lock' && 'on'" x-on:click="feedFilter = 'lock'">Kunci</button>
                </div>
                <div class="feed" aria-live="polite">
                    <template x-for="e in feedVisible" :key="e.id">
                        <div class="feed-item" style="cursor:pointer" x-on:click="focusAttempt(e.attempt_id)">
                            <div class="ic" :class="e.action === 'lock' ? 'tone-danger' : (e.action === 'warn' ? 'tone-warning' : 'tone-neutral')"><svg class="ico sm"><use :href="e.action === 'lock' ? '#i-lock' : (e.action === 'warn' ? '#i-warn' : '#i-info')"/></svg></div>
                            <div class="min-w-0"><b x-text="e.name"></b><small x-text="e.label + (e.action === 'lock' ? ' · terkunci' : (e.action === 'warn' ? ' · peringatan' : ' · dicatat')) + (e.merged ? ' (digabung)' : '')"></small><small class="truncate block" x-text="e.where"></small></div>
                            <time x-text="e.time"></time>
                        </div>
                    </template>
                    <p class="muted text-sm p-4" x-show="!feedVisible.length">Belum ada pelanggaran.</p>
                </div>
            </x-ui.card>
        </div>
    </div>

    {{-- Modal aksi satu siswa --}}
    <div class="overlay" :class="act && 'show'" x-show="act" x-cloak x-on:click.self="act = null" x-on:keydown.escape.window="act = null" role="dialog" aria-modal="true">
        <div class="modal" x-trap="act">
            <template x-if="act">
                <div>
                    <div class="modal-head"><h2 x-text="actTitle[act.type] + ' — ' + act.card.name"></h2><button type="button" class="icon-btn" aria-label="Tutup" x-on:click="act = null"><svg class="ico"><use href="#i-x"/></svg></button></div>
                    <div class="modal-body space-y-3">
                        <p class="muted text-sm" x-text="(act.card.class || act.card.schedule_class) + ' · ' + act.card.exam"></p>
                        <template x-if="act.type === 'unlock'"><div class="space-y-3">
                            <p class="text-sm" style="color:var(--accent)" x-text="act.card.lock_reason"></p>
                            <div class="field"><label>Alasan cepat</label><div class="pp-reasons"><template x-for="r in quickReasons" :key="r"><button type="button" x-on:click="reason = r" x-text="r"></button></template></div></div>
                            <div class="field"><label for="m-reason">Alasan (wajib, tercatat di log)</label><textarea id="m-reason" class="textarea" x-model="reason" placeholder="Pilih alasan cepat di atas atau tulis sendiri"></textarea></div>
                            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" class="check" x-model="resetWarnings"> Reset hitungan peringatan ke 0</label>
                            <p class="muted text-xs">Periksa HP siswa dulu: tutup aplikasi lain, matikan ekstensi/terjemahan.</p>
                        </div></template>
                        <template x-if="act.type === 'reset-login'"><div class="space-y-2"><p class="text-sm">Sesi & perangkat siswa saat ini dilepas. Siswa login lagi di perangkat baru lalu memasukkan <b>token</b>, dan melanjutkan dari soal terakhir. Jawaban yang sudah terkirim tetap aman.</p><p class="text-sm" style="color:var(--warning)" x-show="act.card.pending > 0" x-text="'Perhatian: ' + act.card.pending + ' jawaban siswa ini masih tertahan di HP (belum terkirim). Minta siswa tetap online beberapa saat agar terkirim dulu.'"></p></div></template>
                        <template x-if="act.type === 'extend'"><div class="field"><label for="m-min">Tambahan waktu (menit)</label><input id="m-min" type="number" min="1" max="240" class="input" x-model.number="minutes"></div></template>
                        <template x-if="act.type === 'force-submit'"><div class="space-y-2"><p class="text-sm">Jawaban siswa dikumpulkan sekarang dan dinilai. Tindakan ini tidak bisa dibatalkan.</p><p class="text-sm" style="color:var(--warning)" x-show="act.card.pending > 0" x-text="'Perhatian: ' + act.card.pending + ' jawaban siswa ini masih tertahan di HP (belum terkirim). Minta siswa tetap online beberapa saat agar terkirim dulu.'"></p></div></template>
                        <template x-if="act.type === 'message'"><div class="field"><label for="m-msg">Pesan (muncul sebagai notifikasi di HP siswa)</label><input id="m-msg" class="input" maxlength="200" x-model="message" placeholder="Mis. Fokus ke soal, waktu tinggal 10 menit"></div></template>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-secondary" x-on:click="act = null">Batal</button>
                        <button type="button" class="btn" :class="['force-submit', 'unlock'].includes(act.type) ? 'btn-danger' : 'btn-primary'" :disabled="busy" x-on:click="submitAction()"><span class="spin" x-show="busy"></span>Lanjutkan</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Modal aksi massal --}}
    <div class="overlay" :class="bulkAct && 'show'" x-show="bulkAct" x-cloak x-on:click.self="bulkAct = null" x-on:keydown.escape.window="bulkAct = null" role="dialog" aria-modal="true">
        <div class="modal" x-trap="bulkAct">
            <template x-if="bulkAct">
                <div>
                    <div class="modal-head"><h2 x-text="bulkAct.label"></h2><button type="button" class="icon-btn" aria-label="Tutup" x-on:click="bulkAct = null"><svg class="ico"><use href="#i-x"/></svg></button></div>
                    <div class="modal-body space-y-3">
                        <template x-if="bulkAct.type === 'unlock'"><div class="space-y-3">
                            <p class="text-sm">Semua siswa terpilih yang sedang terkunci akan dibuka dengan alasan yang sama. Setiap pembukaan tercatat di log atas nama Anda.</p>
                            <div class="field"><label>Alasan cepat</label><div class="pp-reasons"><template x-for="r in quickReasons" :key="r"><button type="button" x-on:click="reason = r" x-text="r"></button></template></div></div>
                            <div class="field"><label for="b-reason">Alasan (wajib)</label><textarea id="b-reason" class="textarea" x-model="reason" placeholder="Pilih alasan cepat di atas atau tulis sendiri"></textarea></div>
                            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" class="check" x-model="resetWarnings"> Reset hitungan peringatan ke 0</label>
                        </div></template>
                        <template x-if="bulkAct.type === 'message'"><div class="field"><label for="b-msg">Pesan (muncul sebagai notifikasi di HP siswa)</label><input id="b-msg" class="input" maxlength="200" x-model="message" placeholder="Mis. Waktu tinggal 10 menit, periksa kembali jawabanmu"></div></template>
                        <template x-if="bulkAct.type === 'extend'"><div class="field"><label for="b-min">Tambahan waktu (menit)</label><input id="b-min" type="number" min="1" max="240" class="input" x-model.number="minutes"><span class="hint">Hanya siswa yang sedang mengerjakan. Tetap dibatasi jam tutup jadwal.</span></div></template>
                    </div>
                    <div class="modal-foot">
                        <button type="button" class="btn btn-secondary" x-on:click="bulkAct = null">Batal</button>
                        <button type="button" class="btn" :class="bulkAct.type === 'unlock' ? 'btn-danger' : 'btn-primary'" :disabled="busy" x-on:click="submitBulk()"><span class="spin" x-show="busy"></span>Lanjutkan</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Drawer linimasa perangkat & log --}}
    <div x-show="detail" x-cloak x-on:keydown.escape.window="detail = null">
        <div class="drawer-wrap" x-on:click="detail = null"></div>
        <aside class="drawer" role="dialog" aria-modal="true">
            <div class="drawer-head"><h2 x-text="detail ? detail.card.name : ''"></h2><button type="button" class="icon-btn" aria-label="Tutup" x-on:click="detail = null"><svg class="ico"><use href="#i-x"/></svg></button></div>
            <div class="drawer-body" x-show="detail">
                <p class="muted text-sm" x-text="detail ? ((detail.card.class || detail.card.schedule_class) + ' · ' + detail.card.exam) : ''"></p>
                <p class="muted text-sm mb-3" x-text="detail && detail.started_at ? 'Mulai ' + detail.started_at + ' · batas ' + detail.deadline_at : 'Belum mulai'"></p>
                <div class="flex gap-2 mb-4" x-show="detail && detail.card.status === 'locked'"><button type="button" class="btn btn-danger sm" x-on:click="open('unlock', detail.card); detail = null"><x-ui.icon name="unlock" />Buka kunci</button></div>
                <b class="text-sm">Perangkat</b>
                <ul class="timeline mb-4"><template x-for="i in (detail?.instances || [])" :key="i.id"><li><time x-text="i.first"></time><span x-text="i.device + ' · ' + (i.ip || '-') + (i.active ? ' · aktif' : '')"></span></li></template></ul>
                <b class="text-sm" x-show="detail?.unlocks?.length">Buka kunci</b>
                <ul class="timeline mb-4"><template x-for="u in (detail?.unlocks || [])"><li><time x-text="u.time"></time><span x-text="u.by + ': ' + u.reason"></span></li></template></ul>
                <b class="text-sm">Linimasa</b>
                <ul class="timeline"><template x-for="(e, i) in (detail?.events || [])" :key="i"><li><time x-text="e.time"></time><span :style="e.action === 'lock' ? 'color:var(--accent)' : (e.action === 'warn' ? 'color:#9a6700' : '')" x-text="e.label + ' · ' + e.action + (e.merged ? ' (gabung)' : '')"></span></li></template></ul>
                <div x-show="detail?.loading"><x-ui.skeleton :rows="5" /></div>
            </div>
        </aside>
    </div>
</div>
@endsection
