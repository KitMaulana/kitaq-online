<?php

use App\Livewire\Admin\QuestionEditor;
use App\Livewire\Admin\QuickImageQuestions;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Subject;
use App\Services\Questions\QuestionImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/*
| Soal & opsi bergambar: soal gambar utuh (opsi label A–E), unggah gambar opsi sekaligus, Soal Gambar Cepat,
| pencocokan gambar otomatis di import ZIP, dan perbesar gambar di ruang ujian.
*/

function pngBytes(): string
{
    return file_get_contents(base_path('public/icons/icon-72.png'));
}

/** @param list<array<string,mixed>> $rows */
function soalXlsx(array $rows): string
{
    $cols = ['no', 'tipe', 'soal', 'gambar_soal', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'gambar_a', 'gambar_b', 'gambar_c', 'gambar_d', 'gambar_e', 'kunci', 'bobot', 'jumlah_opsi'];
    $out = tempnam(sys_get_temp_dir(), 'kqi') . '.xlsx';
    $w = new Writer();
    $w->openToFile($out);
    $w->getCurrentSheet()->setName('soal');
    $w->addRow(Row::fromValues($cols));
    foreach ($rows as $r) {
        $w->addRow(Row::fromValues(array_map(fn ($c) => $r[$c] ?? '', $cols)));
    }
    $w->close();

    return $out;
}

/** @param list<string> $names */
function gambarZip(array $names): string
{
    $path = tempnam(sys_get_temp_dir(), 'kqz') . '.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE);
    foreach ($names as $n) {
        $zip->addFromString($n, pngBytes());
    }
    $zip->close();

    return $path;
}

beforeEach(function () {
    Storage::fake('local');
    $this->subject = Subject::query()->create(['code' => 'MTK', 'name' => 'Matematika']);
    $this->bank = QuestionBank::query()->create(['subject_id' => $this->subject->id, 'name' => 'Bank MTK']);
    $this->actingAs(staff());
});

/* ---------- Import Excel + ZIP ---------- */

it('import mencocokkan gambar soal & opsi otomatis dari nama berkas ZIP tanpa mengetik nama di Excel', function () {
    $xlsx = soalXlsx([
        ['no' => 1, 'tipe' => 'PG', 'soal' => 'Nilai $\\frac{1}{2}+\\frac{1}{3}$ adalah …', 'kunci' => 'B'],
    ]);
    $zip = gambarZip(['1.png', '1A.PNG', '1_b.png', '1-c.png', '1d.png', '1e.png']);

    $res = app(QuestionImporter::class)->analyze($xlsx, $zip);
    expect($res['rows'][0]['errors'])->toBe([])
        ->and($res['rows'][0]['data']['image'])->toBe('1.png')
        ->and(array_column($res['rows'][0]['data']['options'], 'image'))->toBe(['1a.png', '1_b.png', '1-c.png', '1d.png', '1e.png']);

    expect(app(QuestionImporter::class)->import($this->bank, $res['rows'], $res['stimuli'], $zip))->toBe(1);
    $q = Question::query()->with('options')->firstOrFail();
    expect($q->image)->not->toBeNull()
        ->and($q->options)->toHaveCount(5)
        ->and($q->options->every(fn ($o) => $o->image !== null))->toBeTrue()
        ->and($q->answer_key)->toBe('B');
});

it('import soal gambar utuh: tanpa teks opsi → opsi label sesuai jumlah_opsi', function () {
    $xlsx = soalXlsx([
        ['no' => 7, 'tipe' => 'PG', 'soal' => '', 'kunci' => 'C', 'jumlah_opsi' => 4],
    ]);
    $zip = gambarZip(['soal7.png']);

    $res = app(QuestionImporter::class)->analyze($xlsx, $zip);
    $row = $res['rows'][0];
    expect($row['errors'])->toBe([])
        ->and(array_keys($row['data']['options']))->toBe(['A', 'B', 'C', 'D'])
        ->and(implode(' ', $row['warnings']))->toContain('label A–D');

    app(QuestionImporter::class)->import($this->bank, $res['rows'], $res['stimuli'], $zip);
    $q = Question::query()->with('options')->firstOrFail();
    expect($q->options->pluck('key')->all())->toBe(['A', 'B', 'C', 'D'])
        ->and($q->options->every(fn ($o) => $o->content === '' && $o->image === null))->toBeTrue();
});

it('import tetap menolak soal PG tanpa opsi dan tanpa gambar', function () {
    $res = app(QuestionImporter::class)->analyze(soalXlsx([['no' => 1, 'tipe' => 'PG', 'soal' => 'Teks saja', 'kunci' => 'A']]), null);
    expect(implode(' ', $res['rows'][0]['errors']))->toContain('Minimal 2 opsi');
});

/* ---------- Editor soal ---------- */

it('editor menerima soal gambar utuh dengan opsi label kosong, dan tetap menolak tanpa gambar', function () {
    Livewire::test(QuestionEditor::class, ['bank' => $this->bank])
        ->set('type', 'pg')->set('keyPg', 'B')->set('content', '<p>Teks</p>')
        ->call('save')->assertHasErrors('options');

    Livewire::test(QuestionEditor::class, ['bank' => $this->bank])
        ->set('type', 'pg')
        ->set('imageUpload', UploadedFile::fake()->createWithContent('soal.png', pngBytes()))
        ->set('keyPg', 'B')
        ->call('save')->assertHasNoErrors();

    $q = Question::query()->with('options')->firstOrFail();
    expect($q->image)->not->toBeNull()->and($q->options)->toHaveCount(5)->and($q->answer_key)->toBe('B');
});

