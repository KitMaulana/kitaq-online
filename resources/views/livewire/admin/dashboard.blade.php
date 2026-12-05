@php
    $u = auth()->user();
    $hour = (int) now()->format('H');
    $greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam'));
@endphp
<div wire:poll.30s>
    <x-ui.page-header title="Dashboard" :subtitle="school('school_name') . ' · ' . fmt_dt(now(), 'l, d F Y')">
        <x-slot:actions>
            @if (Route::has('admin.sessions'))<x-ui.button variant="secondary" icon="key" :href="route('admin.sessions')">Sesi &amp; Token</x-ui.button>@endif
            @if (Route::has('admin.monitoring.index'))<x-ui.button icon="activity" :href="route('admin.monitoring.index')">Monitoring Live</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    @if (! $cronOk && $u->isAdminLike())
        <x-ui.alert tone="warning" title="Cron belum berjalan">
            {{ $cronLast ? 'Cron terakhir jalan ' . \Illuminate\Support\Carbon::createFromTimestamp($cronLast)->diffForHumans() . '.' : 'Belum pernah tercatat.' }}
            Buka/tutup jadwal otomatis, kumpul otomatis, dan ekspor tidak berjalan tanpa cron (lihat docs/DEPLOY_SHARED_HOSTING.md §5).
        </x-ui.alert>
    @endif

    {{-- Sambutan kontekstual sesuai peran --}}
    <div class="dash-hero">
        <div class="min-w-0">
            <h2>{{ $greeting }}, {{ $u->name }}</h2>
            <p>
                @if ($roleMeta['isGuru'])
                    Panel Guru · Kelola bank soal, susun ujian, koreksi uraian, dan pantau hasil mata pelajaran Anda.
                @elseif ($roleMeta['isPengawas'])
                    Panel Pengawas · Pantau jalannya ujian secara langsung, bagikan token sesi, dan cetak berita acara.
                @else
                    Panel Administrator · Ringkasan kesiapan ujian, peserta aktif, keamanan KITAQ Shield, dan kesehatan server.
                @endif
            </p>
        </div>
        <div class="actions">
            @if ($roleMeta['isGuru'])
                @if (Route::has('admin.banks'))<x-ui.button size="sm" variant="secondary" icon="fq" :href="route('admin.banks')">Bank Soal ({{ fmt_num($roleMeta['banks']) }})</x-ui.button>@endif
                @if (Route::has('admin.exams.create'))<x-ui.button size="sm" icon="plus" :href="route('admin.exams.create')">Buat Ujian</x-ui.button>@endif
            @elseif ($roleMeta['isPengawas'])
                @if (Route::has('admin.schedules'))<x-ui.button size="sm" variant="secondary" icon="cal" :href="route('admin.schedules')">Jadwal Hari Ini</x-ui.button>@endif
                @if (Route::has('admin.minutes'))<x-ui.button size="sm" variant="secondary" icon="file" :href="route('admin.minutes')">Berita Acara</x-ui.button>@endif
            @else
                @if (Route::has('admin.students.import'))<x-ui.button size="sm" variant="secondary" icon="upload" :href="route('admin.students.import')">Import Siswa</x-ui.button>@endif
                @if (Route::has('admin.schedules'))<x-ui.button size="sm" variant="secondary" icon="cal" :href="route('admin.schedules', ['create' => 1])">Buat Jadwal</x-ui.button>@endif
            @endif
        </div>
    </div>

    {{-- Pintasan peran Guru --}}
    @if ($roleMeta['isGuru'])
        <div class="qa-grid">
            @if (Route::has('admin.banks'))
                <a href="{{ route('admin.banks') }}" class="qa-card">
                    <span class="qa-ico tone-brand"><x-ui.icon name="fq" /></span>
                    <div class="min-w-0"><b>Bank Soal</b><small>{{ fmt_num($roleMeta['banks']) }} paket bank soal</small></div>
                </a>
            @endif
            @if (Route::has('admin.exams'))
                <a href="{{ route('admin.exams') }}" class="qa-card">
                    <span class="qa-ico tone-info"><x-ui.icon name="pencil" /></span>
                    <div class="min-w-0"><b>Daftar Ujian</b><small>{{ fmt_num($roleMeta['exams']) }} ujian tersusun</small></div>
                </a>
            @endif
            @if (Route::has('admin.grading'))
                <a href="{{ route('admin.grading') }}" class="qa-card">
                    <span class="qa-ico {{ $roleMeta['pendingGrading'] ? 'tone-warning' : 'tone-success' }}"><x-ui.icon name="check" /></span>
                    <div class="min-w-0">
                        <b>Koreksi Uraian</b>
                        <small>{{ $roleMeta['pendingGrading'] ? fmt_num($roleMeta['pendingGrading']) . ' jawaban menunggu' : 'Semua sudah dikoreksi' }}</small>
                    </div>
                </a>
            @endif
            @if (Route::has('admin.recap'))
                <a href="{{ route('admin.recap') }}" class="qa-card">
                    <span class="qa-ico tone-success"><x-ui.icon name="bars" /></span>
                    <div class="min-w-0"><b>Rekap &amp; Analisis</b><small>Nilai kelas &amp; analisis butir</small></div>
                </a>
            @endif
        </div>
    @endif

    <div class="grid g-stats">
        @if ($roleMeta['isAdmin'])
            <x-ui.stat label="Siswa aktif" :value="fmt_num($stats['students'])" icon="users" tone="brand" />
        @elseif ($roleMeta['isGuru'])
            <x-ui.stat label="Perlu dikoreksi" :value="fmt_num($roleMeta['pendingGrading'])" icon="check" :tone="$roleMeta['pendingGrading'] ? 'warning' : 'success'" />
        @endif
        <x-ui.stat label="Ujian hari ini" :value="$stats['today']" icon="cal" tone="info" />
        <x-ui.stat label="Sedang berlangsung" :value="$stats['running']" icon="play" tone="success" />
        <x-ui.stat label="Siswa online" :value="fmt_num($stats['online'])" icon="wifi" tone="success" />
        <x-ui.stat label="Pelanggaran hari ini" :value="fmt_num($stats['violations'])" icon="shield" :tone="$stats['violations'] ? 'danger' : 'neutral'" />
    </div>

    <div class="grid g-2" style="margin-bottom:16px">
        <x-ui.card title="Ujian hari ini" subtitle="Jadwal sesuai hak akses Anda">
            @forelse ($today as $s)
                @php $c = $counts[$s->id] ?? null; @endphp
                <div class="svc" style="flex-wrap:wrap">
                    <div class="tabular" style="min-width:92px"><b>{{ $s->opens_at->format('H:i') }}–{{ $s->closes_at->format('H:i') }}</b><small>{{ $s->session?->name ?? 'Sesi' }}</small></div>
                    <div class="flex-1 min-w-0" style="min-width:160px">
                        <b class="truncate">{{ $s->exam->name }}</b>
                        <small>{{ $s->classroom?->name ?? 'Peserta khusus' }} · {{ $s->exam->subject->name }} · {{ (int) ($c->started ?? 0) }} masuk</small>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-ui.status-chip :status="$s->status" />
                        @if (Route::has('admin.monitoring.show'))<x-ui.button size="sm" variant="secondary" :href="route('admin.monitoring.show', $s)">Pantau</x-ui.button>@endif
                    </div>
                </div>
            @empty
                <x-ui.empty-state icon="cal" title="Tidak ada ujian hari ini" text="Jadwal ujian yang dibuat untuk hari ini akan tampil di sini." />
            @endforelse
        </x-ui.card>

        <x-ui.card title="Perlu perhatian">
            @forelse ($attention as $a)
                <div class="svc bad">
                    <span class="lamp"></span>
                    <div class="flex-1 min-w-0"><b>{{ $a->student->name }}</b><small>Terkunci · {{ \App\Services\Shield\ViolationPolicy::reasonFor((string) $a->lock_reason) }}</small></div>
                    @if (Route::has('admin.monitoring.show'))<x-ui.button size="sm" variant="soft-danger" :href="route('admin.monitoring.show', $a->exam_schedule_id)">Buka</x-ui.button>@endif
                </div>
            @empty
                @if ($alerts->isEmpty())
                    <x-ui.empty-state icon="checkc" title="Semua aman" text="Tidak ada siswa terkunci atau login dari perangkat lain." />
                @endif
            @endforelse
            @foreach ($alerts as $al)
                <div class="svc bad"><span class="lamp"></span><div class="min-w-0"><b>Login dari perangkat lain</b><small>{{ $al->message }}</small></div></div>
            @endforeach
            <div class="svc @if(! $cronOk) bad @endif"><span class="lamp"></span><div class="min-w-0"><b>Beban server</b><small>Respons API rata-rata {{ $apiMs !== null ? fmt_num($apiMs) . ' ms' : '-' }} · antrean {{ $queue }} tugas</small></div></div>
        </x-ui.card>
    </div>

    <div class="grid g-2b">
        <x-ui.card title="Rata-rata nilai per mapel">
            @if ($scores->isEmpty())
                <x-ui.empty-state icon="bars" title="Belum ada nilai" text="Grafik muncul setelah ada ujian yang dikumpulkan." />
            @else
                <x-ui.chart type="bar" :labels="$scores->pluck('name')->all()" :datasets="[['label' => 'Rata-rata', 'data' => $scores->map(fn ($s) => round((float) $s->avg_score, 1))->all()]]" :max="100" />
            @endif
        </x-ui.card>
        <x-ui.card title="Aktivitas pelanggaran per jam (hari ini)">
            <x-ui.chart type="line" :labels="$hourLabels" :datasets="[['label' => 'Event', 'data' => $hourData]]" />
        </x-ui.card>
    </div>
</div>
