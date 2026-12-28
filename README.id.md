<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <b>Bahasa Indonesia</b> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# LinkHop · Pemendek tautan, kode QR & analitik klik

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-id-dark.webp"><img src="docs/readme/hero-id-light.webp" alt="LinkHop · Pemendek Tautan HOP" width="100%"></picture></p>

<p align="center"><b>Pendekkan tautan, hitung setiap klik, analisis pengunjung berdasarkan negara dan perangkat, serta lindungi mereka dengan deteksi ancaman otomatis.</b></p>

<p align="center">
  <a href="https://link.hel.ink">link.hel.ink</a> ·
  <a href="#run">Pasang sendiri</a> ·
  <a href="#features">Fitur</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#family">Keluarga HOP</a>
</p>

---

Pasang dengan satu perintah (memeriksa komputermu dulu, hanya bertanya beberapa hal, dan bisa memasang hub HOP ID sekalian):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

Dari hasil clone: `./install.sh` · perbarui: `./update.sh` · hapus: `./uninstall.sh`. Tambahkan `--yes` untuk memakai semua nilai bawaan; `--help` menampilkan opsinya.

## Pemendek Tautan HOP

Pemendek tautan dengan slug kustom, kode QR, analitik klik, dan pemeriksaan tautan. Alamat IP pengunjung tidak disimpan bersama klik. Bagian dari keluarga HOP.

<a id="features"></a>

## Fitur Utama

Beranda menghadirkan kembali pulau dan kelinci 3D interaktif. Gerakkan penunjuk atau sentuh pulau, pilih skenario berbagi dan kata sandi, atau jeda gerakan. Tur dengan gulir dan tombol menyediakan demo slug, perlindungan kata sandi, dan analitik lokal tanpa membuat data. Pemendek tautan sungguhan tetap tersedia di atas, dengan dukungan ponsel dan pengurangan gerakan.

- **Tautan pendek**: Slug pilihanmu atau acak, di hel.ink/l/{slug}. Tanpa akun pun bisa: tautan tamu bertahan paling lama 30 hari.
- **Kode QR**: Kode QR untuk setiap tautan, dalam PNG, SVG, atau JPG. Tujuannya bisa kamu ganti nanti, kode yang sudah dicetak tetap berfungsi.
- **Analitik klik**: Lihat dari mana klik datang: negara (GeoIP), perangkat, peramban, sistem operasi, dan perujuk. Pilih 24 jam, 7 atau 30 hari, atau tanggal sendiri dalam 30 hari terakhir.
- **Pemeriksaan ancaman otomatis**: Tujuan tautan diperiksa dengan hop/safety dan daftar domain terblokir bersama, dan tautan yang mengarah ke tautan pendek lain ditolak.
- **Pengaturan tautan**: Tanggal mulai dan berakhir, batas klik, kata sandi, dan alamat cadangan. Aturan mengirim pengunjung ke alamat lain menurut negara, bahasa, perangkat, atau peramban, atau membagi mereka ke beberapa halaman.
- **Folder dan tag**: Simpan tautan dalam folder dan beri tag. Pilih beberapa tautan sekaligus untuk memindahkannya ke folder, menambahkan tag, atau menyalakan dan mematikannya dalam satu langkah.
- **Sekali masuk dengan HOP ID**: Masuk sekali dengan HOP ID. Akun yang sama berlaku di semua aplikasi HOP.
- **REST API untuk pengembang**: Buat, lihat, dan hapus tautan dengan token berlingkup. Webhook bertanda tangan memberi tahu servermu saat tautan berubah.