it('unggah gambar opsi sekaligus dipasang ke A, B, C sesuai urutan nama berkas', function () {
    $c = Livewire::test(QuestionEditor::class, ['bank' => $this->bank])
        ->set('type', 'pg')
        ->set('bulkOptionUploads', [
            UploadedFile::fake()->createWithContent('opsi_c.png', pngBytes()),
            UploadedFile::fake()->createWithContent('opsi_a.png', pngBytes()),
            UploadedFile::fake()->createWithContent('opsi_b.png', pngBytes()),
        ])->assertHasNoErrors();

    $opts = $c->get('options');
    expect($opts[0]['image'])->not->toBeNull()->and($opts[1]['image'])->not->toBeNull()->and($opts[2]['image'])->not->toBeNull()
        ->and($opts[3]['image'])->toBeNull()
        ->and($c->get('bulkOptionUploads'))->toBe([]);

    $c->set('content', '<p>Pilih gambar yang benar</p>')->set('options.3.content', 'Bukan semuanya')->set('options.4.content', 'Tidak tahu')
        ->set('keyPg', 'A')->call('save')->assertHasNoErrors();
    expect(Question::query()->first()->options()->whereNotNull('image')->count())->toBe(3);
});

it('unggah gambar opsi sekaligus menambah opsi bila gambar lebih banyak (maks 8)', function () {
    $files = array_map(fn ($i) => UploadedFile::fake()->createWithContent("g{$i}.png", pngBytes()), range(1, 7));
    $c = Livewire::test(QuestionEditor::class, ['bank' => $this->bank])->set('type', 'pg')->set('bulkOptionUploads', $files);
    expect($c->get('options'))->toHaveCount(7)->and(array_column($c->get('options'), 'key'))->toBe(['A', 'B', 'C', 'D', 'E', 'F', 'G']);
});

/* ---------- Soal Gambar Cepat ---------- */

it('Soal Gambar Cepat: unggah banyak, urut alami, wajib kunci, simpan sebagai PG berlabel', function () {
    $this->get(route('admin.banks.show', $this->bank))->assertOk()->assertSee('Soal Gambar Cepat');
    $this->get(route('admin.banks.quick-images', $this->bank))->assertOk()->assertSee('Pilih kunci tiap soal');

    $c = Livewire::test(QuickImageQuestions::class, ['bank' => $this->bank])
        ->set('uploads', [
            UploadedFile::fake()->createWithContent('soal10.png', pngBytes()),
            UploadedFile::fake()->createWithContent('soal2.png', pngBytes()),
            UploadedFile::fake()->createWithContent('soal1.png', pngBytes()),
        ]);
    expect(array_column($c->get('items'), 'name'))->toBe(['soal1.png', 'soal2.png', 'soal10.png']);

    $c->call('setKey', 0, 'A')->call('setKey', 1, 'E')->call('save')->assertHasErrors('items');
    expect(Question::query()->count())->toBe(0);

    // 4 pilihan → kunci E pada soal 2 dibatalkan otomatis
    $c->set('optionCount', 4);
    expect($c->get('items')[1]['key'])->toBe('');

    $c->call('setKey', 1, 'D')->call('setKey', 2, 'B')->set('weight', '2')->call('save')
        ->assertHasNoErrors()->assertRedirect(route('admin.banks.show', $this->bank));

    $qs = Question::query()->with('options')->orderBy('position')->get();
    expect($qs)->toHaveCount(3)
        ->and($qs->pluck('answer_key')->all())->toBe(['A', 'D', 'B'])
        ->and($qs->every(fn ($q) => $q->type === 'pg' && $q->image && (float) $q->weight === 2.0))->toBeTrue()
        ->and($qs[0]->options->pluck('key')->all())->toBe(['A', 'B', 'C', 'D']);
});

it('Soal Gambar Cepat hanya untuk pengelola bank soal', function () {
    $other = Subject::query()->create(['code' => 'FIS', 'name' => 'Fisika']);
    $bank = QuestionBank::query()->create(['subject_id' => $other->id, 'name' => 'Bank FIS']);
    $this->actingAs(staff('guru'))->get(route('admin.banks.quick-images', $bank))->assertForbidden();
});

/* ---------- Ruang ujian ---------- */

it('ruang ujian punya penampil perbesar gambar tanpa field input', function () {
    $schedule = examSchedule();
    startedAttempt($this, $schedule);
    $html = $this->get("/ujian/{$schedule->id}/kerjakan")->assertOk()->getContent();
    expect($html)->toContain('id="kq-zoom"')->toContain('id="kq-zoom-in"')->not->toMatch('/<input\b/i');

    $js = file_get_contents(resource_path('js/exam/exam-app.js'));
    expect($js)->toContain('function zoomButton(src, inside = false)')->toContain('attachZoom($(\'#kq-qimg\'), q.image)');
    $css = file_get_contents(resource_path('css/exam.css'));
    preg_match('/\.kq-zoom \{[^}]*z-index:\s*(\d+)/', $css, $z);
    preg_match('/\.kq-watermark \{[^}]*z-index:\s*(\d+)/', $css, $wm);
    expect((int) $z[1])->toBeLessThan((int) $wm[1]);   // gambar diperbesar tetap ber-watermark
});
