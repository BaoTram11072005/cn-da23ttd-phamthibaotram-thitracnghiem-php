<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "hocsinh"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$dinh_dang_thoi_gian = static function ($value): string {
    if (!$value) {
        return "—";
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

$mon_hoc_id = null;
if (isset($_GET["mon_hoc_id"])) {
    $mon_hoc_id = is_string($_GET["mon_hoc_id"])
        ? filter_var($_GET["mon_hoc_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;
    if ($mon_hoc_id === false) {
        http_response_code(400);
        exit("Môn học không hợp lệ.");
    }
}

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :hoc_sinh_id
           AND vai_tro = 'hocsinh'
         LIMIT 1"
    );
    $stmt->execute(["hoc_sinh_id" => $_SESSION["user_id"]]);
    $hoc_sinh = $stmt->fetch();
    if (!$hoc_sinh) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $stmt = $conn->prepare(
        "SELECT DISTINCT m.id, m.ten_mon
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         WHERE bl.hoc_sinh_id = :hoc_sinh_id
           AND bl.trang_thai = 'da_cham'
           AND bl.diem IS NOT NULL
           AND bl.thoi_gian_nop IS NOT NULL
         ORDER BY m.ten_mon, m.id"
    );
    $stmt->execute(["hoc_sinh_id" => $hoc_sinh["id"]]);
    $danh_sach_mon = $stmt->fetchAll();

    $where = [
        "bl.hoc_sinh_id = :hoc_sinh_id",
        "bl.trang_thai = 'da_cham'",
        "bl.diem IS NOT NULL",
        "bl.thoi_gian_nop IS NOT NULL"
    ];
    $tham_so = ["hoc_sinh_id" => $hoc_sinh["id"]];
    if ($mon_hoc_id !== null) {
        $where[] = "m.id = :mon_hoc_id";
        $tham_so["mon_hoc_id"] = $mon_hoc_id;
    }
    $where_sql = implode("\n AND ", $where);

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS tong_bai_da_cham,
                COALESCE(AVG(bl.diem), 0) AS diem_trung_binh,
                COALESCE(SUM(CASE WHEN bl.diem >= 5 THEN 1 ELSE 0 END), 0) AS so_bai_dat
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         WHERE " . $where_sql
    );
    $stmt->execute($tham_so);
    $thong_ke = $stmt->fetch();

    $stmt = $conn->prepare(
        "SELECT bl.id, bl.diem, bl.thoi_gian_nop,
                k.ten_ky_thi, m.ten_mon,
                (
                    SELECT COUNT(*)
                    FROM chi_tiet_de_thi AS ctd
                    WHERE ctd.de_thi_id = d.id
                ) AS tong_cau_hoi,
                (
                    SELECT COUNT(*)
                    FROM chi_tiet_bai_lam AS cbl
                    WHERE cbl.bai_lam_id = bl.id
                      AND cbl.dung_sai = 1
                ) AS so_cau_dung
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         WHERE " . $where_sql . "
         ORDER BY bl.thoi_gian_nop DESC, bl.id DESC"
    );
    $stmt->execute($tham_so);
    $ket_qua_thi = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log("Student exam results load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải kết quả thi lúc này.");
}

$ho_ten = (string) $hoc_sinh["ho_ten"];
$ten_viet_tat = function_exists("mb_substr")
    ? mb_substr($ho_ten, 0, 1, "UTF-8")
    : substr($ho_ten, 0, 1);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Kết quả các bài thi đã được chấm của học sinh.">
    <title>Kết quả thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .student-sidebar { position: fixed; z-index: 20; inset: 0 auto 0 0; display: flex; width: 264px; flex-direction: column; padding: 23px 16px 18px; border-right: 1px solid #e8eef7; background: #fff; }
        .student-brand { display: flex; min-height: 54px; align-items: center; gap: 10px; margin: 0 9px 32px; color: var(--navy); }
        .student-brand .brand-mark { width: 48px; height: 48px; }
        .student-brand .brand-copy strong { font-size: 10px; }
        .student-brand .brand-copy small { color: var(--muted); font-size: 8px; }
        .sidebar-caption { margin: 0 12px 10px; color: #91a0b8; font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .student-nav { display: grid; gap: 5px; }
        .student-nav-link { display: flex; min-height: 43px; align-items: center; gap: 12px; padding: 0 12px; border-radius: 9px; color: #596b87; font-size: 12px; font-weight: 600; transition: background .15s ease, color .15s ease; }
        .student-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .student-nav-link:hover, .student-nav-link.active { background: #edf5ff; color: #0878f9; }
        .student-nav-link.active i { color: #0878f9; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .student-nav-link.logout, .student-nav-link.logout i { color: #d04d58; }
        .student-content { min-height: 100vh; margin-left: 264px; }
        .dashboard-topbar { position: sticky; z-index: 10; top: 0; display: flex; min-height: 76px; align-items: center; justify-content: space-between; padding: 12px clamp(20px, 4vw, 54px); border-bottom: 1px solid #e9eef6; background: rgba(255, 255, 255, .96); backdrop-filter: blur(12px); }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .student-profile { display: flex; align-items: center; gap: 10px; }
        .profile-avatar { display: grid; width: 39px; height: 39px; place-items: center; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { object-fit: cover; }
        .profile-name { display: block; color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { display: block; margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 34px clamp(20px, 4vw, 54px) 48px; }
        .section-heading { display: flex; align-items: end; justify-content: space-between; gap: 16px; margin: 0 0 16px; }
        .section-heading h2 { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .section-heading p { margin: 5px 0 0; color: var(--muted); font-size: 11px; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 15px; margin-bottom: 24px; }
        .stat-card { min-height: 126px; padding: 19px 18px; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28, 59, 102, .035); }
        .stat-card-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .stat-label { color: #71819a; font-size: 11px; font-weight: 600; }
        .stat-icon { display: grid; width: 38px; height: 38px; place-items: center; border-radius: 10px; background: #edf5ff; color: #0878f9; font-size: 17px; }
        .stat-card:nth-child(2) .stat-icon { background: #fff6e8; color: #df9220; }
        .stat-card:nth-child(3) .stat-icon { background: #eef8f4; color: #20a477; }
        .stat-value { display: block; margin-top: 13px; color: #142d51; font-size: 27px; font-weight: 700; line-height: 1; }
        .data-card { overflow: hidden; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28, 59, 102, .035); }
        .data-card .table { min-width: 830px; margin-bottom: 0; color: #425571; font-size: 11px; }
        .data-card .table th { padding: 13px 16px; color: #71819a; font-size: 10px; font-weight: 700; white-space: nowrap; }
        .data-card .table td { padding: 13px 16px; vertical-align: middle; }
        .exam-name { display: block; color: #203452; font-weight: 700; }
        .status-badge { display: inline-block; padding: 5px 8px; border-radius: 20px; background: #eaf8f1; color: #178657; font-size: 10px; font-weight: 600; white-space: nowrap; }
        .empty-state { padding: 38px 18px !important; color: #8391a7 !important; font-size: 12px !important; text-align: center; }
        .empty-state i { display: block; margin-bottom: 9px; color: #91bfff; font-size: 27px; }
        .filter-form { display: flex; align-items: end; gap: 10px; margin-bottom: 18px; }
        .filter-field { width: min(100%, 310px); }
        .filter-field label { display: block; margin-bottom: 6px; color: #71819a; font-size: 11px; font-weight: 600; }
        .filter-field .form-select { border-color: #e2eaf4; color: #334b6b; font-size: 12px; }
        .filter-form .btn { font-size: 11px; }
        .mobile-menu-button, .sidebar-backdrop { display: none; }
        @media (max-width: 900px) { .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 767.98px) {
            .student-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .student-sidebar.is-open { transform: translateX(0); }
            .sidebar-backdrop.is-open { position: fixed; z-index: 15; inset: 0; display: block; border: 0; background: rgba(16, 40, 88, .42); }
            .student-content { margin-left: 0; }
            .dashboard-topbar { min-height: 68px; padding: 10px 18px; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle { display: none; }
            .mobile-menu-button { display: inline-grid; width: 36px; height: 36px; flex: 0 0 36px; place-items: center; margin-right: 11px; border: 1px solid #e5edf8; border-radius: 9px; background: #fff; color: #31567f; font-size: 18px; }
            .topbar-heading { display: flex; align-items: center; }
            .profile-copy { display: none; }
            .dashboard-main { padding: 22px 16px 32px; }
        }
        @media (max-width: 480px) {
            .stats-grid { gap: 10px; }
            .stat-card { min-height: 118px; padding: 14px 12px; }
            .stat-label { max-width: 130px; font-size: 10px; }
            .stat-icon { width: 33px; height: 33px; font-size: 15px; }
            .stat-value { font-size: 24px; }
            .filter-form { align-items: stretch; flex-direction: column; }
            .filter-field { width: 100%; }
        }
    </style>
</head>
<body>
    <aside class="student-sidebar" id="studentSidebar" aria-label="Menu học sinh">
        <a class="student-brand" href="../index.php">
            <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong><small>KHU VỰC HỌC SINH</small></span>
        </a>
        <p class="sidebar-caption">Không gian học tập</p>
        <nav class="student-nav" aria-label="Điều hướng Dashboard">
            <a class="student-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
            <a class="student-nav-link" href="ky_thi.php"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Kỳ thi của tôi</span></a>
            <a class="student-nav-link" href="lich_su.php"><i class="bi bi-clock-history" aria-hidden="true"></i><span>Lịch sử làm bài</span></a>
            <a class="student-nav-link active" href="ket_qua.php" aria-current="page"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
            <a class="student-nav-link" href="lop_hoc.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách lớp học</span></a>
            <a class="student-nav-link" href="ban_cung_lop.php"><i class="bi bi-person-badge" aria-hidden="true"></i><span>Bạn cùng lớp</span></a>
            <a class="student-nav-link" href="ho_so.php"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
        </nav>
        <div class="sidebar-bottom">
            <a class="student-nav-link logout" href="../dang_xuat.php"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span></a>
        </div>
    </aside>
    <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

    <div class="student-content">
        <header class="dashboard-topbar">
            <div class="topbar-heading">
                <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="studentSidebar" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
                <div><h1 class="topbar-title">Kết quả thi</h1><p class="topbar-subtitle">Điểm và thống kê các bài thi đã được chấm</p></div>
            </div>
            <div class="student-profile">
                <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, $ho_ten) ?>
                <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Học sinh</span></span>
            </div>
        </header>

        <main class="dashboard-main">
            <div class="section-heading">
                <div><h2>Kết quả đã công bố</h2><p>Chỉ các bài đã chấm và có điểm mới xuất hiện tại đây.</p></div>
            </div>

            <form class="filter-form" method="get" action="ket_qua.php">
                <div class="filter-field">
                    <label for="subjectFilter">Lọc theo môn học</label>
                    <select class="form-select" id="subjectFilter" name="mon_hoc_id">
                        <option value="">Tất cả môn học</option>
                        <?php foreach ($danh_sach_mon as $mon): ?>
                            <option value="<?= (int) $mon["id"] ?>" <?= $mon_hoc_id !== null && (int) $mon["id"] === (int) $mon_hoc_id ? "selected" : "" ?>>
                                <?= $escape($mon["ten_mon"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Lọc kết quả</button>
                <?php if ($mon_hoc_id !== null): ?>
                    <a class="btn btn-outline-secondary" href="ket_qua.php">Xóa bộ lọc</a>
                <?php endif; ?>
            </form>

            <section class="stats-grid" aria-label="Thống kê kết quả thi">
                <article class="stat-card">
                    <div class="stat-card-top"><span class="stat-label">Tổng số bài đã chấm</span><span class="stat-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span></div>
                    <strong class="stat-value"><?= (int) $thong_ke["tong_bai_da_cham"] ?></strong>
                </article>
                <article class="stat-card">
                    <div class="stat-card-top"><span class="stat-label">Điểm trung bình</span><span class="stat-icon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span></div>
                    <strong class="stat-value"><?= number_format((float) $thong_ke["diem_trung_binh"], 2, ",", ".") ?></strong>
                </article>
                <article class="stat-card">
                    <div class="stat-card-top"><span class="stat-label">Bài đạt từ 5 điểm</span><span class="stat-icon"><i class="bi bi-award" aria-hidden="true"></i></span></div>
                    <strong class="stat-value"><?= (int) $thong_ke["so_bai_dat"] ?></strong>
                </article>
            </section>

            <section class="data-card table-responsive" aria-label="Danh sách kết quả đã chấm">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Kỳ thi</th>
                            <th scope="col">Môn học</th>
                            <th scope="col">Ngày nộp</th>
                            <th scope="col">Câu đúng</th>
                            <th scope="col">Điểm / 10</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$ket_qua_thi): ?>
                            <tr><td colspan="7" class="empty-state"><i class="bi bi-bar-chart-line" aria-hidden="true"></i>Chưa có kết quả được chấm cho bộ lọc này.</td></tr>
                        <?php else: ?>
                            <?php foreach ($ket_qua_thi as $ket_qua): ?>
                                <tr>
                                    <td><span class="exam-name"><?= $escape($ket_qua["ten_ky_thi"]) ?></span></td>
                                    <td><?= $escape($ket_qua["ten_mon"]) ?></td>
                                    <td><?= $escape($dinh_dang_thoi_gian($ket_qua["thoi_gian_nop"])) ?></td>
                                    <td><?= (int) $ket_qua["so_cau_dung"] ?> / <?= (int) $ket_qua["tong_cau_hoi"] ?></td>
                                    <td><span class="status-badge"><?= $escape(number_format((float) $ket_qua["diem"], 2, ".", "")) ?></span></td>
                                    <td><span class="status-badge">Đã chấm</span></td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-primary text-nowrap" href="xem_lai_bai_thi.php?bai_lam_id=<?= (int) $ket_qua["id"] ?>">
                                            <i class="bi bi-eye me-1" aria-hidden="true"></i>Xem lại
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>

    <script>
        const sidebar = document.getElementById("studentSidebar");
        const menuToggle = document.getElementById("menuToggle");
        const backdrop = document.getElementById("sidebarBackdrop");
        function setSidebarOpen(isOpen) {
            sidebar.classList.toggle("is-open", isOpen);
            backdrop.classList.toggle("is-open", isOpen);
            menuToggle.setAttribute("aria-expanded", String(isOpen));
        }
        menuToggle.addEventListener("click", function () {
            setSidebarOpen(!sidebar.classList.contains("is-open"));
        });
        backdrop.addEventListener("click", function () {
            setSidebarOpen(false);
        });
    </script>
</body>
</html>
