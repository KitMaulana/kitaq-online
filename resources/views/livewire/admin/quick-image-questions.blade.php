<div x-data="imagePasteMany('uploads')" x-on:paste.window="onPaste($event)">
    <x-ui.page-header title="Soal Gambar Cepat" :subtitle="$bank->name . ' · satu gambar = satu soal Pilihan Ganda'" :crumbs="['Bank Soal' => route('admin.banks'), $bank->name => route('admin.banks.show', $bank), 'Soal Gambar Cepat']">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.banks.show', $bank)">Batal</x-ui.button>
            <x-ui.button icon="save" wire:click="save" loading="save" :disabled="! count($items)">Simpan {{ count($items) ?: '' }} soal</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.alert tone="info">
        Cocok untuk soal hitungan/rumus yang dibuat di Word atau PDF: potong (screenshot) tiap soal <b>beserta pilihan A–E-nya</b>, lalu unggah sekaligus di sini.
        Siswa menjawab dengan mengetuk huruf A–E di bawah gambar dan bisa memperbesar gambar di HP.
        Gambar diurutkan sesuai nama berkas (soal1, soal2, … soal10) dan bisa digeser.
    </x-ui.alert>

    <div class="grid g-2b" style="align-items:start">
        <x-ui.card title="1. Unggah gambar soal">
            <div x-on:dragover.prevent="over = true" x-on:dragleave="over = false" x-on:drop.prevent="onDrop($event)" :class="over && 'paste-over'" style="border-radius:14px">
                <x-ui.file-drop wire:model="uploads" accept="image/*" :multiple="true" label="Seret banyak gambar ke sini atau klik untuk memilih" hint="PNG/JPG/WebP, maks 4 MB per gambar, maks {{ \App\Livewire\Admin\QuickImageQuestions::MAX_ITEMS }} gambar · bisa juga tempel (Ctrl+V) screenshot di halaman ini" />
            </div>
            <span class="muted text-sm" x-show="busy" x-cloak><span class="spin"></span> Mengunggah…</span>
            @error('uploads')<span class="error">{{ $message }}</span>@enderror
            @error('uploads.*')<span class="error">{{ $message }}</span>@enderror
        </x-ui.card>
        <x-ui.card title="2. Pengaturan untuk semua soal">
            <div class="form-grid">
                <x-ui.select wire:model.live="optionCount" label="Jumlah pilihan" :options="['5' => '5 pilihan (A–E)', '4' => '4 pilihan (A–D)']" />
                <x-ui.input wire:model="weight" type="number" step="0.5" min="0.5" label="Bobot tiap soal" />
                <x-ui.select wire:model="difficulty" label="Tingkat kesukaran" :options="['mudah' => 'Mudah', 'sedang' => 'Sedang', 'sulit' => 'Sulit']" placeholder="—" />
                <x-ui.select wire:model="package" label="Paket soal" :options="['A' => 'Paket A', 'B' => 'Paket B', 'C' => 'Paket C']" placeholder="Semua paket" />
            </div>
        </x-ui.card>
    </div>

    <x-ui.card :padding="false" class="mt-4">
        <div class="card-head">
            <div><h2>3. Pilih kunci tiap soal</h2><p>{{ $keyed }} dari {{ count($items) }} soal sudah berkunci. Klik huruf untuk memilih, klik lagi untuk membatalkan.</p></div>
        </div>
        @error('items')<div class="px-4"><x-ui.alert tone="danger">{{ $message }}</x-ui.alert></div>@enderror
        @if (count($items))
            <div class="qi-grid">
                @foreach ($items as $i => $it)
                    <div class="qi-card {{ $it['key'] ? 'done' : '' }}" wire:key="qi-{{ $i }}-{{ md5($it['path']) }}">
                        <div class="qi-head">
                            <b>Soal {{ $i + 1 }}</b>
                            <span class="muted text-xs truncate" title="{{ $it['name'] }}">{{ $it['name'] }}</span>
                            <div class="flex gap-1" style="margin-left:auto">
                                <button type="button" class="icon-btn" aria-label="Geser ke atas" wire:click="move({{ $i }}, -1)" @disabled($i === 0)><x-ui.icon name="chev" size="sm" style="transform:rotate(-90deg)" /></button>
                                <button type="button" class="icon-btn" aria-label="Geser ke bawah" wire:click="move({{ $i }}, 1)" @disabled($i === count($items) - 1)><x-ui.icon name="chev" size="sm" style="transform:rotate(90deg)" /></button>
                                <button type="button" class="icon-btn" aria-label="Hapus" wire:click="remove({{ $i }})"><x-ui.icon name="trash" size="sm" /></button>
                            </div>
                        </div>
                        <a href="{{ \App\Services\Questions\ImageOptimizer::adminUrl($it['path']) }}" target="_blank" class="qi-img" title="Lihat ukuran penuh"><img src="{{ \App\Services\Questions\ImageOptimizer::adminUrl($it['path']) }}" alt="Soal {{ $i + 1 }}"></a>
                        <div class="qi-keys" role="radiogroup" aria-label="Kunci soal {{ $i + 1 }}">
                            <span class="muted text-xs">Kunci:</span>
                            @foreach ($letters as $l)
                                <button type="button" role="radio" aria-checked="{{ $it['key'] === $l ? 'true' : 'false' }}" class="{{ $it['key'] === $l ? 'on' : '' }}" wire:click="setKey({{ $i }}, '{{ $l }}')">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <x-ui.empty-state icon="image" title="Belum ada gambar" text="Unggah atau tempel screenshot soal di langkah 1." />
        @endif
    </x-ui.card>
</div>
