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

$id_giao_vien = (int) $_SESSION["user_id"];
$khoi_loc = isset($_GET["khoi"]) && is_string($_GET["khoi"])
    ? trim($_GET["khoi"])
    : "";
if (!in_array($khoi_loc, ["10", "11", "12"], true)) {
    $khoi_loc = "";
}
$tu_khoa = isset($_GET["q"]) && is_string($_GET["q"])
    ? trim($_GET["q"])
    : "";
$lop_id_duoc_chon = null;
$loi_tham_so_lop = false;
if (array_key_exists("lop_id", $_GET)) {
    $lop_id_duoc_chon = is_string($_GET["lop_id"])
        ? filter_var($_GET["lop_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;
    $loi_tham_so_lop = $lop_id_duoc_chon === false;
    if ($loi_tham_so_lop) {
        $lop_id_duoc_chon = null;
    }
}

$giao_vien = null;
$danh_sach_lop = [];
$thong_ke = ["so_lop" => 0, "so_mon" => 0, "tong_hoc_sinh" => 0];
$lop_duoc_chon = null;
$cac_mon_cua_lop = [];
$danh_sach_hoc_sinh = [];
$loi_tai_du_lieu = false;
$lop_khong_duoc_phep = false;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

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

    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT pc.lop_hoc_id) AS so_lop,
                COUNT(DISTINCT pc.mon_hoc_id) AS so_mon,
                COUNT(DISTINCT hs.id) AS tong_hoc_sinh
         FROM phan_cong_giang_day AS pc
         LEFT JOIN nguoi_dung AS hs
           ON hs.lop_hoc_id = pc.lop_hoc_id
          AND hs.vai_tro = 'hocsinh'
         WHERE pc.giao_vien_id = :giao_vien_id"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $thong_ke = $stmt->fetch() ?: $thong_ke;

    $sql_lop =
        "SELECT l.id AS lop_id, l.ten_lop, l.khoi_lop, l.nam_hoc,
                m.id AS mon_id, m.ten_mon,
                (SELECT COUNT(*)
                 FROM nguoi_dung AS hs
                 WHERE hs.lop_hoc_id = l.id
                   AND hs.vai_tro = 'hocsinh') AS si_so
         FROM phan_cong_giang_day AS pc
         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
         INNER JOIN mon_hoc AS m ON m.id = pc.mon_hoc_id
         WHERE pc.giao_vien_id = :giao_vien_id";
    $tham_so_lop = ["giao_vien_id" => $id_giao_vien];

    if ($khoi_loc !== "") {
        $sql_lop .= " AND l.khoi_lop = :khoi_lop";
        $tham_so_lop["khoi_lop"] = $khoi_loc;
    }
    if ($tu_khoa !== "") {
        $sql_lop .= " AND (l.ten_lop LIKE :tu_khoa_lop OR m.ten_mon LIKE :tu_khoa_mon)";
        $tham_so_lop["tu_khoa_lop"] = "%" . $tu_khoa . "%";
        $tham_so_lop["tu_khoa_mon"] = "%" . $tu_khoa . "%";
    }
    $sql_lop .= " ORDER BY CAST(l.khoi_lop AS UNSIGNED), l.ten_lop, l.nam_hoc DESC, m.ten_mon";

    $stmt = $conn->prepare($sql_lop);
    $stmt->execute($tham_so_lop);
    foreach ($stmt->fetchAll() as $dong) {
        $id_lop = (int) $dong["lop_id"];
        if (!isset($danh_sach_lop[$id_lop])) {
            $danh_sach_lop[$id_lop] = [
                "id" => $id_lop,
                "ten_lop" => (string) $dong["ten_lop"],
                "khoi_lop" => (string) $dong["khoi_lop"],
                "nam_hoc" => (string) ($dong["nam_hoc"] ?? ""),
                "si_so" => (int) $dong["si_so"],
                "mon_hoc" => [],
            ];
        }
        $danh_sach_lop[$id_lop]["mon_hoc"][(int) $dong["mon_id"]] = (string) $dong["ten_mon"];
    }

    if ($loi_tham_so_lop) {
        $lop_khong_duoc_phep = true;
    } elseif ($lop_id_duoc_chon !== null) {
        $stmt = $conn->prepare(
            "SELECT l.id, l.ten_lop, l.khoi_lop, l.nam_hoc
             FROM phan_cong_giang_day AS pc
             INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
             WHERE pc.giao_vien_id = :giao_vien_id
               AND pc.lop_hoc_id = :lop_hoc_id
             LIMIT 1"
        );
        $stmt->execute([
            "giao_vien_id" => $id_giao_vien,
            "lop_hoc_id" => $lop_id_duoc_chon,
        ]);
        $lop_duoc_chon = $stmt->fetch();

        if (!$lop_duoc_chon) {
            $lop_khong_duoc_phep = true;
        } else {
            $stmt = $conn->prepare(
                "SELECT DISTINCT m.ten_mon
                 FROM phan_cong_giang_day AS pc
                 INNER JOIN mon_hoc AS m ON m.id = pc.mon_hoc_id
                 WHERE pc.giao_vien_id = :giao_vien_id
                   AND pc.lop_hoc_id = :lop_hoc_id
                 ORDER BY m.ten_mon"
            );
            $stmt->execute([
                "giao_vien_id" => $id_giao_vien,
                "lop_hoc_id" => $lop_id_duoc_chon,
            ]);
            $cac_mon_cua_lop = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $stmt = $conn->prepare(
                "SELECT hs.id, hs.ho_ten, hs.ten_dang_nhap, hs.email
                 FROM nguoi_dung AS hs
                 WHERE hs.vai_tro = 'hocsinh'
                   AND hs.lop_hoc_id = :lop_hoc_id
                   AND EXISTS (
                       SELECT 1
                       FROM phan_cong_giang_day AS pc
                       WHERE pc.giao_vien_id = :giao_vien_id
                         AND pc.lop_hoc_id = hs.lop_hoc_id
                   )
                 ORDER BY hs.ho_ten, hs.ten_dang_nhap, hs.id"
            );
            $stmt->execute([
                "lop_hoc_id" => $lop_id_duoc_chon,
                "giao_vien_id" => $id_giao_vien,
            ]);
            $danh_sach_hoc_sinh = $stmt->fetchAll();
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    $loi_tai_du_lieu = true;
}

if ($lop_khong_duoc_phep) {
    http_response_code(404);
}

$ho_ten = (string) ($giao_vien["ho_ten"] ?? $_SESSION["ho_ten"] ?? "Giáo viên");
$tham_so_bo_loc = [];
if ($khoi_loc !== "") {
    $tham_so_bo_loc["khoi"] = $khoi_loc;
}
if ($tu_khoa !== "") {
    $tham_so_bo_loc["q"] = $tu_khoa;
}
$url_quay_lai = "lop_giang_day.php" . ($tham_so_bo_loc ? "?" . http_build_query($tham_so_bo_loc) : "");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Danh sách lớp giảng dạy và học sinh được phân công cho giáo viên.">
    <title>Lớp giảng dạy | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .teacher-nav-link { display: flex; min-height: 43px; align-items: center; gap: 12px; padding: 0 12px; border-radius: 9px; color: #596b87; font-size: 12px; font-weight: 600; }
        .teacher-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .teacher-nav-link:hover, .teacher-nav-link.active { background: #edf5ff; color: #0878f9; }
        .teacher-nav-link.active i { color: #0878f9; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .teacher-nav-link.logout, .teacher-nav-link.logout i { color: #d04d58; }
        .teacher-content { min-height: 100vh; min-width: 0; margin-left: 264px; }
        .dashboard-topbar { position: sticky; z-index: 10; top: 0; display: flex; min-width: 0; min-height: 76px; align-items: center; justify-content: space-between; gap: 16px; padding: 12px clamp(20px, 4vw, 54px); border-bottom: 1px solid #e9eef6; background: rgba(255, 255, 255, .96); }
        .topbar-heading { display: flex; min-width: 0; flex: 1 1 auto; align-items: center; gap: 10px; }
        .topbar-heading > div { min-width: 0; }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .teacher-profile { display: flex; min-width: 0; flex: 0 0 auto; align-items: center; gap: 10px; }
        .profile-copy { display: grid; }
        .profile-avatar { display: grid; width: 39px; height: 39px; flex: 0 0 39px; place-items: center; overflow: hidden; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { display: block; width: 39px; height: 39px; flex: 0 0 39px; border-radius: 50%; object-fit: cover; }
        .profile-name { color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); min-width: 0; margin: 0 auto; padding: 32px clamp(20px, 4vw, 54px) 48px; }
        .page-heading { display: flex; align-items: center; gap: 14px; margin-bottom: 22px; }
        .page-heading > div { min-width: 0; }
        .page-heading-icon { display: grid; width: 48px; height: 48px; flex: 0 0 48px; place-items: center; border-radius: 12px; background: #e8f2ff; color: #0878f9; font-size: 22px; }
        .page-heading h2 { margin: 0; color: var(--navy); font-size: 21px; font-weight: 700; }
        .page-heading p { margin: 5px 0 0; color: var(--muted); font-size: 12px; }
        .stats-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 24px; }
        .stats-grid > *, .content-panel { min-width: 0; }
        .stat-card, .content-panel { border: 1px solid #e7edf5; border-radius: 10px; background: #fff; box-shadow: 0 4px 14px rgba(31, 57, 91, .035); }
        .stat-card { padding: 17px 19px; }
        .stat-label { color: #687991; font-size: 11px; font-weight: 600; }
        .stat-value { display: block; margin-top: 7px; color: #203452; font-size: 27px; font-weight: 700; line-height: 1.15; }
        .stat-note { display: block; margin-top: 5px; color: #8997aa; font-size: 10px; }
        .content-panel { overflow: hidden; margin-bottom: 20px; }
        .panel-heading { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 17px 20px; border-bottom: 1px solid #edf1f6; }
        .panel-heading h3 { margin: 0; color: #203452; font-size: 14px; font-weight: 700; }
        .panel-heading p { margin: 4px 0 0; color: #8290a4; font-size: 11px; }
        .filter-form { display: flex; flex-wrap: wrap; align-items: end; gap: 10px; padding: 16px 20px; border-bottom: 1px solid #edf1f6; }
        .filter-field { display: grid; min-width: 0; gap: 5px; }
        .filter-field label { color: #586b86; font-size: 10px; font-weight: 600; }
        .filter-form .form-control, .filter-form .form-select { min-height: 38px; border-color: #dce5f0; border-radius: 7px; font-size: 11px; }
        .filter-search { width: min(100%, 290px); }
        .filter-grade { width: 145px; }
        .filter-actions { display: flex; gap: 7px; }
        .filter-actions .btn { min-height: 38px; font-size: 11px; }
        .table-wrap { width: 100%; max-width: 100%; min-width: 0; overflow-x: auto; }
        .assignment-table { width: 100%; border-collapse: collapse; }
        .assignment-table th { padding: 11px 15px; background: #f8fafd; color: #718198; font-size: 10px; font-weight: 700; text-align: left; white-space: nowrap; }
        .assignment-table td { padding: 14px 15px; border-top: 1px solid #edf1f6; color: #40536f; font-size: 11px; vertical-align: middle; }
        .class-name { color: #203452; font-weight: 700; }
        .subject-list { display: flex; flex-wrap: wrap; gap: 5px; }
        .subject-tag { display: inline-flex; align-items: center; gap: 5px; padding: 5px 8px; border-radius: 5px; background: #edf5ff; color: #1768b5; font-size: 10px; font-weight: 600; }
        .student-count { color: #203452; font-weight: 700; white-space: nowrap; }
        .view-button { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; font-size: 10px; }
        .empty-state { padding: 34px 18px; color: #75849a; font-size: 12px; text-align: center; }
        .empty-state i { display: block; margin-bottom: 9px; color: #9aabc1; font-size: 25px; }
        .student-table th, .student-table td { padding-right: 19px; padding-left: 19px; }
        .student-table td { overflow-wrap: anywhere; }
        .panel-heading .btn { font-size: 10px; }
        @media (max-width: 900px) {
            .teacher-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .teacher-sidebar.is-open { transform: translateX(0); }
            .teacher-content { margin-left: 0; }
            .sidebar-backdrop { position: fixed; z-index: 19; inset: 0; display: none; border: 0; background: rgba(16, 34, 58, .34); }
            .sidebar-backdrop.is-visible { display: block; }
            .mobile-menu-button { display: grid; width: 36px; height: 36px; flex: 0 0 36px; place-items: center; border: 1px solid #dfe7f1; border-radius: 7px; background: #fff; color: #40536f; }
            .topbar-heading { display: flex; align-items: center; gap: 10px; }
        }
        @media (min-width: 901px) { .mobile-menu-button { display: none; } }
        @media (max-width: 640px) {
            .dashboard-topbar { min-height: 68px; padding: 10px 15px; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle, .profile-role { display: none; }
            .profile-name { max-width: 100px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .dashboard-main { padding: 24px 15px 36px; }
            .page-heading h2 { font-size: 18px; }
            .stats-grid { grid-template-columns: 1fr; gap: 9px; }
            .stat-card { padding: 13px 15px; }
            .stat-value { font-size: 23px; }
            .filter-form { align-items: stretch; padding: 14px; }
            .filter-search, .filter-grade { width: 100%; }
            .filter-actions { width: 100%; }
            .filter-actions .btn { flex: 1; }
            .panel-heading { align-items: flex-start; padding: 14px; }
        }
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
            <nav class="teacher-nav" aria-label="Điều hướng giáo viên">
                <a class="teacher-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
                <a class="teacher-nav-link active" href="lop_giang_day.php" aria-current="page"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i><span>Lớp giảng dạy</span></a>
                <a class="teacher-nav-link" href="quan_ly_cau_hoi.php"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
                <a class="teacher-nav-link" href="quan_ly_de_thi.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
                <a class="teacher-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span></a>
                <a class="teacher-nav-link" href="ket_qua_thi.php"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
                <a class="teacher-nav-link" href="danh_sach_giao_vien.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách giáo viên</span></a>
                <a class="teacher-nav-link" href="ho_so.php"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
            </nav>
            <div class="sidebar-bottom">
                <a class="teacher-nav-link logout" href="../dang_xuat.php"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span></a>
            </div>
        </aside>
        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

        <div class="teacher-content">
            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="teacherSidebar" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
                    <div><h1 class="topbar-title">Lớp giảng dạy</h1><p class="topbar-subtitle">Các lớp được phân công cho tài khoản của bạn</p></div>
                </div>
                <div class="teacher-profile">
                    <?= hien_thi_avatar_giao_vien(
                        isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                        $ho_ten
                    ) ?>
                    <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Giáo viên đã được phê duyệt</span></span>
                </div>
            </header>

            <main class="dashboard-main">
                <section class="page-heading" aria-labelledby="pageTitle">
                    <span class="page-heading-icon"><i class="bi bi-easel2" aria-hidden="true"></i></span>
                    <div><h2 id="pageTitle">Lớp giảng dạy</h2><p>Danh sách lớp, môn phụ trách và học sinh theo phân công hiện tại.</p></div>
                </section>

                <?php if ($loi_tai_du_lieu): ?>
                    <div class="alert alert-danger" role="alert">Không thể tải dữ liệu lớp giảng dạy lúc này.</div>
                <?php else: ?>
                    <section class="stats-grid" aria-label="Thống kê lớp giảng dạy">
                        <article class="stat-card"><span class="stat-label">Số lớp được phân công</span><strong class="stat-value"><?= number_format((int) $thong_ke["so_lop"], 0, ",", ".") ?></strong><span class="stat-note">Lớp có ít nhất một môn được giao</span></article>
                        <article class="stat-card"><span class="stat-label">Số môn giảng dạy</span><strong class="stat-value"><?= number_format((int) $thong_ke["so_mon"], 0, ",", ".") ?></strong><span class="stat-note">Các môn có phân công cho bạn</span></article>
                        <article class="stat-card"><span class="stat-label">Tổng số học sinh</span><strong class="stat-value"><?= number_format((int) $thong_ke["tong_hoc_sinh"], 0, ",", ".") ?></strong><span class="stat-note">Học sinh duy nhất trong các lớp được giao</span></article>
                    </section>

                    <?php if ($lop_khong_duoc_phep): ?>
                        <div class="alert alert-warning" role="alert">Không tìm thấy lớp hoặc bạn không được phân công vào lớp này.</div>
                    <?php endif; ?>

                    <section class="content-panel" aria-labelledby="classListTitle">
                        <div class="panel-heading"><div><h3 id="classListTitle">Danh sách lớp</h3><p>Mỗi lớp chỉ xuất hiện một lần, kèm toàn bộ môn được phân công.</p></div></div>
                        <form class="filter-form" method="GET" action="lop_giang_day.php">
                            <div class="filter-field filter-search"><label for="searchClasses">Tìm lớp hoặc môn học</label><input class="form-control" id="searchClasses" type="search" name="q" value="<?= $escape($tu_khoa) ?>" placeholder="Nhập tên lớp hoặc môn"></div>
                            <div class="filter-field filter-grade"><label for="gradeFilter">Khối</label><select class="form-select" id="gradeFilter" name="khoi"><option value="">Tất cả khối</option><?php foreach (["10", "11", "12"] as $khoi): ?><option value="<?= $khoi ?>" <?= $khoi_loc === $khoi ? "selected" : "" ?>>Khối <?= $khoi ?></option><?php endforeach; ?></select></div>
                            <div class="filter-actions"><button class="btn btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a class="btn btn-outline-secondary" href="lop_giang_day.php">Xóa lọc</a></div>
                        </form>
                        <?php if ($danh_sach_lop): ?>
                            <div class="table-wrap">
                                <table class="assignment-table">
                                    <thead><tr><th>Lớp</th><th>Khối</th><th>Năm học</th><th>Môn giảng dạy</th><th>Sĩ số</th><th></th></tr></thead>
                                    <tbody>
                                        <?php foreach ($danh_sach_lop as $lop): ?>
                                            <?php $url_xem_lop = "lop_giang_day.php?" . http_build_query(array_merge($tham_so_bo_loc, ["lop_id" => $lop["id"]])); ?>
                                            <tr>
                                                <td><span class="class-name"><?= $escape($lop["ten_lop"]) ?></span></td>
                                                <td><?= $escape($lop["khoi_lop"]) ?></td>
                                                <td><?= $escape($lop["nam_hoc"] !== "" ? $lop["nam_hoc"] : "—") ?></td>
                                                <td><div class="subject-list"><?php foreach ($lop["mon_hoc"] as $ten_mon): ?><span class="subject-tag"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($ten_mon) ?></span><?php endforeach; ?></div></td>
                                                <td><span class="student-count"><?= number_format((int) $lop["si_so"], 0, ",", ".") ?></span></td>
                                                <td><a class="btn btn-sm btn-outline-primary view-button" href="<?= $escape($url_xem_lop) ?>"><i class="bi bi-people" aria-hidden="true"></i>Xem danh sách học sinh</a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state"><i class="bi bi-journal-x" aria-hidden="true"></i><?php if ($khoi_loc !== "" || $tu_khoa !== ""): ?>Không có lớp nào khớp với bộ lọc hiện tại.<?php else: ?>Tài khoản hiện chưa có lớp được phân công.<?php endif; ?></div>
                        <?php endif; ?>
                    </section>

                    <?php if ($lop_duoc_chon): ?>
                        <section class="content-panel" id="danh-sach-hoc-sinh" aria-labelledby="studentListTitle">
                            <div class="panel-heading">
                                <div><h3 id="studentListTitle">Học sinh lớp <?= $escape($lop_duoc_chon["ten_lop"]) ?></h3><p>Khối <?= $escape($lop_duoc_chon["khoi_lop"]) ?> · Năm học <?= $escape($lop_duoc_chon["nam_hoc"] ?? "—") ?> · Môn: <?= $escape(implode(", ", $cac_mon_cua_lop)) ?></p></div>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= $escape($url_quay_lai) ?>"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</a>
                            </div>
                            <?php if ($danh_sach_hoc_sinh): ?>
                                <div class="table-wrap">
                                    <table class="assignment-table student-table">
                                        <thead><tr><th>STT</th><th>Họ tên</th><th>Tên đăng nhập</th><th>Email</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($danh_sach_hoc_sinh as $chi_so => $hoc_sinh): ?>
                                                <tr><td><?= number_format($chi_so + 1, 0, ",", ".") ?></td><td class="class-name"><?= $escape($hoc_sinh["ho_ten"]) ?></td><td><?= $escape($hoc_sinh["ten_dang_nhap"]) ?></td><td><?= $escape($hoc_sinh["email"] ?? "") !== "" ? $escape($hoc_sinh["email"]) : "—" ?></td></tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="empty-state"><i class="bi bi-person-x" aria-hidden="true"></i>Lớp này hiện chưa có học sinh.</div>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <script>
        const sidebar = document.getElementById("teacherSidebar");
        const sidebarBackdrop = document.getElementById("sidebarBackdrop");
        const menuToggle = document.getElementById("menuToggle");
        const closeMenu = () => {
            sidebar.classList.remove("is-open");
            sidebarBackdrop.classList.remove("is-visible");
            menuToggle.setAttribute("aria-expanded", "false");
        };
        menuToggle.addEventListener("click", () => {
            const isOpen = sidebar.classList.toggle("is-open");
            sidebarBackdrop.classList.toggle("is-visible", isOpen);
            menuToggle.setAttribute("aria-expanded", String(isOpen));
        });
        sidebarBackdrop.addEventListener("click", closeMenu);
    </script>
</body>
</html>