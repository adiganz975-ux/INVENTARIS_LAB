<?php
require_once 'koneksi.php';

$pesan = '';
$tipe = '';

function s($v) {
    return htmlspecialchars(trim($v), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $kode     = trim($_POST['kode_inventaris'] ?? '');
        $nama     = trim($_POST['nama_perangkat'] ?? '');
        $kategori = trim($_POST['kategori'] ?? '');
        $jumlah   = (int)($_POST['jumlah'] ?? 0);
        $kondisi  = $_POST['kondisi'] ?? 'Baik';
        $lab      = $_POST['lab'] ?? '';
        $tahun    = trim($_POST['tahun_pengadaan'] ?? '');
        $catatan  = trim($_POST['catatan'] ?? '');

        $errors = [];
        if (empty($kode)) $errors[] = 'Kode inventaris wajib diisi.';
        if (empty($nama)) $errors[] = 'Nama perangkat wajib diisi.';
        if (empty($kategori)) $errors[] = 'Kategori wajib dipilih.';
        if ($jumlah <= 0) $errors[] = 'Jumlah unit harus lebih dari 0.';
        if (empty($lab)) $errors[] = 'Lokasi Lab wajib dipilih.';
        if (!preg_match('/^\d{4}$/', $tahun) || (int)$tahun < 1990 || (int)$tahun > (int)date('Y')) {
            $errors[] = 'Tahun pengadaan tidak valid.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO inventaris (kode_inventaris, nama_perangkat, kategori, jumlah, kondisi, lab, tahun_pengadaan, catatan)
                    VALUES (:kode, :nama, :kategori, :jumlah, :kondisi, :lab, :tahun, :catatan)
                ");
                $stmt->execute([
                    ':kode'     => $kode,
                    ':nama'     => $nama,
                    ':kategori' => $kategori,
                    ':jumlah'   => $jumlah,
                    ':kondisi'  => $kondisi,
                    ':lab'      => $lab,
                    ':tahun'    => $tahun,
                    ':catatan'  => $catatan
                ]);
                $pesan = "Perangkat <strong>" . s($nama) . "</strong> berhasil ditambahkan ke inventaris.";
                $tipe = 'ok';
            } catch (PDOException $e) {
                // Perbaikan deteksi duplikasi Unique Constraint untuk standar PDO SQLState atau errorInfo
                if ($e->getCode() == '23000' || (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1062)) {
                    $pesan = "Gagal menyimpan: Kode inventaris <strong>" . s($kode) . "</strong> sudah terdaftar di sistem laboratorium!";
                } else {
                    $pesan = "Gagal menyimpan data: " . s($e->getMessage());
                }
                $tipe = 'err';
            }
        } else {
            $pesan = implode('<br>', $errors);
            $tipe = 'err';
        }
    }

    if ($aksi === 'update') {
        $id       = (int)($_POST['id'] ?? 0);
        $nama     = trim($_POST['nama_perangkat'] ?? '');
        $jumlah   = (int)($_POST['jumlah'] ?? 0);
        $kondisi  = $_POST['kondisi'] ?? 'Baik';
        $lab_edit = $_POST['lab'] ?? '';
        $catatan  = trim($_POST['catatan'] ?? '');

        if ($id > 0 && !empty($nama) && $jumlah > 0 && !empty($lab_edit)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE inventaris 
                    SET nama_perangkat = :nama, jumlah = :jumlah, kondisi = :kondisi, lab = :lab, catatan = :catatan 
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':nama'    => $nama,
                    ':jumlah'  => $jumlah,
                    ':kondisi' => $kondisi,
                    ':lab'     => $lab_edit,
                    ':catatan' => $catatan,
                    ':id'      => $id
                ]);
                $pesan = "Data inventaris perangkat berhasil diperbarui.";
                $tipe = 'ok';
            } catch (PDOException $e) {
                $pesan = "Gagal memperbarui data: " . s($e->getMessage());
                $tipe = 'err';
            }
        } else {
            $pesan = "Input edit tidak valid. Pastikan semua field wajib terisi dengan benar.";
            $tipe = 'err';
        }
    }

    if ($aksi === 'hapus') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM inventaris WHERE id = :id");
                $stmt->execute([':id' => $id]);
                $pesan = "Perangkat inventaris berhasil dihapus dari sistem.";
                $tipe = 'ok';
            } catch (PDOException $e) {
                $pesan = "Gagal menghapus data: " . s($e->getMessage());
                $tipe = 'err';
            }
        }
    }
}