Fitur lain (aturan, tautan toko aplikasi, nomor WhatsApp, impor CSV, webhook) ada di [README](README.md#features) berbahasa Inggris.

<a id="run"></a>

## Pasang LinkHop sendiri

LinkHop berjalan di atas infrastruktur PHP dan Laravel modern standar.

```bash
git clone https://github.com/navi-crwn/LinkHop.git
cd LinkHop
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

<a id="faq"></a>

## Pertanyaan yang sering diajukan

**Apa yang terjadi pada halaman link-in-bio?**
Halaman bio dibuat di BioHop (bio.hel.ink), aplikasi terpisah dengan akun yang sama. Alamatnya, hel.ink/b/ dan sebuah nama, tetap sama.

**Bisakah saya memakai slug kustom?**
Bisa, dengan atau tanpa akun, selama slug itu masih kosong dan diperbolehkan. Kalau kamu menghapus tautan, namanya ditahan untukmu selama 90 hari.

**Bagaimana pelacakan klik menjaga privasi?**
Klik disimpan tanpa alamat IP, dan rinciannya dihapus setelah 30 hari. Alamat itu tidak dikirim ke layanan pencarian luar kecuali pemilik server menyalakannya. Tanpa layanan itu, lebih sedikit kunjungan yang dikenali sebagai VPN atau proxy.

**Apakah LinkHop gratis dan open source?**
Ya, LinkHop dirilis di bawah lisensi MIT yang bebas untuk digunakan dan dihosting mandiri oleh siapa saja.

**Bisakah saya memendekkan tautan catatan NoteHop yang terenkripsi?**
Tidak. Kunci catatan terenkripsi adalah bagian tautannya setelah `#`, dan tautan pendek akan menyimpannya di server, jadi LinkHop menolak tautan seperti ini: bagikan tautan NoteHop apa adanya (tombol bagikannya sudah memberi alamat pendek).

<a id="family"></a>

## Hosting sendiri

<!-- self-hosting:start -->
Semua yang dibutuhkan LinkHop ada di repositori publik: tanpa repositori privat, tanpa token, dan tanpa akun hel.ink. Rinciannya ada di panduan keluarga: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (bahasa Inggris).

| Komponen | Untuk LinkHop | Fungsinya |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | **Wajib**: akun disimpan di sana, dalam database yang sama | Akun dan proses masuk untuk semua aplikasi |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Dipasang oleh `composer install` dari GitHub publik | Kode PHP bersama: proses masuk, antarmuka, keamanan tautan |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opsional, tetapi halaman admin LinkHop ada di sana | Panel admin untuk seluruh keluarga; butuh hub |
| Font dan ubin keluarga | Tidak perlu dipasang: dimuat dari `hel.ink/hop-assets` | Tanpa hel.ink: font sistem, tanpa ubin melayang |

- **Urutan pemasangan**: [hub](https://github.com/navi-crwn/HEL.ink) dulu, lalu LinkHop. `./install.sh --hub new` memasang keduanya.
- **Pengaturan minimum**: `APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (sama dengan hub), `DB_*` (database hub), `HOP_TRUSTED_HOSTS` (nama host-mu); dengan Imperium: `HOP_CONTROL_URL`.
- **Jalankan terus**: `php artisan queue:work` (menghitung klik, mengirim email) dan `php artisan schedule:work` (menghapus rincian klik setelah 30 hari, tautan tamu lama, pemeriksaan keamanan ulang, backup setiap malam). Sebagai ganti yang kedua, pakai cron: `* * * * * cd /path/to/LinkHop && php artisan schedule:run`.
- **Sendiri atau dalam keluarga**: LinkHop tidak berjalan tanpa hub. Dalam keluarga, ia berbagi database dan `HOP_SSO_SECRET` dengan hub.
- **Tanpa Imperium**: `/admin` hanya menampilkan pemberitahuan. Kelola akun di halaman admin milik hub, dan gunakan API bertanda tangan `/api/hop/*` dan perintah artisan.
<!-- self-hosting:end -->

## Keluarga HOP

LinkHop adalah bagian dari keluarga aplikasi web open-source HOP yang dapat dipasang mandiri.

| Aplikasi | Alamat langsung | Kode | Kegunaan |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | Portal akun, login HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | repo ini | Pemendek tautan, kode QR & analitik |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Halaman link-in-bio dan tema |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hosting gambar dan media |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Catatan privat terenkripsi klien |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Konversi berkas di peramban; tidak ada yang diunggah |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Buat QR pembayaran dan bagi tagihan; tidak ada yang keluar dari peramban |

<a id="security"></a>

## Bantuan & Dukungan

Menemukan bug atau butuh bantuan? Buka isu di <a href="https://github.com/navi-crwn/LinkHop/issues">GitHub Issues</a>  atau kirimkan pull request.

---

<p align="center"><sub>LinkHop · bagian dari keluarga HOP · <a href="https://link.hel.ink">link.hel.ink</a></sub></p>
