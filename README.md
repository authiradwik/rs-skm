# 🏥 RS SKM – Sentra Kesehatan Masyarakat

**Website Sistem Informasi Manajemen Rumah Sakit**

RS SKM (Sentra Kesehatan Masyarakat) merupakan sebuah website sistem informasi rumah sakit yang dikembangkan untuk membantu pengelolaan informasi dan pelayanan rumah sakit secara digital. Website ini menyediakan beberapa layanan dan fitur untuk pasien serta pengelolaan data oleh pihak rumah sakit.

Project ini dibuat sebagai tugas mata kuliah **Web Programming 2**.

---

## 📌 Informasi Project

| Keterangan | Detail |
|---|---|
| Nama Project | RS SKM |
| Nama Instansi | Sentra Kesehatan Masyarakat |
| Jenis Project | Website Sistem Informasi Rumah Sakit |
| Mata Kuliah | Web Programming 2 |
| Bahasa Pemrograman | PHP |
| Database | MariaDB |
| Framework | Native PHP |
| Text Editor | Visual Studio Code |
| Web Server | Apache (XAMPP) |

## ✨ Fitur Website

### 1. Halaman Publik
- Halaman utama website rumah sakit.
- Informasi mengenai rumah sakit.
- Informasi layanan kesehatan.
- Informasi fasilitas dan kamar rumah sakit.
- Informasi kontak rumah sakit.

### 2. Modul Pasien
- Registrasi dan login pasien.
- Pendaftaran layanan kesehatan.
- Informasi dokter dan poliklinik.
- Informasi antrean pemeriksaan.
- Riwayat pemeriksaan.
- Informasi hasil laboratorium.
- Informasi resep obat.
- Informasi tagihan dan pembayaran.
- Pengelolaan profil pasien.

### 3. Modul Admin
- Dashboard administrasi.
- Pengelolaan data pasien.
- Pemantauan laporan rumah sakit.

### 4. Modul Dokter
- Dashboard dokter.
- Pengelolaan pemeriksaan pasien.

### 5. Modul Apoteker
- Dashboard apoteker.
- Pengelolaan data obat.
- Pengelolaan stok obat.
- Pengelolaan resep pasien.

## 🛠️ Teknologi yang Digunakan

- **PHP** – Bahasa pemrograman sisi server.
- **MariaDB** – Sistem manajemen basis data.
- **HTML5** – Struktur halaman website.
- **CSS3** – Desain dan tampilan website.
- **JavaScript** – Interaksi pada halaman website.
- **XAMPP** – Lingkungan pengembangan server lokal.
- **Visual Studio Code** – Editor kode program.
- **Git & GitHub** – Pengelolaan versi dan penyimpanan project.

## 💻 Cara Menjalankan Project

1. Install dan jalankan XAMPP.
2. Aktifkan Apache dan MySQL.
3. Clone repository berikut:

   ```bash
   git clone https://github.com/authiradwik/rs-skm.git
   ```

4. Letakkan folder project di dalam direktori `htdocs`.
5. Buat database melalui phpMyAdmin sesuai konfigurasi project.
6. Import file database SQL yang disediakan bersama project.
7. Sesuaikan konfigurasi koneksi database pada:

   ```text
   config/database.php
   ```

8. Buka browser dan akses:

   ```text
   http://localhost/rs-skm/public/
   ```

**Catatan:** File konfigurasi database lokal tidak disertakan dalam repository. Sesuaikan koneksi database dengan konfigurasi XAMPP masing-masing.

## 👥 Anggota Kelompok

Project ini dikembangkan oleh:

1. **Algi Maliki Syabani**
2. **Authira Dwi Khairunnisa**
3. **Muhammad Sutan Tanu Mihardja**

## 📂 Struktur Folder

```text
MEDICARE/
├── admin/
├── assets/
│   ├── css/
│   ├── images/
│   └── js/
├── auth/
├── config/
├── doctor/
├── includes/
├── patient/
├── pharmacist/
├── public/
├── .gitignore
└── README.md
```

## 🎯 Tujuan Project

Project RS SKM bertujuan untuk mengembangkan sistem informasi rumah sakit berbasis website yang dapat membantu proses administrasi, pengelolaan data pasien, pelayanan pemeriksaan, pengelolaan resep obat, serta penyampaian informasi layanan kesehatan.

---

**RS SKM – Sentra Kesehatan Masyarakat**

*Website Sistem Informasi Manajemen Rumah Sakit*

Dikembangkan sebagai project akademik mata kuliah Web Programming 2.
