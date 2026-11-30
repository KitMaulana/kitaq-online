<?php

use App\Jobs\AutoSubmitExpiredAttempts;
use App\Models\AttemptAnswer;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Services\ScheduleService;

/*
| Persistensi jawaban & koneksi (docs/PERSISTENSI.md).
*/

beforeEach(function () {
    config(['kitaq.persistence.answer_grace_sec' => 45]);
    $this->schedule = examSchedule();
    $this->attempt = startedAttempt($this, $this->schedule);
    $this->isian = Question::query()->where('type', 'isian')->value('id');
});

it('kumpul membawa jawaban tertunda dari HP dan menyimpannya sebelum dinilai', function () {
    $res = $this->postJson("/api/attempts/{$this->attempt->id}/submit", [
        'answers' => [['question_id' => $this->isian, 'answer' => 'Serang', 'flagged' => false, 'rev' => 4]],
    ])->assertOk();

    $res->assertJson(['saved' => [['question_id' => $this->isian, 'rev' => 4]]]);
    $row = AttemptAnswer::query()->where('exam_attempt_id', $this->attempt->id)->where('question_id', $this->isian)->first();
    expect($row->answer)->toBe('Serang')->and($row->rev)->toBe(4)
        ->and($this->attempt->fresh()->status)->toBe('submitted');
});

it('kumpul tanpa jawaban tertunda tetap berjalan seperti biasa', function () {
    $this->postJson("/api/attempts/{$this->attempt->id}/submit")->assertOk()->assertJsonStructure(['redirect']);
    expect($this->attempt->fresh()->status)->toBe('submitted');
});

it('masa tenggang: jawaban yang terlambat beberapa detik tetap diterima, soal baru ditolak tanpa mengumpulkan', function () {
    $this->attempt->forceFill(['deadline_at' => now()->subSeconds(10)])->save();

    $this->postJson("/api/attempts/{$this->attempt->id}/answers", ['answers' => [['question_id' => $this->isian, 'answer' => 'Serang', 'rev' => 1]]])
        ->assertOk()->assertJson(['saved' => [['question_id' => $this->isian, 'rev' => 1]]]);

    $this->getJson("/api/attempts/{$this->attempt->id}/questions/1")->assertStatus(423)->assertJson(['state' => ['status' => 'time_up']]);
    expect($this->attempt->fresh()->status)->not->toBe('submitted');

    $this->postJson("/api/attempts/{$this->attempt->id}/submit", ['answers' => []])->assertOk();
    expect($this->attempt->fresh()->status)->toBe('submitted')
        ->and(AttemptAnswer::query()->where('question_id', $this->isian)->value('answer'))->toBe('Serang');
});

it('setelah masa tenggang: jawaban ditolak dan attempt dikumpulkan otomatis', function () {
    $this->attempt->forceFill(['deadline_at' => now()->subSeconds(60)])->save();

    $this->postJson("/api/attempts/{$this->attempt->id}/answers", ['answers' => [['question_id' => $this->isian, 'answer' => 'Telat', 'rev' => 1]]])
        ->assertStatus(423);
    expect($this->attempt->fresh()->status)->toBe('submitted')
        ->and(AttemptAnswer::query()->where('question_id', $this->isian)->exists())->toBeFalse();
});

it('kumpul setelah masa tenggang tidak menyimpan jawaban terlambat', function () {
    $this->attempt->forceFill(['deadline_at' => now()->subSeconds(60)])->save();
    $this->postJson("/api/attempts/{$this->attempt->id}/submit", ['answers' => [['question_id' => $this->isian, 'answer' => 'Telat', 'rev' => 1]]])
        ->assertOk()->assertJson(['saved' => []]);
    expect(AttemptAnswer::query()->where('question_id', $this->isian)->exists())->toBeFalse();
});

it('kumpul otomatis dari cron menunggu masa tenggang', function () {
    $this->attempt->forceFill(['deadline_at' => now()->subSeconds(10)])->save();
    app()->call([new AutoSubmitExpiredAttempts(), 'handle']);
    expect($this->attempt->fresh()->status)->not->toBe('submitted');

    $this->attempt->forceFill(['deadline_at' => now()->subSeconds(50)])->save();
    app()->call([new AutoSubmitExpiredAttempts(), 'handle']);
    expect($this->attempt->fresh()->status)->toBe('submitted');
});

it('jadwal ditutup otomatis setelah masa tenggang, bukan tepat di jam tutup', function () {
    $this->schedule->forceFill(['closes_at' => now()->subSeconds(10)])->save();
    app(ScheduleService::class)->tick();
    expect($this->schedule->fresh()->status)->toBe('open');

    $this->schedule->forceFill(['closes_at' => now()->subSeconds(50)])->save();
    app(ScheduleService::class)->tick();
    expect($this->schedule->fresh()->status)->toBe('closed')->and($this->attempt->fresh()->status)->toBe('submitted');
});

