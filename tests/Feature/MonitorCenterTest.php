<?php

use App\Models\AttemptCommand;
use App\Models\ExamAttempt;
use App\Models\ExamSchedule;
use App\Models\MonitorAlert;
use App\Models\Student;

/*
| Pusat Pantau: semua peserta dari semua sesi, filter di klien, aksi massal, notifikasi.
*/

function centerAttempt(ExamSchedule $s, Student $st, array $attrs = []): ExamAttempt
{
    return ExamAttempt::query()->create(array_merge([
        'exam_schedule_id' => $s->id, 'student_id' => $st->id, 'status' => 'in_progress', 'shield_status' => 'active',
        'warning_count' => 0, 'started_at' => now()->subMinutes(5), 'deadline_at' => now()->addHour(), 'question_order' => [],
        'last_heartbeat_at' => now(),
    ], $attrs));
}

beforeEach(function () {
    $this->s1 = examSchedule();                                                         // XII IPA 1
    $this->s2 = examSchedule([], ['classroom_id' => classroom('XII IPA 2')->id]);
    $this->a = student(['nisn' => '0081000001', 'name' => 'Ani']);
    $this->b = student(['nisn' => '0081000002', 'name' => 'Budi', 'classroom_id' => classroom('XII IPA 2')->id]);
    $this->c = student(['nisn' => '0081000003', 'name' => 'Citra', 'classroom_id' => classroom('XII IPA 2')->id]);
    $this->attA = centerAttempt($this->s1, $this->a, ['status' => 'locked', 'shield_status' => 'locked', 'warning_count' => 3, 'lock_reason' => 'multi_tab', 'locked_at' => now()]);
    $this->attB = centerAttempt($this->s2, $this->b, ['status' => 'locked', 'shield_status' => 'locked', 'warning_count' => 3, 'lock_reason' => 'split_screen', 'locked_at' => now()]);
    $this->attC = centerAttempt($this->s2, $this->c, ['status' => 'warned', 'warning_count' => 1]);
    $this->attC->forceFill(['pending_answers' => 2])->save();
});

it('halaman Monitoring Live menjadi Pusat Pantau semua sesi', function () {
    $html = $this->actingAs(staff())->get(route('admin.monitoring.index'))->assertOk()
        ->assertSee('Pusat Pantau Ujian')->assertSee('monitorCenter', false)->getContent();
    // URL API di dalam @js di-escape berlapis (\/ atau \\\/) — cocokkan tanpa peduli bentuk escape.
    expect(preg_match('#api[\\\\/]+monitor[\\\\/]+semua#', $html))->toBe(1)
        ->and(preg_match('#api[\\\\/]+monitor[\\\\/]+massal#', $html))->toBe(1);
    // Detail per kelas tetap tersedia.
    $this->actingAs(staff())->get(route('admin.monitoring.show', $this->s1))->assertOk();
});

it('API Pusat Pantau menggabungkan peserta semua sesi dengan ringkasan total', function () {
    $res = $this->actingAs(staff())->getJson(route('api.monitor.center') . '?since=0&alert_since=-1')->assertOk();

    expect($res->json('schedules'))->toHaveCount(2)
        ->and($res->json('cards'))->toHaveCount(3)
        ->and($res->json('summary.all'))->toBe(3)
        ->and($res->json('summary.locked'))->toBe(2)
        ->and($res->json('summary.warned'))->toBe(1)
        ->and($res->json('summary.with_violations'))->toBe(3)
        ->and($res->json('summary.pending_students'))->toBe(1);

    $card = collect($res->json('cards'))->firstWhere('name', 'Budi');
    expect($card)->toHaveKeys(['key', 'schedule_id', 'exam', 'schedule_class', 'attempt_id', 'status', 'lock_reason'])
        ->and($card['schedule_id'])->toBe($this->s2->id)
        ->and($card['schedule_class'])->toBe('XII IPA 2');
    expect($res->json('schedules.0'))->toHaveKeys(['id', 'exam', 'class', 'status', 'summary', 'token', 'url']);
});

it('pengawas hanya melihat sesi yang ditugaskan kepadanya', function () {
    $pengawas = staff('pengawas');
    $this->s2->supervisors()->attach($pengawas->id);

    $res = $this->actingAs($pengawas)->getJson(route('api.monitor.center'))->assertOk();
    expect($res->json('schedules'))->toHaveCount(1)
        ->and(collect($res->json('cards'))->pluck('name')->sort()->values()->all())->toBe(['Budi', 'Citra']);
});

