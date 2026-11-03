<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "giaovien"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$id_giao_vien = (int) $_SESSION["user_id"];
$ten_tim_kiem = isset($_GET["ten"]) && is_string($_GET["ten"])
    ? trim($_GET["ten"])
    : "";
$lop_id = isset($_GET["lop_hoc_id"]) && is_string($_GET["lop_hoc_id"])
    ? filter_var($_GET["lop_hoc_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$lop_id = $lop_id === false ? null : $lop_id;
$ky_thi_id = isset($_GET["ky_thi_id"]) && is_string($_GET["ky_thi_id"])
    ? filter_var($_GET["ky_thi_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$ky_thi_id = $ky_thi_id === false ? null : $ky_thi_id;
$bai_lam_id = isset($_GET["bai_lam_id"]) && is_string($_GET["bai_lam_id"])
    ? filter_var($_GET["bai_lam_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$bai_lam_id = $bai_lam_id === false ? null : $bai_lam_id;
$muc_dat = 5.0;

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :id
           AND vai_tro = 'giaovien'
           AND trang_thai_duyet = 'da_duyet'
         LIMIT 1"
    );
    $stmt->execute(["id" => $id_giao_vien]);
    $giao_vien = $stmt->fetch();
    if (!$giao_vien) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    if ($bai_lam_id !== null) {
        $stmt = $conn->prepare(
            "SELECT bl.id, bl.diem, bl.trang_thai, bl.thoi_gian_bat_dau, bl.thoi_gian_nop,
                    hs.ho_ten, l.ten_lop, k.id AS ky_thi_id, k.ten_ky_thi,
                    d.id AS de_thi_id, d.ten_de, m.ten_mon
             FROM bai_lam AS bl
             INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             INNER JOIN nguoi_dung AS hs
                 ON hs.id = bl.hoc_sinh_id
                AND hs.vai_tro = 'hocsinh'
             LEFT JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
             WHERE bl.id = :bai_lam_id
               AND bl.trang_thai IN ('da_nop', 'da_cham')
               AND bl.thoi_gian_nop IS NOT NULL
               AND d.giao_vien_id = :giao_vien_id
             LIMIT 1"
        );
        $stmt->execute([
            "bai_lam_id" => $bai_lam_id,
            "giao_vien_id" => $id_giao_vien
        ]);
        $bai_lam = $stmt->fetch();
        if (!$bai_lam) {
            http_response_code(404);
            exit("Không tìm thấy bài đã nộp hoặc bạn không có quyền xem kết quả này.");
        }

        $stmt = $conn->prepare(
            "SELECT q.id, q.noi_dung, q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d,
                    q.dap_an_dung, cbl.dap_an_chon, cbl.dung_sai, ctd.thu_tu
             FROM chi_tiet_de_thi AS ctd
             INNER JOIN cau_hoi AS q ON q.id = ctd.cau_hoi_id
             LEFT JOIN chi_tiet_bai_lam AS cbl
                 ON cbl.cau_hoi_id = q.id
                AND cbl.bai_lam_id = :bai_lam_id
             WHERE ctd.de_thi_id = :de_thi_id
             ORDER BY ctd.thu_tu, ctd.id"
        );
        $stmt->execute([
            "bai_lam_id" => $bai_lam_id,
            "de_thi_id" => $bai_lam["de_thi_id"]
        ]);
        $chi_tiet_cau_hoi = $stmt->fetchAll();
    } else {
        $bai_lam = null;
        $chi_tiet_cau_hoi = [];
    }

    $stmt = $conn->prepare(
        "SELECT DISTINCT k.id, k.ten_ky_thi
         FROM ky_thi AS k
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         WHERE d.giao_vien_id = :giao_vien_id
         ORDER BY k.id DESC"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $cac_ky_thi = $stmt->fetchAll();

    $stmt = $conn->prepare(
        "SELECT DISTINCT l.id, l.ten_lop, l.khoi_lop, l.nam_hoc
         FROM lop_hoc AS l
         INNER JOIN ky_thi AS k ON k.lop_hoc_id = l.id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         WHERE d.giao_vien_id = :giao_vien_id
         ORDER BY l.khoi_lop, l.ten_lop"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $cac_lop = $stmt->fetchAll();

    $where = [
        "d.giao_vien_id = :giao_vien_id",
        "hs.vai_tro = 'hocsinh'",
        "bl.trang_thai IN ('da_nop', 'da_cham')",
        "bl.thoi_gian_nop IS NOT NULL"
    ];
    $tham_so = ["giao_vien_id" => $id_giao_vien];
    if ($ten_tim_kiem !== "") {
        $where[] = "hs.ho_ten LIKE :ten_hoc_sinh";
        $tham_so["ten_hoc_sinh"] = "%" . $ten_tim_kiem . "%";
    }
    if ($lop_id !== null) {
        $where[] = "k.lop_hoc_id = :lop_hoc_id";
        $tham_so["lop_hoc_id"] = $lop_id;
    }
    if ($ky_thi_id !== null) {
        $where[] = "k.id = :ky_thi_id";
        $tham_so["ky_thi_id"] = $ky_thi_id;
    }
    $where_sql = implode("\n AND ", $where);

    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT bl.hoc_sinh_id) AS tong_hoc_sinh,
                AVG(bl.diem) AS diem_trung_binh,
                COUNT(DISTINCT CASE WHEN bl.diem >= :muc_dat THEN bl.hoc_sinh_id END) AS so_hoc_sinh_dat,
                COUNT(DISTINCT bl.id) AS tong_bai_nop
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN nguoi_dung AS hs ON hs.id = bl.hoc_sinh_id
         WHERE " . $where_sql
    );
    $stmt->execute(["muc_dat" => $muc_dat] + $tham_so);
    $thong_ke = $stmt->fetch();

    $stmt = $conn->prepare(
        "SELECT bl.id AS bai_lam_id, bl.diem, bl.trang_thai, bl.thoi_gian_bat_dau, bl.thoi_gian_nop,
                hs.ho_ten AS ten_hoc_sinh, l.ten_lop, k.id AS ky_thi_id, k.ten_ky_thi,
                d.ten_de, m.ten_mon
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         INNER JOIN nguoi_dung AS hs ON hs.id = bl.hoc_sinh_id
         LEFT JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         WHERE " . $where_sql . "
         ORDER BY bl.thoi_gian_nop DESC, bl.id DESC"
    );
    $stmt->execute($tham_so);
    $ket_qua = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải kết quả thi lúc này.");
}

$ho_ten = (string) $giao_vien["ho_ten"];
$ten_trang_thai_bai = [
    "da_nop" => "Đã nộp",
    "da_cham" => "Đã chấm"
];
$cac_dap_an = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d"
];
$co_bo_loc = $ten_tim_kiem !== "" || $lop_id !== null || $ky_thi_id !== null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Kết quả các kỳ thi do giáo viên tổ chức.">
    <title>Kết quả thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .teacher-layout { min-height: 100vh; }
        .teacher-sidebar { position: fixed; z-index: 20; inset: 0 auto 0 0; display: flex; width: 264px; flex-direction: column; padding: 23px 16px 18px; border-right: 1px solid #e8eef7; background: #fff; }
        .teacher-brand { display: flex; min-height: 54px; align-items: center; gap: 10px; margin: 0 9px 32px; color: var(--navy); }
        .teacher-brand .brand-mark { width: 48px; height: 48px; }
        .teacher-brand .brand-copy strong { font-size: 10px; }
        .teacher-brand .brand-copy small { color: var(--muted); font-size: 8px; }
        .sidebar-caption { margin: 0 12px 10px; color: #91a0b8; font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .teacher-nav { display: grid; gap: 5px; }
        .teacher-nav-link { display: flex; min-height: 43px; align-items: center; gap: 12px; padding: 0 12px; border-radius: 9px; color: #596b87; font-size: 12px; font-weight: 600; transition: background .15s ease, color .15s ease; }
        .teacher-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .teacher-nav-link:hover, .teacher-nav-link.active { background: #edf5ff; color: #0878f9; }
        .teacher-nav-link.active i { color: #0878f9; }
        .teacher-nav-link.is-disabled { color: #9aa7b9; cursor: not-allowed; }
        .teacher-nav-link.is-disabled i { color: #aab5c5; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .teacher-nav-link.logout, .teacher-nav-link.logout i { color: #d04d58; }
        .teacher-content { min-height: 100vh; margin-left: 264px; }
        .dashboard-topbar { position: sticky; z-index: 10; top: 0; display: flex; min-height: 76px; align-items: center; justify-content: space-between; padding: 12px clamp(20px, 4vw, 54px); border-bottom: 1px solid #e9eef6; background: rgba(255,255,255,.96); backdrop-filter: blur(12px); }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .teacher-profile { display: flex; align-items: center; gap: 10px; }
        .profile-avatar { display: grid; width: 39px; height: 39px; place-items: center; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { display: block; object-fit: cover; }
        .profile-name, .profile-role { display: block; }
        .profile-name { color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 30px clamp(20px, 4vw, 54px) 48px; }
        .page-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
        .page-heading h2 { margin: 0; color: var(--navy); font-size: 19px; font-weight: 700; }
        .page-heading p { margin: 5px 0 0; color: #71819a; font-size: 11px; }
        .stats-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 13px; margin-bottom: 18px; }
        .stat-card { min-height: 111px; padding: 16px 18px; border: 1px solid #e8eef7; border-radius: 12px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.035); }
        .stat-label { display: block; color: #71819a; font-size: 10px; font-weight: 600; }
        .stat-value { display: block; margin-top: 11px; color: #142d51; font-size: 24px; font-weight: 700; }
        .stat-note { display: block; margin-top: 4px; color: #96a2b4; font-size: 9px; }
        .filter-panel { margin-bottom: 16px; padding: 17px 19px; border: 1px solid #e8eef7; border-radius: 12px; background: #fff; }
        .filter-form { display: flex; align-items: end; gap: 9px; }
        .filter-field { flex: 1 1 180px; }
        .filter-field.search { flex: 1.5 1 230px; }
        .filter-field label { display: block; margin-bottom: 5px; color: #405572; font-size: 10px; font-weight: 600; }
        .filter-form .form-control, .filter-form .form-select { min-height: 38px; border-color: #e1e9f3; border-radius: 8px; font-family: var(--font); font-size: 11px; }
        .filter-form .btn { min-height: 38px; border-radius: 8px; font-size: 11px; white-space: nowrap; }
        .results-panel { overflow: hidden; border: 1px solid #e8eef7; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.035); }
        .results-panel-header { display: flex; align-items: end; justify-content: space-between; gap: 12px; padding: 17px 20px; border-bottom: 1px solid #edf1f7; }
        .results-panel-header h3 { margin: 0; color: #203452; font-size: 13px; font-weight: 700; }
        .results-panel-header p { margin: 4px 0 0; color: #8795aa; font-size: 10px; }
        .results-table { margin: 0; }
        .results-table thead th { padding: 12px 15px; border-bottom: 1px solid #edf1f7; background: #f8faff; color: #7d8ca3; font-size: 9px; font-weight: 700; letter-spacing: .25px; text-transform: uppercase; white-space: nowrap; }
        .results-table tbody td { padding: 13px 15px; border-color: #f0f3f8; color: #425570; font-size: 10px; vertical-align: middle; }
        .student-name { min-width: 145px; color: #243c5e; font-size: 10px; font-weight: 600; }
        .subtext { display: block; margin-top: 3px; color: #8a98ad; font-size: 9px; }
        .score { color: #18365f; font-size: 12px; font-weight: 700; white-space: nowrap; }
        .status-badge { display: inline-flex; padding: 5px 8px; border-radius: 16px; background: #edf5ff; color: #2665ae; font-size: 9px; font-weight: 600; white-space: nowrap; }
        .status-badge.graded { background: #eaf8f1; color: #18845f; }
        .btn-detail { padding: 5px 8px; border-radius: 7px; font-size: 9px; white-space: nowrap; }
        .empty-state { padding: 49px 20px; color: #71819a; font-size: 11px; line-height: 1.7; text-align: center; }
        .empty-state i { display: block; margin-bottom: 12px; color: #8ebcf4; font-size: 35px; }
        .back-link { margin-bottom: 17px; }
        .detail-banner { margin-bottom: 16px; padding: 20px 22px; border-radius: 13px; background: linear-gradient(112deg,#0a67d8 0%,#1686ff 100%); color: #fff; }
        .detail-banner h2 { margin: 0; font-size: 17px; font-weight: 700; }
        .detail-banner p { margin: 8px 0 0; color: #e5f1ff; font-size: 10px; line-height: 1.7; }
        .answer-list { display: grid; gap: 12px; }
        .answer-card { padding: 17px 19px; border: 1px solid #e8eef7; border-radius: 12px; background: #fff; }
        .answer-card h3 { margin: 0 0 12px; color: #203452; font-size: 11px; font-weight: 600; line-height: 1.7; white-space: pre-line; }
        .answer-options { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 7px; }
        .answer-option { padding: 8px 10px; border: 1px solid #edf1f7; border-radius: 8px; color: #64748b; font-size: 10px; line-height: 1.55; }
        .answer-option.correct { border-color: #bce8d5; background: #f0faf5; color: #177957; }
        .answer-option.selected { box-shadow: inset 3px 0 #3989e8; }
        .answer-key { margin-right: 5px; font-weight: 700; }
        .answer-result { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .answer-result span { padding: 5px 8px; border-radius: 16px; background: #f3f6fa; color: #60718b; font-size: 9px; }
        .sidebar-backdrop, .mobile-menu-button { display: none; }
        @media (max-width: 1100px) { .filter-form { flex-wrap: wrap; } .filter-field, .filter-field.search { flex: 1 1 calc(50% - 10px); } }
        @media (max-width: 767.98px) {
            .teacher-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .teacher-sidebar.is-open { transform: translateX(0); }
            .sidebar-backdrop.is-open { position: fixed; z-index: 15; inset: 0; display: block; border: 0; background: rgba(16,40,88,.42); }
            .teacher-content { margin-left: 0; }
            .dashboard-topbar { min-height: 68px; padding: 10px 18px; }
            .topbar-heading { display: flex; align-items: center; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle, .profile-copy { display: none; }
            .mobile-menu-button { display: inline-grid; width: 36px; height: 36px; flex: 0 0 36px; place-items: center; margin-right: 11px; border: 1px solid #e5edf8; border-radius: 9px; background: #fff; color: #31567f; font-size: 18px; }
            .dashboard-main { padding: 22px 16px 32px; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .filter-field, .filter-field.search { flex: 1 1 100%; }
            .filter-form .btn { flex: 1 1 auto; }
        }
        @media (max-width: 480px) { .stats-grid { gap: 9px; } .stat-card { padding: 13px; } .stat-value { font-size: 21px; } .answer-options { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="teacher-layout">
        <aside class="teacher-sidebar" id="teacherSidebar" aria-label="Menu giáo viên">
            <a class="teacher-brand" href="../index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong><small>KHU VỰC GIÁO VIÊN</small></span>
            </a>
            <p class="sidebar-caption">Không gian làm việc</p>
            <nav class="teacher-nav" aria-label="Điều hướng Dashboard">
                <a class="teacher-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
                <a class="teacher-nav-link" href="lop_giang_day.php"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i><span>Lớp giảng dạy</span></a>
                <a class="teacher-nav-link" href="quan_ly_cau_hoi.php"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
                <a class="teacher-nav-link" href="quan_ly_de_thi.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
                <a class="teacher-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span></a>
                <a class="teacher-nav-link active" href="ket_qua_thi.php" aria-current="page"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
                <a class="teacher-nav-link" href="danh_sach_giao_vien.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách giáo viên</span></a>
                <a class="teacher-nav-link" href="ho_so.php"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
            </nav>
            <div class="sidebar-bottom"><a class="teacher-nav-link logout" href="../dang_xuat.php"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span></a></div>
        </aside>
        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

        <div class="teacher-content">
            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="teacherSidebar" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
                    <div><h1 class="topbar-title">Kết quả thi</h1><p class="topbar-subtitle">Theo dõi bài làm trong các kỳ thi do bạn tổ chức</p></div>
                </div>
                <div class="teacher-profile"><?= hien_thi_avatar_giao_vien(
                    isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                    $ho_ten
                ) ?><span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Giáo viên đã được phê duyệt</span></span></div>
            </header>

            <main class="dashboard-main">
                <?php if ($bai_lam !== null): ?>
                    <a class="btn btn-outline-primary btn-sm back-link" href="ket_qua_thi.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại kết quả</a>
                    <section class="detail-banner">
                        <h2><?= $escape($bai_lam["ho_ten"]) ?> · <?= $escape($bai_lam["ten_ky_thi"]) ?></h2>
                        <p>
                            <?= $escape($bai_lam["ten_lop"] ?? "Chưa có lớp") ?> · <?= $escape($bai_lam["ten_mon"]) ?> · <?= $escape($bai_lam["ten_de"]) ?><br>
                            Điểm: <?= $bai_lam["diem"] === null ? "Chưa chấm" : $escape(number_format((float) $bai_lam["diem"], 2, ",", "")) ?>
                            · Trạng thái: <?= $escape($ten_trang_thai_bai[$bai_lam["trang_thai"]] ?? $bai_lam["trang_thai"]) ?>
                            · Nộp lúc: <?= $escape(date("d/m/Y H:i", strtotime($bai_lam["thoi_gian_nop"]))) ?>
                        </p>
                    </section>
                    <?php if (count($chi_tiet_cau_hoi) > 0): ?>
                        <section class="answer-list" aria-label="Chi tiết bài làm">
                            <?php foreach ($chi_tiet_cau_hoi as $index => $cau_hoi): ?>
                                <article class="answer-card">
                                    <h3>Câu <?= $index + 1 ?>. <?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                    <div class="answer-options">
                                        <?php foreach ($cac_dap_an as $chu_cai => $cot): ?>
                                            <?php
                                            $la_dap_an_dung = $cau_hoi["dap_an_dung"] === $chu_cai;
                                            $da_chon = $cau_hoi["dap_an_chon"] === $chu_cai;
                                            ?>
                                            <div class="answer-option <?= $la_dap_an_dung ? "correct" : "" ?> <?= $da_chon ? "selected" : "" ?>">
                                                <span class="answer-key"><?= $chu_cai ?>.</span><?= $escape($cau_hoi[$cot]) ?>
                                                <?php if ($la_dap_an_dung): ?><span class="ms-1 fw-semibold">Đáp án đúng</span><?php endif; ?>
                                                <?php if ($da_chon): ?><span class="ms-1 fw-semibold">Học sinh chọn</span><?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="answer-result">
                                        <span>Đáp án học sinh: <?= $cau_hoi["dap_an_chon"] === null ? "Chưa trả lời" : $escape($cau_hoi["dap_an_chon"]) ?></span>
                                        <span><?= $cau_hoi["dung_sai"] === null ? "Chưa chấm câu này" : ((int) $cau_hoi["dung_sai"] === 1 ? "Trả lời đúng" : "Trả lời sai") ?></span>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </section>
                    <?php else: ?>
                        <div class="empty-state" role="status"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Chưa có dữ liệu chi tiết câu trả lời cho bài thi này.</div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="page-heading">
                        <div><h2>Kết quả các kỳ thi của tôi</h2><p>Chỉ hiển thị học sinh đã nộp bài trong kỳ thi do bạn tổ chức. Mức đạt yêu cầu: điểm từ <?= number_format($muc_dat, 1, ",", "") ?> trở lên.</p></div>
                    </div>
                    <section class="stats-grid" aria-label="Thống kê kết quả">
                        <article class="stat-card"><span class="stat-label">Học sinh đã nộp</span><strong class="stat-value"><?= number_format((int) $thong_ke["tong_hoc_sinh"], 0, ",", ".") ?></strong><span class="stat-note"><?= number_format((int) $thong_ke["tong_bai_nop"], 0, ",", ".") ?> bài nộp trong bộ lọc</span></article>
                        <article class="stat-card"><span class="stat-label">Điểm trung bình</span><strong class="stat-value"><?= $thong_ke["diem_trung_binh"] === null ? "—" : number_format((float) $thong_ke["diem_trung_binh"], 2, ",", "") ?></strong><span class="stat-note">Tính trên điểm đã lưu trong CSDL</span></article>
                        <article class="stat-card"><span class="stat-label">Học sinh đạt yêu cầu</span><strong class="stat-value"><?= number_format((int) $thong_ke["so_hoc_sinh_dat"], 0, ",", ".") ?></strong><span class="stat-note">Điểm từ <?= number_format($muc_dat, 1, ",", "") ?> trở lên</span></article>
                    </section>

                    <section class="filter-panel" aria-label="Tìm kiếm và lọc kết quả">
                        <form class="filter-form" method="get" action="ket_qua_thi.php" role="search">
                            <div class="filter-field search">
                                <label for="studentSearch">Tên học sinh</label>
                                <input class="form-control" id="studentSearch" name="ten" type="search" maxlength="100" value="<?= $escape($ten_tim_kiem) ?>" placeholder="Nhập tên học sinh...">
                            </div>
                            <div class="filter-field">
                                <label for="classFilter">Lớp</label>
                                <select class="form-select" id="classFilter" name="lop_hoc_id">
                                    <option value="">Tất cả lớp</option>
                                    <?php foreach ($cac_lop as $lop): ?>
                                        <option value="<?= (int) $lop["id"] ?>" <?= $lop_id === (int) $lop["id"] ? "selected" : "" ?>><?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filter-field">
                                <label for="eventFilter">Kỳ thi</label>
                                <select class="form-select" id="eventFilter" name="ky_thi_id">
                                    <option value="">Tất cả kỳ thi</option>
                                    <?php foreach ($cac_ky_thi as $ky_thi): ?>
                                        <option value="<?= (int) $ky_thi["id"] ?>" <?= $ky_thi_id === (int) $ky_thi["id"] ? "selected" : "" ?>><?= $escape($ky_thi["ten_ky_thi"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Lọc</button>
                            <?php if ($co_bo_loc): ?><a class="btn btn-outline-secondary" href="ket_qua_thi.php">Xóa lọc</a><?php endif; ?>
                        </form>
                    </section>

                    <section class="results-panel" aria-labelledby="resultsTitle">
                        <div class="results-panel-header">
                            <div><h3 id="resultsTitle">Danh sách bài đã nộp</h3><p><?= number_format(count($ket_qua), 0, ",", ".") ?> bài nộp phù hợp</p></div>
                        </div>
                        <?php if (count($ket_qua) > 0): ?>
                            <div class="table-responsive">
                                <table class="table results-table align-middle">
                                    <thead><tr><th scope="col">Học sinh</th><th scope="col">Lớp</th><th scope="col">Kỳ thi</th><th scope="col">Môn học</th><th scope="col">Điểm</th><th scope="col">Thời gian nộp</th><th scope="col">Trạng thái</th><th scope="col">Chi tiết</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($ket_qua as $dong): ?>
                                            <tr>
                                                <td><span class="student-name"><?= $escape($dong["ten_hoc_sinh"]) ?></span><span class="subtext"><?= $escape($dong["ten_de"]) ?></span></td>
                                                <td><?= $escape($dong["ten_lop"] ?? "—") ?></td>
                                                <td><?= $escape($dong["ten_ky_thi"]) ?></td>
                                                <td><?= $escape($dong["ten_mon"]) ?></td>
                                                <td><span class="score"><?= $dong["diem"] === null ? "—" : $escape(number_format((float) $dong["diem"], 2, ",", "")) ?></span></td>
                                                <td><?= $escape(date("d/m/Y H:i", strtotime($dong["thoi_gian_nop"]))) ?></td>
                                                <td><span class="status-badge <?= $dong["trang_thai"] === "da_cham" ? "graded" : "" ?>"><?= $escape($ten_trang_thai_bai[$dong["trang_thai"]] ?? $dong["trang_thai"]) ?></span></td>
                                                <td><a class="btn btn-outline-primary btn-detail" href="ket_qua_thi.php?bai_lam_id=<?= (int) $dong["bai_lam_id"] ?>"><i class="bi bi-eye me-1" aria-hidden="true"></i>Xem</a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state" role="status">
                                <i class="bi bi-clipboard2-check" aria-hidden="true"></i>
                                Chưa có kết quả thi. Kết quả sẽ xuất hiện khi học sinh hoàn thành và nộp bài.
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <script>
        (() => {
            const sidebar = document.getElementById("teacherSidebar");
            const backdrop = document.getElementById("sidebarBackdrop");
            const toggle = document.getElementById("menuToggle");
            const setMenuOpen = (isOpen) => {
                sidebar.classList.toggle("is-open", isOpen);
                backdrop.classList.toggle("is-open", isOpen);
                toggle.setAttribute("aria-expanded", String(isOpen));
            };
            toggle.addEventListener("click", () => setMenuOpen(!sidebar.classList.contains("is-open")));
            backdrop.addEventListener("click", () => setMenuOpen(false));
            sidebar.querySelectorAll("a[aria-disabled='true']").forEach((link) => link.addEventListener("click", (event) => event.preventDefault()));
            sidebar.querySelectorAll("a:not([aria-disabled='true'])").forEach((link) => link.addEventListener("click", () => setMenuOpen(false)));
        })();
    </script>
</body>
</html>