it('heartbeat menyimpan jumlah jawaban tertunda dan nomor soal terakhir (nomor tak valid diabaikan)', function () {
    $url = "/api/attempts/{$this->attempt->id}/heartbeat";
    $this->postJson($url, ['instance_id' => 'inst-A', 'pending_answers' => 3, 'current_no' => 2])->assertOk();
    $a = $this->attempt->fresh();
    expect($a->pending_answers)->toBe(3)->and($a->last_no)->toBe(2);

    // Heartbeat tidak boleh gagal karena nomor aneh — cukup diabaikan.
    $this->postJson($url, ['instance_id' => 'inst-A', 'pending_answers' => 0, 'current_no' => 999])->assertOk();
    $this->postJson($url, ['instance_id' => 'inst-A', 'pending_answers' => -1])->assertStatus(422);
    $a = $this->attempt->fresh();
    expect($a->pending_answers)->toBe(0)->and($a->last_no)->toBe(2);
});

it('nomor soal di luar jumlah soal attempt tidak disimpan', function () {
    $total = $this->attempt->questionCount();
    $this->postJson("/api/attempts/{$this->attempt->id}/heartbeat", ['instance_id' => 'inst-A', 'current_no' => $total + 1])->assertOk();
    expect($this->attempt->fresh()->last_no)->toBeNull();
});

it('ruang ujian melanjutkan dari soal terakhir yang dibuka', function () {
    $this->attempt->forceFill(['last_no' => 3])->save();
    $this->get("/ujian/{$this->schedule->id}/kerjakan")->assertOk()->assertSee('"startNo":3', false);

    $this->attempt->forceFill(['last_no' => 999])->save();
    $this->get("/ujian/{$this->schedule->id}/kerjakan")->assertOk()->assertSee('"startNo":' . $this->attempt->questionCount(), false);
});

it('monitoring menampilkan jawaban yang belum terkirim per siswa dan totalnya', function () {
    $pengawas = staff('pengawas');
    $this->schedule->supervisors()->attach($pengawas->id);
    $this->postJson("/api/attempts/{$this->attempt->id}/heartbeat", ['instance_id' => 'inst-A', 'pending_answers' => 5])->assertOk();

    $res = $this->actingAs($pengawas)->getJson("/api/monitor/{$this->schedule->id}?since=0&alert_since=-1")->assertOk();
    expect($res->json('cards.0.pending'))->toBe(5)
        ->and($res->json('summary.pending_answers'))->toBe(5)
        ->and($res->json('summary.pending_students'))->toBe(1);
});

it('jawaban tertunda tidak dihitung lagi setelah siswa selesai', function () {
    $this->attempt->forceFill(['pending_answers' => 4])->save();
    $this->postJson("/api/attempts/{$this->attempt->id}/submit")->assertOk();
    $pengawas = staff('pengawas');
    $this->schedule->supervisors()->attach($pengawas->id);

    $res = $this->actingAs($pengawas)->getJson("/api/monitor/{$this->schedule->id}?since=0&alert_since=-1")->assertOk();
    expect($res->json('cards.0.pending'))->toBe(0)->and($res->json('summary.pending_students'))->toBe(0);
});

it('koneksi database persisten diatur lewat DB_PERSISTENT dan tampil di Kesehatan Sistem', function () {
    $opts = require base_path('config/database.php');
    $src = file_get_contents(base_path('config/database.php'));
    expect(substr_count($src, "PDO::ATTR_PERSISTENT => (bool) env('DB_PERSISTENT', false)"))->toBe(2)
        ->and($opts['connections']['mysql'])->toHaveKey('options');

    config(['database.connections.' . config('database.default') . '.options' => [PDO::ATTR_PERSISTENT => true]]);
    expect(\App\Support\SystemHealth::dbPersistent())->toBeTrue();
    config(['database.connections.' . config('database.default') . '.options' => []]);
    expect(\App\Support\SystemHealth::dbPersistent())->toBeFalse();

    $this->actingAs(staff())->get(route('admin.health'))->assertOk()
        ->assertSee('Koneksi database persisten')->assertSee('Masa tenggang jawaban');
});

it('contoh .env produksi mengaktifkan koneksi persisten dan masa tenggang', function () {
    $env = file_get_contents(base_path('.env.example'));
    expect($env)->toContain('DB_PERSISTENT=true')->toContain('KITAQ_ANSWER_GRACE_SEC=45');
});

it('klien ujian: kumpul mengirim jawaban tertunda, keepalive saat halaman ditutup, dan posisi soal disimpan', function () {
    $app = file_get_contents(resource_path('js/exam/exam-app.js'));
    $sync = file_get_contents(resource_path('js/exam/answer-sync.js'));
    expect($app)->toContain('body: JSON.stringify({ answers: sync.entries() })')
        ->toContain("addEventListener('pagehide'")->toContain('heartbeatExtra')->toContain('savePos(q.no)')
        ->toContain("s.status === 'time_up'")
        ->and($sync)->toContain('keepalive: true')->toContain('navigator.storage.persist')
        ->not->toContain('alert(')->not->toContain('confirm(');
});
