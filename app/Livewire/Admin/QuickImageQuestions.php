<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\WithToast;
use App\Models\ActivityLog;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\Questions\ImageOptimizer;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Soal Gambar Cepat: unggah banyak screenshot soal utuh sekaligus (mis. dari PDF/Word berisi rumus),
 * satu gambar = satu soal Pilihan Ganda dengan opsi label A–E (pilihan jawaban ada di dalam gambar).
 * Guru tinggal mengklik kunci tiap soal lalu menyimpan semuanya sekaligus.
 */
#[Title('Soal Gambar Cepat')]
class QuickImageQuestions extends Component
{
    use WithFileUploads, WithToast;

    public const MAX_ITEMS = 60;

    public QuestionBank $bank;

    /** Berkas yang baru dipilih (diproses lalu dikosongkan). */
    public $uploads = [];

    /** @var list<array{path:string,name:string,key:string}> */
    public array $items = [];

    public int $optionCount = 5;   // 4 = A–D, 5 = A–E
    public string $weight = '1';
    public string $difficulty = '';
    public string $package = '';

    public function mount(QuestionBank $bank): void
    {
        abort_unless($bank->canBeManagedBy(auth()->user()), 403);
        $this->bank = $bank;
    }

    /** Gambar baru ditambahkan ke daftar, diurutkan alami berdasarkan nama berkas (soal1, soal2, … soal10). */
    public function updatedUploads(): void
    {
        $files = array_values(array_filter((array) $this->uploads));
        if (! $files) {
            return;
        }
        $room = self::MAX_ITEMS - count($this->items);
        $this->validate([
            'uploads' => ['array', 'max:' . max(1, $room)],
            'uploads.*' => ['image', 'max:4096'],
        ], ['uploads.max' => 'Maksimal ' . self::MAX_ITEMS . ' gambar per sekali simpan.'], ['uploads.*' => 'gambar soal']);

        usort($files, fn ($a, $b) => strnatcasecmp((string) $a->getClientOriginalName(), (string) $b->getClientOriginalName()));
        $optimizer = app(ImageOptimizer::class);
        foreach ($files as $f) {
            $this->items[] = ['path' => $optimizer->storeUpload($f), 'name' => (string) $f->getClientOriginalName(), 'key' => ''];
        }
        $this->uploads = [];
    }

    public function setKey(int $i, string $key): void
    {
        if (isset($this->items[$i]) && in_array($key, $this->letters(), true)) {
            $this->items[$i]['key'] = $this->items[$i]['key'] === $key ? '' : $key;
        }
    }

    public function remove(int $i): void
    {
        array_splice($this->items, $i, 1);
    }

    public function move(int $i, int $dir): void
    {
        $j = $i + $dir;
        if (isset($this->items[$i], $this->items[$j])) {
            [$this->items[$i], $this->items[$j]] = [$this->items[$j], $this->items[$i]];
        }
    }

    public function updatedOptionCount(): void
    {
        $this->optionCount = in_array((int) $this->optionCount, [4, 5], true) ? (int) $this->optionCount : 5;
        foreach ($this->items as &$it) {
            if ($it['key'] !== '' && ! in_array($it['key'], $this->letters(), true)) {
                $it['key'] = '';   // kunci E tidak berlaku lagi bila opsi hanya A–D
            }
        }
        unset($it);
    }

    /** @return list<string> */
    public function letters(): array
    {
        return array_slice(['A', 'B', 'C', 'D', 'E'], 0, $this->optionCount === 4 ? 4 : 5);
    }

    public function save(): void
    {
        $this->validate([
            'items' => ['required', 'array', 'min:1', 'max:' . self::MAX_ITEMS],
            'weight' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'difficulty' => ['nullable', 'in:mudah,sedang,sulit'],
            'package' => ['nullable', 'in:A,B,C'],
            'optionCount' => ['required', 'in:4,5'],
        ], ['items.required' => 'Unggah minimal satu gambar soal.'], ['weight' => 'bobot']);

        $missing = array_keys(array_filter($this->items, fn ($it) => ! in_array($it['key'], $this->letters(), true)));
        if ($missing) {
            $this->addError('items', 'Kunci belum dipilih untuk soal nomor ' . implode(', ', array_map(fn ($i) => $i + 1, $missing)) . '.');

            return;
        }

        $letters = $this->letters();
        $created = 0;
        DB::transaction(function () use ($letters, &$created) {
            $pos = (int) $this->bank->questions()->max('position');
            foreach ($this->items as $it) {
                $q = Question::query()->create([
                    'question_bank_id' => $this->bank->id,
                    'type' => 'pg',
                    'content' => '',
                    'image' => $it['path'],
                    'answer_key' => $it['key'],
                    'weight' => (float) $this->weight,
                    'difficulty' => $this->difficulty ?: null,
                    'package' => $this->package ?: null,
                    'position' => ++$pos,
                ]);
                foreach ($letters as $p => $l) {
                    $q->options()->create(['key' => $l, 'content' => '', 'image' => null, 'position' => $p]);
                }
                $created++;
            }
        });
        ActivityLog::record('question_created', "Soal gambar cepat: {$created} soal PG ditambahkan ke {$this->bank->name}", $this->bank);
        $this->items = [];
        $this->toast('success', "{$created} soal gambar tersimpan");
        $this->redirectRoute('admin.banks.show', ['bank' => $this->bank]);
    }

    public function render()
    {
        return view('livewire.admin.quick-image-questions', [
            'letters' => $this->letters(),
            'keyed' => count(array_filter($this->items, fn ($it) => in_array($it['key'], $this->letters(), true))),
        ]);
    }
}
