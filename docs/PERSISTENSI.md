# Persistensi — jawaban tidak hilang, koneksi tidak membanjiri server

KITAQ ONLINE menjaga jawaban siswa di **tiga lapis**, dan menjaga database tetap ringan dengan **koneksi persisten**.
Fitur ini lahir dari pengalaman aplikasi CBT PHP murni yang bermasalah saat dipakai ratusan siswa bersamaan.

## 1. Lapis HP siswa (offline-first)
| Mekanisme | Manfaat |
|---|---|
| Setiap ketukan jawaban langsung ditulis ke **localStorage** (sinkron) | Jawaban tetap ada walau browser ditutup paksa, HP restart, atau sinyal hilang |
| Kirim berkelompok ke server + coba ulang dengan jeda bertambah | Sinyal putus-putus tidak membuat jawaban hilang; status "Offline — jawaban aman di HP" |
| **Kirim saat halaman ditutup** (`fetch keepalive` saat `pagehide`/tab disembunyikan) | Jawaban terakhir tetap terkirim walau siswa langsung menutup layar |
| **Penyimpanan persisten** (`navigator.storage.persist()`) | Browser diminta tidak membersihkan data situs otomatis saat memori HP penuh |
| Deteksi memori browser tidak bisa dipakai (mode privat/penuh) | Status merah "Memori HP penuh — jangan tutup halaman" |
| **Lanjut di soal terakhir** (disimpan di HP *dan* server) | Setelah HP restart atau pindah HP (Reset login), siswa tidak kembali ke soal nomor 1 |

## 2. Lapis "Kumpulkan" yang aman
- Jawaban yang masih tertahan di HP **ikut dikirim dalam permintaan "Kumpulkan"** dan disimpan server **sebelum** dinilai.
  Sebelumnya, bila pengiriman terakhir gagal, ujian bisa terkumpul tanpa jawaban itu.
- Saat **waktu habis** tanpa sinyal, HP terus mencoba mengumpulkan tiap 4 detik ("Waktu habis. Menunggu sinyal…").
- Ujian yang dikumpulkan otomatis oleh server tetap memakai jawaban terakhir yang sudah tersimpan.

## 3. Masa tenggang waktu habis (server)
`KITAQ_ANSWER_GRACE_SEC` (default **45 detik**, maks 180):
- Begitu waktu habis, **soal baru tidak bisa dibuka lagi**. Siswa diminta mengumpulkan.
- Selama masa tenggang, server **masih menerima jawaban yang sedang dalam perjalanan** dari HP bersinyal lemah.
- Cron mengumpulkan otomatis dan menutup jadwal **setelah** masa tenggang, bukan tepat di detik ke-0.
- Atur 0 bila ingin sangat ketat. Nilai 30–60 detik cocok untuk sinyal sekolah yang tidak stabil.

## 4. Pengawas melihat jawaban yang belum terkirim
Heartbeat melaporkan jumlah jawaban yang masih tertahan di HP:
- Kartu siswa di **Monitoring** menampilkan "**N jawaban belum terkirim dari HP**".
- Konfirmasi **Tutup paksa**, **Kumpulkan paksa**, dan **Reset login** memberi peringatan bila masih ada jawaban tertahan.
  Minta siswa tetap online sebentar sampai angkanya hilang, baru lanjutkan.

## 5. Koneksi database persisten (`DB_PERSISTENT`)
Tanpa koneksi persisten, **setiap** request (heartbeat tiap 15 dtk, simpan jawaban, polling monitoring) membuka
koneksi MySQL baru lalu menutupnya. Dengan 300 siswa, itu ribuan koneksi baru per menit. Di shared hosting, ini
memicu error seperti `Too many connections`, `max_user_connections`, atau batas koneksi per jam, dan server terasa
lambat. Gejala ini yang dialami aplikasi PHP murni sebelumnya.

Dengan `DB_PERSISTENT=true`, proses PHP **memakai ulang** koneksi yang sudah terbuka. Jumlah koneksi menjadi kira-kira
sebanyak proses PHP di hosting dan stabil, tidak lagi naik-turun mengikuti jumlah request.

**Mengaktifkan (Hostinger):**
```
# di .env server
DB_PERSISTENT=true
```
lalu jalankan `php artisan optimize:clear && php artisan optimize`.

**Memantau:** Admin → **Kesehatan Sistem** menampilkan status "Koneksi database persisten" dan, bila hosting mengizinkan,
"N dari M koneksi terpakai" (merah bila ≥ 80%).

**Kapan mematikan:** bila Kesehatan Sistem menunjukkan koneksi terpakai mendekati batas terus-menerus padahal sedang
tidak ada ujian, atau hosting meminta mematikannya. Set `DB_PERSISTENT=false`, lalu `optimize:clear` dan `optimize`.

Catatan teknis: transaksi yang tertinggal saat skrip berhenti di-rollback otomatis oleh PDO di akhir request. Laravel
menyetel ulang zona waktu dan mode SQL setiap request, jadi koneksi yang dipakai ulang tetap konsisten.