$keyword   = trim($_GET['search'] ?? '');
$f_kondisi = trim($_GET['filter_kondisi'] ?? '');

$queryStr = "SELECT * FROM inventaris WHERE 1=1";
$params = [];

if (!empty($keyword)) {
    $queryStr .= " AND (nama_perangkat LIKE :key_nama OR kode_inventaris LIKE :key_kode)";
    $params[':key_nama'] = "%$keyword%";
    $params[':key_kode'] = "%$keyword%";
}

if (!empty($f_kondisi)) {
    $queryStr .= " AND kondisi = :kondisi";
    $params[':kondisi'] = $f_kondisi;
}

$queryStr .= " ORDER BY id DESC";
$stmt = $pdo->prepare($queryStr);
$stmt->execute($params);
$items = $stmt->fetchAll();

$statBaik      = $pdo->query("SELECT SUM(jumlah) FROM inventaris WHERE kondisi='Baik'")->fetchColumn() ?? 0;
$statRusak     = $pdo->query("SELECT SUM(jumlah) FROM inventaris WHERE kondisi='Rusak'")->fetchColumn() ?? 0;
$statPerbaikan = $pdo->query("SELECT SUM(jumlah) FROM inventaris WHERE kondisi='Perbaikan'")->fetchColumn() ?? 0;
$statTotal     = $statBaik + $statRusak + $statPerbaikan;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Sistem Inventaris Lab Komputer — Polbeng</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family: Arial, sans-serif; background: #00668c; color: #333; padding: 25px; }
        .container { max-width: 1200px; margin: 0 auto; }
        
        header { background: #1E293B; color: #fff; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        header h1 { font-size: 22px; }
        header p { font-size: 12px; opacity: 0.7; margin-top: 4px; }
        
        .stat-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px; }
        .stat-box { background: #fff; border-radius: 8px; padding: 15px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05); border-top: 4px solid #1E293B; }
        .stat-box.baik { border-top-color: #2E7D32; }
        .stat-box.rusak { border-top-color: #C62828; }
        .stat-box.perbaikan { border-top-color: #EF6C00; }
        .stat-box .num { font-size: 28px; font-weight: bold; margin-bottom: 3px; }
        .stat-box .lbl { font-size: 11px; color: #64748B; font-weight: bold; text-transform: uppercase; }
        
        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; font-weight: bold; }
        .ok { background: #E8F5E9; border-left: 5px solid #2E7D32; color: #1B5E20; }
        .err { background: #FFEBEE; border-left: 5px solid #C62828; color: #B71C1C; }
        
        .main-grid { display: grid; grid-template-columns: 350px 1fr; gap: 20px; align-items: start; }
        .card { background: #fff; border-radius: 8px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .card h3 { color: #1E293B; font-size: 15px; margin-bottom: 15px; border-bottom: 2px solid #E2E8F0; padding-bottom: 6px; }
        
        label { display: block; font-size: 12px; font-weight: bold; color: #475569; margin-bottom: 4px; }
        input, select, textarea { width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 13px; margin-bottom: 12px; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #3B82F6; }
        .btn { display: inline-block; width: 100%; padding: 10px; background: #1E293B; color: #fff; border: none; border-radius: 6px; font-size: 13.5px; font-weight: bold; cursor: pointer; text-align: center; }
        .btn:hover { background: #334155; }
        
        .bar-aksi { display: flex; gap: 10px; margin-bottom: 15px; background: #EDF2F7; padding: 12px; border-radius: 6px; }
        .bar-aksi input, .bar-aksi select { margin-bottom: 0; width: auto; flex: 1; }
        .btn-search { width: auto; padding: 0 20px; background: #3B82F6; }
        .btn-search:hover { background: #2563EB; }
        .btn-reset { width: auto; padding: 0 15px; background: #64748B; text-decoration: none; color: white; border-radius: 6px; display: flex; align-items: center; font-size: 13px; }
        
        table { width: 100%; border-collapse: collapse; }
        th { background: #1E293B; color: #fff; padding: 10px; text-align: left; font-size: 12px; text-transform: uppercase; }
        td { padding: 8px 10px; border-bottom: 1px solid #E2E8F0; font-size: 13px; vertical-align: middle; }
        tr:hover td { background: #F8FAFC; }
        
        .b-baik { background: #E8F5E9; color: #2E7D32; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .b-rusak { background: #FFEBEE; color: #C62828; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .b-perbaikan { background: #FFF3E0; color: #EF6C00; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        
        .input-inline { padding: 4px 6px; font-size: 12.5px; margin-bottom: 0; width: 100%; }
        .btn-inline-save { padding: 5px 10px; background: #2E7D32; color: white; border: none; border-radius: 4px; font-size: 11px; font-weight: bold; cursor: pointer; }
        .btn-inline-del { padding: 5px 10px; background: #C62828; color: white; border: none; border-radius: 4px; font-size: 11px; font-weight: bold; cursor: pointer; }
    </style>
</head>
<body>

<div class="container">
    <header>
        <h1>🖥️ Sistem Informasi Inventaris Laboratorium Komputer</h1>
        <p>Prodi Keamanan Sistem Informasi — Jurusan Teknik Informatika — Politeknik Negeri Bengkalis</p>
    </header>

    <div class="stat-row">
        <div class="stat-box">
            <div class="num"><?= $statTotal ?></div>
            <div class="lbl">Total Unit Inventaris</div>
        </div>
        <div class="stat-box baik">
            <div class="num"><?= $statBaik ?></div>
            <div class="lbl">Kondisi Baik</div>
        </div>
        <div class="stat-box rusak">
            <div class="num"><?= $statRusak ?></div>
            <div class="lbl">Kondisi Rusak</div>
        </div>
        <div class="stat-box perbaikan">
            <div class="num"><?= $statPerbaikan ?></div>
            <div class="lbl">Dalam Perbaikan</div>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert <?= $tipe ?>"><?= $pesan ?></div>
    <?php endif; ?>

    <div class="main-grid">
        <div class="card">
            <h3>Tambah Perangkat Baru</h3>
            <form method="POST">
                <input type="hidden" name="aksi" value="tambah">
                
                <label>Kode Inventaris</label>
                <input type="text" name="kode_inventaris" placeholder="Contoh: LAB-PC-005" required>
                
                <label>Nama Perangkat</label>
                <input type="text" name="nama_perangkat" placeholder="Contoh: PC ASUS Core i7" required>
                
                <label>Kategori</label>
                <select name="kategori" required>
                    <option value="">-- Pilih Kategori --</option>
                    <option value="Komputer">Komputer</option>
                    <option value="Printer">Printer</option>
                    <option value="Proyektor">Proyektor</option>
                    <option value="Jaringan">Alat Jaringan</option>
                    <option value="Lainnya">Lainnya</option>
                </select>
                
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label>Jumlah Unit</label>
                        <input type="number" name="jumlah" value="1" min="1" required>
                    </div>
                    <div>
                        <label>Kondisi</label>
                        <select name="kondisi">
                            <option value="Baik">Baik</option>
                            <option value="Rusak">Rusak</option>
                            <option value="Perbaikan">Perbaikan</option>
                        </select>
                    </div>
                </div>
                
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div>
                        <label>Lokasi Lab</label>
                        <select name="lab" required>
                            <option value="">-- Pilih Lab --</option>
                            <?php foreach (['Multimedia', 'SI', 'IOT', 'Jarkom', 'Software Engineering'] as $l): ?>
                                <option value="<?= $l ?>"><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>Tahun Pengadaan</label>
                        <input type="number" name="tahun_pengadaan" value="<?= date('Y') ?>" min="1990" max="<?= date('Y') ?>" required>
                    </div>
                </div>
                
                <label>Catatan Tambahan (Opsional)</label>
                <textarea name="catatan" rows="3" placeholder="Masukkan keterangan tambahan..."></textarea>
                
                <button type="submit" class="btn">Simpan ke Inventaris</button>
            </form>
        </div>

        <div class="card">
            <h3>Daftar Inventaris Perangkat Komputer</h3>
            
            <form method="GET" class="bar-aksi">
                <input type="text" name="search" placeholder="Cari Kode / Nama Perangkat..." value="<?= s($keyword) ?>">
                <select name="filter_kondisi">
                    <option value="">-- Semua Kondisi --</option>
                    <option value="Baik" <?= $f_kondisi === 'Baik' ? 'selected' : '' ?>>Baik</option>
                    <option value="Rusak" <?= $f_kondisi === 'Rusak' ? 'selected' : '' ?>>Rusak</option>
                    <option value="Perbaikan" <?= $f_kondisi === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
                </select>
                <button type="submit" class="btn btn-search">Cari</button>
                <?php if (!empty($keyword) || !empty($f_kondisi)): ?>
                    <a href="index.php" class="btn-reset">Reset</a>
                <?php endif; ?>
            </form>

            <table>
                <thead>
                    <tr>
                        <th style="width: 12%">Kode</th>
                        <th style="width: 25%">Nama Perangkat / Kategori / Tahun</th>
                        <th style="width: 10%">Jumlah</th>
                        <th style="width: 15%">Lokasi Lab</th>
                        <th style="width: 12%">Kondisi</th>
                        <th style="width: 14%">Catatan</th>
                        <th style="width: 6%">Simpan</th>
                        <th style="width: 6%">Hapus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center; color:#94A3B8; padding:20px;">
                                Tidak ada data inventaris ditemukan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <form method="POST">
                                    <input type="hidden" name="aksi" value="update">
                                    <input type="hidden" name="id" value="<?= $item['id'] ?>">

                                    <td><strong><?= s($item['kode_inventaris']) ?></strong></td>
                                    <td>
                                        <input type="text" name="nama_perangkat" class="input-inline" style="font-weight:bold; margin-bottom:3px;" value="<?= s($item['nama_perangkat']) ?>" required>
                                        <div style="font-size:11px; color:#64748B;">
                                            Kategori: <?= s($item['kategori']) ?> (<?= $item['tahun_pengadaan'] ?>)
                                        </div>
                                    </td>
                                    <td>
                                        <input type="number" name="jumlah" class="input-inline" value="<?= $item['jumlah'] ?>" min="1" required>
                                    </td>
                                    
                                    <td>
                                        <select name="lab" class="input-inline" style="padding:4px;">
                                            <?php foreach (['Multimedia', 'SI', 'IOT', 'Jarkom', 'Software Engineering'] as $l): ?>
                                                <option value="<?= $l ?>" <?= $item['lab'] === $l ? 'selected' : '' ?>><?= $l ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    
                                    <td>
                                        <select name="kondisi" class="input-inline" style="padding:4px;">
                                            <option value="Baik" <?= $item['kondisi'] === 'Baik' ? 'selected' : '' ?>>Baik</option>
                                            <option value="Rusak" <?= $item['kondisi'] === 'Rusak' ? 'selected' : '' ?>>Rusak</option>
                                            <option value="Perbaikan" <?= $item['kondisi'] === 'Perbaikan' ? 'selected' : '' ?>>Perbaikan</option>
                                        </select>
                                        <div style="margin-top:4px; text-align:center;">
                                            <span class="b-<?= strtolower($item['kondisi']) ?>"><?= $item['kondisi'] ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <input type="text" name="catatan" class="input-inline" value="<?= s($item['catatan']) ?>">
                                    </td>
                                    <td>
                                        <button type="submit" class="btn-inline-save">Simpan</button>
                                    </td>
                                </form> 
                                <td>
                                    <form method="POST" onsubmit="return confirm('Hapus perangkat <?= s($item['nama_perangkat']) ?>?')">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                        <button type="submit" class="btn-inline-del">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="background-color: #1a1a1a; color: #00ff00; padding: 15px; margin-top: 20px; border-radius: 5px; font-family: 'Courier New', Courier, monospace; box-shadow: 0 4px 6px rgba(0,0,0,0.3);">
        <strong style="color: #ffffff;">[DEBUGGER] Keterangan Log SQL Terbuka:</strong>
        <br>
        <span style="color: #64b5f6;">
            <?php 
                if (isset($queryStr)) {
                    echo htmlspecialchars($queryStr); 
                } else {
                    echo "SELECT * FROM inventaris WHERE 1=1 ORDER BY id DESC";
                }
            ?>
        </span>
    </div>
</div>

</body>
</html>