it('sesi yang sudah ditutup disembunyikan kecuali diminta', function () {
    $this->s1->forceFill(['status' => 'closed'])->save();
    \Illuminate\Support\Facades\Cache::flush();

    expect($this->actingAs(staff())->getJson(route('api.monitor.center'))->json('schedules'))->toHaveCount(1);
    expect($this->actingAs(staff())->getJson(route('api.monitor.center') . '?closed=1')->json('schedules'))->toHaveCount(2);
});

it('buka kunci massal dari beberapa sesi sekaligus, wajib alasan, tercatat per siswa', function () {
    $url = route('api.monitor.bulk', ['action' => 'unlock']);
    $ids = [$this->attA->id, $this->attB->id, $this->attC->id];

    $this->actingAs(staff())->postJson($url, ['attempt_ids' => $ids, 'reason' => ''])->assertStatus(422);

    $res = $this->actingAs(staff())->postJson($url, ['attempt_ids' => $ids, 'reason' => 'Sudah diperiksa pengawas, aman'])->assertOk();
    expect($res->json('done'))->toBe(2)->and($res->json('skipped'))->toBe(1);   // Citra tidak terkunci → dilewati
    expect($this->attA->fresh()->status)->toBe('in_progress')
        ->and($this->attB->fresh()->status)->toBe('in_progress')
        ->and($this->attA->fresh()->unlockLogs()->count())->toBe(1)
        ->and($this->attB->fresh()->unlockLogs()->first()->reason)->toBe('Sudah diperiksa pengawas, aman');
});

it('aksi massal menolak attempt dari sesi yang tidak terlihat oleh pengawas', function () {
    $pengawas = staff('pengawas');
    $this->s2->supervisors()->attach($pengawas->id);

    $res = $this->actingAs($pengawas)->postJson(route('api.monitor.bulk', ['action' => 'unlock']), [
        'attempt_ids' => [$this->attA->id, $this->attB->id], 'reason' => 'Sudah diperiksa',
    ])->assertOk();
    expect($res->json('done'))->toBe(1)->and($res->json('skipped'))->toBe(1)
        ->and($this->attA->fresh()->status)->toBe('locked')            // sesi lain — tidak tersentuh
        ->and($this->attB->fresh()->status)->toBe('in_progress');
});

it('kirim pesan dan tambah waktu massal', function () {
    $ids = [$this->attA->id, $this->attC->id];
    $this->actingAs(staff())->postJson(route('api.monitor.bulk', ['action' => 'message']), ['attempt_ids' => $ids, 'message' => 'Waktu tinggal 10 menit'])
        ->assertOk()->assertJson(['done' => 2]);
    expect(AttemptCommand::query()->where('type', 'message')->count())->toBe(2);

    $before = $this->attC->fresh()->deadline_at->copy();
    $this->actingAs(staff())->postJson(route('api.monitor.bulk', ['action' => 'extend']), ['attempt_ids' => [$this->attC->id], 'minutes' => 5])
        ->assertOk()->assertJson(['done' => 1]);
    expect($this->attC->fresh()->deadline_at->gt($before))->toBeTrue();

    $this->actingAs(staff())->postJson(route('api.monitor.bulk', ['action' => 'force-submit']), ['attempt_ids' => $ids])->assertNotFound();
});

it('notifikasi: poll pertama hanya mengambil id terakhir, berikutnya mengirim alarm baru beserta lokasinya', function () {
    MonitorAlert::query()->create(['exam_schedule_id' => $this->s1->id, 'exam_attempt_id' => $this->attA->id, 'kind' => 'locked', 'message' => 'Ani terkunci']);
    $url = route('api.monitor.center');
    $init = $this->actingAs(staff())->getJson($url . '?alert_since=-1')->assertOk()->json('alerts');
    expect($init[0]['kind'])->toBe('init');

    MonitorAlert::query()->create(['exam_schedule_id' => $this->s2->id, 'exam_attempt_id' => $this->attB->id, 'kind' => 'locked', 'message' => 'Budi terkunci']);
    $alerts = $this->actingAs(staff())->getJson($url . '?alert_since=' . $init[0]['id'])->json('alerts');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['title'])->toBe('Siswa terkunci')
        ->and($alerts[0]['attempt_id'])->toBe($this->attB->id)
        ->and($alerts[0]['where'])->toContain('XII IPA 2');
});

it('aset Pusat Pantau: komponen Alpine terdaftar dan tanpa alert/confirm bawaan', function () {
    $js = file_get_contents(resource_path('js/admin/monitoring.js'));
    expect($js)->toContain("Alpine.data('monitorCenter'")->toContain('openBulk(')->toContain('QUICK_REASONS')
        ->not->toContain('alert(')->not->toContain('confirm(');
});
