Project AI di Fenomena

Goal:
-> Analisis fenomena melalui growth, dimana agent ai akan melabeli suatu fenomena berdasarkan nilai growthnya. 
Contoh I:
Growth = 6,97%
Fenomena = Lapangan Usaha ini mengalami kenaikan dibandingkan triwulan lalu disebabkan oleh naiknya permintaan khususnya karena adanya perayaan hari raya di-seluruh desa.

Hasil analisis: Selaras - Naik
[note] Hasil analisis mungkin bisa didiskusikan, kamu bisa memberikan opsi hasil analisis yang lebih baik jika ada.

Contoh II:
Growth = 6,97%
Fenomena = Lapangan Usaha ini mengalami penurunan dibandingkan triwulan yang sama tahun lalu dikarenakan tidak adanya permintaan produksi.

Hasil analisis: Tidak Selaras - Naik

Pola Result:
[Hasil analisis agent ai antara fenomena dengan growth] - [angka growth positif -> Naik, angka growth negatif -> Turun]

Catch:
1. Growth -> 0 dan Fenomena Kosong; Data pada lapangan usaha/komponen tersebut memang kosong. bisa diberi result = 'Tidak ada Fenomena'
2. Growth ada <> 0, namun fenomena tidak jelas
contoh:
growth = 6,97%
fenomena = hasil produksi emas menurun tinggi, namun harga penjualan sangat tinggi dibandingkan penurunannya.
-> kemungkinan hasil analisis tidak jelas, jadi klasifikasinya tidak masuk ke Selaras/Tidak Selaras
-> aku menyarankan membuat klasifikasi baru = 'Ambigu'
[note] beri saran jika ada masukan yang lebih baik

Itu adalah tujuan projeknya.

Frontend:
Buat children baru dari Fenomena, letakkan di bawah "Monitoring Fenomena", 
nama menunya adalah:

"Orchestra"
Isinya adalah tampilan fenomena seperti entri fenomena lapangan usaha/pengeluaran.
untuk filteringnya agak berbeda:
kalo di menu entri fenomena, filtering dimulai dari:
KBLI -> Tahun -> Triwulan -> Kabupaten/Kota

Namun, aku ingin untuk Lapangan Usaha (lapus) atau Pengeluaran (peng) ada di dalam satu menu yang sama, "Orchestra" sehingga filtering akan menjadi:
Jenis PDRB -> KBLI -> Tahun -> Triwulan -> Putaran -> Kabupaten/Kota
[note] jika menurutmu lebih baik terpisah, maka buat seperti itu

Jangan lupa bahwa beberapa pemanggilan filter ada fetch nya, jadi kamu bisa cek fetchnya dari page lain.
PDRB tidak fetch
KBLI akan fetch tahun
tahun akan fetch triwulan 
triwulan akan fetch -> putaran
bisa cek dari page lain.

Jika masih menggunakan 1 halaman maka nanti untuk komponen PDRB nya bisa memanggil sesuai dengan jenis PDRB yang terpilih,
jika PDRB lapus maka akan memanggil komponen lapus, 
jika PDRB peng maka akan memanggil komponen peng,

2 komponen tersebut bisa dicek di: fenomena/lapus.vue -> LapusFenomenaCodedTable.vue atau fenomena/peng.vue PengFenomenaCodedTable.vue

Disini adalah bagian yang rumitnya:
isi dari tabel pemeriksaan/analisis ini (akan kusebut tabel orchestra) yaitu
Komponen | Pertumbuhan | Nilai Pertumbuhan | Fenomena | Hasil Analisis | Rekomendasi

Komponen akan muncul sesuai dengan jenis PDRB dan KBLI,
Pertumbuhan akan muncul sesuai dengan angka putaran beberapa,
Fenomena diambil sesuai dengan fenomena pada triwulan yang dipilih

Hasil Analisis dan Rekomendasi berisi kosong, dia tidak disimpan di cache
Hasil Analisis adalah yang kita bahas di atas terkait proses olah fenomena dan growth
Untuk Rekomendasi aku ingin bahas [discuss], tapi menurutku bisa berisi misal ambigu -> tolong buat lebih jelas dengan memaparkan bahwa lapangan usaha/komponen ini itu naik/turun di awal

terkait frontend lain:
Sidebar tutup ketika membuka orchestra, karena atributnya sepertinya panjang.
Terkait penyimpanan, aku bingung apakah hasil analisis itu disimpan di database atau tidak, menurutmu gimana? [discuss]

Frontend: xampp/htdocs/karlota-nuxt
Backend: laragon/www/karlota-webbps
GOOGLE_GEMINI_API_KEY: [dipindahkan ke .env sebagai GEMINI_API_KEY]


PERBAIKAN:
1. [discuss] kalo setiap user per wilayah (15 wilayah) + 1 provinsi mengerjakan 15 wilayah (30x), dan melakukan advanced analisis, apakah tokennya akan limit?
2. Menurutku, analisa AI nya langsung advanced aja. langsung cek kesesuaian, dan berikan saran yang advanced. Namun, jika sudah Selaras dan cocok, maka tidak perlu diberikan Rekomendasi. Kondisi sekarang meskipun sudah selaras, kalo menggunakan Advanced maka akan ditulis Rekomendasinya (sudah sesuai QtoQ bla bla bla, tidak perlu)
3. [discuss] apakah menurutmu, jika fenomena ditulis: Lapangan Usaha ini naik pada triwulan ini -> akan diberikan hasil analisa Selaras? apakah itu iya? atau tidak aneh?
4. Jika tokennya aman pada poin 1, buat setidaknya setiap wilayah bisa run 1x all dan admin provinsi bisa juga run per wilayah 1x (nantinya aku mau membuat analisis all kabupaten/kota, tapi itu nanti)


NEXT-STEP:

Aku sebagai admin tim provinsi ingin memeriksa keselarasan seluruh fenomena kabupaten/kota.
Lalu dari hasil analisis, ada skoring yang bisa didapatkan, misal seluruh fenomena itu selaras, maka nilainya 100%
sehingga nanti per kabupaten/kota aku bisa dapat nilai skornya masing-masing

[discuss] Anggap total ada 195 baris, nilai per baris maksimal 1. Kalo dia selaras maka nilainya 1, kalo tidak selaras berarti nilainya 0. Begini:
Selaras -> 1
Tidak Selaras -> 0
Kurang Informatif -> 0.5
Ambigu -> 0.2
Fenomena Kosong -> (ini yang ada angka tapi gak ada fenomena?) 0
Perlu Cek -> 0.2

Dihitung dan dipercentage maka akan dapat nilai maksimal 100%. 

[discuss] Menurutmu, untuk Provinsi, apakah dibuat 1 page baru untuk analisis All, atau ada runner yang akan meload filter 1 1 per kabupaten/kota kemudian melakukan Analisis AI mendapatkan nilai, dan menyimpan nilai, lalu didapatkan tabel summary?
gimana ya baiknya?