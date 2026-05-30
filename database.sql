

CREATE DATABASE IF NOT EXISTS gkkd_absensi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gkkd_absensi;

CREATE TABLE IF NOT EXISTS admin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(200) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO admin (username, password, nama) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator GKKD');

CREATE TABLE IF NOT EXISTS kategori_ibadah (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(200) NOT NULL,
    deskripsi TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO kategori_ibadah (nama, deskripsi) VALUES
('Ibadah Raya Hari Minggu', 'Ibadah utama setiap hari Minggu'),
('Ibadah Natal', 'Perayaan Natal tahunan'),
('Ibadah Paskah', 'Perayaan Paskah tahunan'),
('Ibadah Persekutuan Doa', 'Ibadah doa tengah minggu'),
('Ibadah Pentakosta', 'Perayaan Pentakosta'),
('Ibadah Tahun Baru', 'Ibadah malam tahun baru');

CREATE TABLE IF NOT EXISTS persekutuan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    warna VARCHAR(20) DEFAULT '#4A90D9',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO persekutuan (nama, warna) VALUES
('Sekolah Minggu', '#FF6B6B'),
('AOG', '#4ECDC4'),
('Forward', '#45B7D1'),
('Keluarga', '#96CEB4');

CREATE TABLE IF NOT EXISTS anggota (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rfid_uid VARCHAR(100) UNIQUE,
    nama VARCHAR(200) NOT NULL,
    no_telepon VARCHAR(20),
    alamat TEXT,
    id_persekutuan INT,
    foto VARCHAR(255),
    aktif TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_persekutuan) REFERENCES persekutuan(id)
);

INSERT INTO anggota (rfid_uid, nama, no_telepon, id_persekutuan) VALUES
('A1B2C3D4', 'Pdt. Yohannes Wambrauw', '081234567890', 4),
('B2C3D4E5', 'Maria Magdalena', '081234567891', 1),
('C3D4E5F6', 'Stefanus Hery', '081234567892', 2),
('D4E5F6G7', 'Rebecca Ohee', '081234567893', 3),
('E5F6G7H8', 'Lukas Pigome', '081234567894', 4),
('F6G7H8I9', 'Anna Komber', '081234567895', 1),
('G7H8I9J0', 'Barnabas Tekege', '081234567896', 2),
('H8I9J0K1', 'Ruth Mote', '081234567897', 3);

CREATE TABLE IF NOT EXISTS sesi_ibadah (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_kategori INT NOT NULL,
    tanggal DATE NOT NULL,
    waktu_mulai TIME NOT NULL,
    waktu_selesai TIME,
    lokasi VARCHAR(200),
    keterangan TEXT,
    status ENUM('aktif','selesai') DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_kategori) REFERENCES kategori_ibadah(id)
);

CREATE TABLE IF NOT EXISTS absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_sesi INT NOT NULL,
    id_anggota INT,
    rfid_uid VARCHAR(100),
    nama_manual VARCHAR(200),
    id_persekutuan INT,
    waktu_absen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    metode ENUM('rfid','manual') DEFAULT 'rfid',
    keterangan TEXT,
    FOREIGN KEY (id_sesi) REFERENCES sesi_ibadah(id),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id),
    FOREIGN KEY (id_persekutuan) REFERENCES persekutuan(id)
);


