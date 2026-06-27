<?php

session_start();
date_default_timezone_set('Asia/Jakarta');
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'dosen') {
    header("Location: ../auth/login.php");
    exit();
}

$class_id    = $_GET['class_id']    ?? '';
$filter_status = $_GET['filter_status'] ?? 'semua';
$tgl_dari    = $_GET['tgl_dari']    ?? '';
$tgl_sampai  = $_GET['tgl_sampai'] ?? '';

$kelasStmt = $pdo->prepare("
    SELECT id, class_name
    FROM classes
    WHERE teacher_id = ?
    AND archived = 0
    ORDER BY class_name ASC
");
$kelasStmt->execute([$_SESSION['user_id']]);
$kelas = $kelasStmt->fetchAll();

$data = [];

if ($class_id) {

    $params = [$_SESSION['user_id'], $class_id];

    $sql = "
        SELECT
            u.full_name,
            u.email,
            c.class_name,
            t.title,
            t.deadline,
            s.submitted_at,
            s.is_late,
            s.grade
        FROM tasks t
        JOIN classes c   ON t.class_id = c.id
        JOIN enrollments e ON c.id = e.class_id
        JOIN users u     ON e.student_id = u.id
        LEFT JOIN submissions s
            ON t.id = s.task_id AND u.id = s.student_id
        WHERE c.teacher_id = ?
        AND c.id = ?
    ";

    if ($tgl_dari !== '') {
        $sql .= " AND DATE(s.submitted_at) >= ?";
        $params[] = $tgl_dari;
    }
    if ($tgl_sampai !== '') {
        $sql .= " AND DATE(s.submitted_at) <= ?";
        $params[] = $tgl_sampai;
    }

    $sql .= " ORDER BY t.deadline DESC, u.full_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $allData = $stmt->fetchAll();

    foreach ($allData as $d) {
        if ($filter_status === 'sudah' && empty($d['submitted_at'])) continue;
        if ($filter_status === 'belum' && !empty($d['submitted_at'])) continue;
        $data[] = $d;
    }
}

$total = count($data);
$sudah = 0;
foreach ($data as $d) {
    if (!empty($d['submitted_at'])) $sudah++;
}
$belum = $total - $sudah;

$namaKelas = '';
foreach ($kelas as $k) {
    if ($k['id'] == $class_id) {
        $namaKelas = $k['class_name'];
        break;
    }
}

$labelFilter = match($filter_status) {
    'sudah' => 'Sudah Mengumpulkan',
    'belum' => 'Belum Mengumpulkan',
    default => 'Semua'
};

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Pengumpulan Tugas</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
</head>

<body class="bg-gray-100 py-4 px-3 sm:py-6 sm:px-4">

<div class="max-w-[210mm] mx-auto">

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 mb-6">

        <h2 class="text-lg font-semibold text-gray-700 mb-4">Filter Rekap Tugas</h2>

        <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 gap-4">

            <div>
                <label class="block text-sm font-medium text-gray-600 mb-1">Pilih Kelas</label>
                <select name="class_id" required
                    class="w-full border border-gray-300 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">-- Pilih Kelas --</option>
                    <?php foreach($kelas as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $class_id == $k['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($k['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-600 mb-1">Status Pengumpulan</label>
                <select name="filter_status"
                    class="w-full border border-gray-300 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="semua" <?= $filter_status === 'semua' ? 'selected' : '' ?>>Semua</option>
                    <option value="sudah" <?= $filter_status === 'sudah' ? 'selected' : '' ?>>Sudah Mengumpulkan</option>
                    <option value="belum" <?= $filter_status === 'belum' ? 'selected' : '' ?>>Belum Mengumpulkan</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex flex-col sm:flex-row gap-3">
                <button type="submit"
                    class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-xl font-semibold transition-colors">
                    Tampilkan Rekap
                </button>
                <?php if ($class_id): ?>
                <a href="laporan_tugas.php"
                    class="bg-gray-400 hover:bg-gray-500 text-white px-6 py-2 rounded-xl font-semibold text-center transition-colors">
                    Reset Filter
                </a>
                <?php endif; ?>
            </div>

        </form>

    </div>

    <?php if ($class_id): ?>

    <div class="flex justify-end mb-4">
        <button id="downloadPdf"
            class="bg-red-600 hover:bg-red-700 text-white px-5 py-2 rounded-xl font-semibold flex items-center gap-2 transition-colors">
            Cetak PDF
        </button>
    </div>

    <div id="pdf-content" class="bg-white p-4 sm:p-10">

        <div class="flex items-center border-b-2 border-black pb-3 sm:pb-4">
            <div class="w-16 sm:w-28 flex justify-center">
                <img src="../assets/logo.jpeg" alt="Logo UTM" class="w-14 h-14 sm:w-24 sm:h-24">
            </div>
            <div class="flex-1 text-center">
                <h1 class="text-base sm:text-2xl font-bold uppercase">Universitas Trunojoyo Madura</h1>
                <h2 class="text-sm sm:text-lg font-semibold uppercase">Fakultas Teknik</h2>
                <h3 class="uppercase text-xs sm:text-base">Program Studi Sistem Informasi</h3>
                <p class="text-xs sm:text-sm">Bangkalan - Jawa Timur</p>
            </div>
            <div class="w-16 sm:w-28"></div>
        </div>

        <div class="text-center mt-6 mb-6">
            <h2 class="text-base sm:text-xl font-bold uppercase">Rekap Pengumpulan Tugas Mahasiswa</h2>
            <p class="mt-2">Kelas : <strong><?= htmlspecialchars($namaKelas) ?></strong></p>
            <?php if ($filter_status !== 'semua'): ?>
            <p>Filter : <strong><?= $labelFilter ?></strong></p>
            <?php endif; ?>
        </div>

        <div class="mb-6">
            <table>
                <tr>
                    <td class="pr-4 font-semibold">Tanggal Cetak</td>
                    <td>:</td>
                    <td class="pl-2" id="tanggal-cetak"></td>
                </tr>
            </table>
        </div>

        <div class="mb-8">
            <table class="w-full border border-black">
                <tr>
                    <td class="border p-2 font-semibold w-32 sm:w-64 text-sm sm:text-base">Total Data</td>
                    <td class="border p-2"><?= $total ?></td>
                </tr>
                <tr>
                    <td class="border p-2 font-semibold text-sm sm:text-base">Sudah Mengumpulkan</td>
                    <td class="border p-2"><?= $sudah ?></td>
                </tr>
                <tr>
                    <td class="border p-2 font-semibold text-sm sm:text-base">Belum Mengumpulkan</td>
                    <td class="border p-2"><?= $belum ?></td>
                </tr>
            </table>
        </div>

        <div class="overflow-x-auto">
        <?php if (empty($data)): ?>
        <div class="text-center py-10 text-gray-500">
            Tidak ada data yang sesuai dengan filter.
        </div>
        <?php else: ?>
        <table class="w-full border border-collapse text-xs sm:text-base">
            <thead>
                <tr>
                    <th class="border p-1 sm:p-3 text-center w-8 sm:w-16">No</th>
                    <th class="border p-1 sm:p-3 text-left">Mahasiswa</th>
                    <th class="border p-1 sm:p-3 text-left">Tugas</th>
                    <th class="border p-1 sm:p-3 text-left">Deadline</th>
                    <th class="border p-1 sm:p-3 text-left">Tgl Upload</th>
                    <th class="border p-1 sm:p-3 text-center">Status</th>
                    <th class="border p-1 sm:p-3 text-center">Nilai</th>
                </tr>
            </thead>
            <tbody>
            <?php $no = 1; foreach($data as $d): ?>
                <tr>
                    <td class="border p-1 sm:p-3 text-center"><?= $no++ ?></td>
                    <td class="border p-1 sm:p-3">
                        <div class="font-medium"><?= htmlspecialchars($d['full_name']) ?></div>
                        <div class="text-sm text-gray-600"><?= htmlspecialchars($d['email']) ?></div>
                    </td>
                    <td class="border p-1 sm:p-3"><?= htmlspecialchars($d['title']) ?></td>
                    <td class="border p-1 sm:p-3 whitespace-nowrap"><?= date('d-m-Y H:i', strtotime($d['deadline'])) ?></td>
                    <td class="border p-1 sm:p-3 whitespace-nowrap">
                        <?php if ($d['submitted_at']): ?>
                            <?= date('d-m-Y H:i', strtotime($d['submitted_at'])) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td class="border p-1 sm:p-3 text-center">
                        <?php if (!$d['submitted_at']): ?>
                            <span class="font-semibold">Belum Kumpul</span>
                        <?php elseif ($d['is_late']): ?>
                            <span class="font-semibold">Terlambat</span>
                        <?php else: ?>
                            <span class="font-semibold">Tepat Waktu</span>
                        <?php endif; ?>
                    </td>
                    <td class="border p-1 sm:p-3 text-center"><?= $d['grade'] ?? '-' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        </div>

        <div class="mt-8 pt-3 border-t text-sm text-center text-gray-600">
            Dicetak dari Sistem Penugasan Mahasiswa
        </div>

    </div>

    <?php endif; ?>

</div>

<script>

const btn = document.getElementById('downloadPdf');

if (btn) {
    btn.addEventListener('click', function () {

        const now = new Date();
        const bulan = ['Januari','Februari','Maret','April','Mei','Juni',
                       'Juli','Agustus','September','Oktober','November','Desember'];
        const tgl = String(now.getDate()).padStart(2,'0');
        const bln = bulan[now.getMonth()];
        const thn = now.getFullYear();
        const jam = String(now.getHours()).padStart(2,'0');
        const mnt = String(now.getMinutes()).padStart(2,'0');
        document.getElementById('tanggal-cetak').textContent =
            tgl + ' ' + bln + ' ' + thn + ' ' + jam + ':' + mnt;

        const element = document.getElementById('pdf-content');
        const namaKelas = <?= json_encode($namaKelas) ?>;
        const filter    = <?= json_encode($labelFilter) ?>;
        const tglDari   = <?= json_encode($tgl_dari) ?>;
        const tglSampai = <?= json_encode($tgl_sampai) ?>;

        let filename = 'rekap_' + namaKelas.replace(/\s+/g, '_');
        if (filter !== 'Semua') filename += '_' + filter.replace(/\s+/g, '_');
        if (tglDari)   filename += '_dari_' + tglDari;
        if (tglSampai) filename += '_sampai_' + tglSampai;
        filename += '.pdf';

        html2pdf()
            .set({
                margin: 10,
                filename: filename,
                image: { type: 'jpeg', quality: 1 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
            })
            .from(element)
            .save();
    });
}

</script>

</body>
</html>