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
$nhan_trang_thai_bai_lam = static function (string $trang_thai): string {
    switch ($trang_thai) {
        case "da_cham":
            return "Đã chấm";
        case "da_nop":
            return "Đã nộp";
        case "dang_lam":
            return "Đang làm";
        default:
            return "Không xác định";
    }
};

try {
    $stmt = $conn->prepare(
        "SELECT u.id, u.ho_ten, u.anh_dai_dien, u.ten_dang_nhap, l.id AS lop_hoc_id,
                l.ten_lop, l.khoi_lop, l.nam_hoc
         FROM nguoi_dung AS u
         LEFT JOIN lop_hoc AS l ON l.id = u.lop_hoc_id
         WHERE u.id = :id
           AND u.vai_tro = 'hocsinh'
         LIMIT 1"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $hoc_sinh = $stmt->fetch();

    if (!$hoc_sinh) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $danh_sach_ky_thi = [];
    if ($hoc_sinh["lop_hoc_id"] !== null) {
        $stmt = $conn->prepare(
            "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                    m.ten_mon,
                    CASE
                        WHEN k.ngay_ket_thuc <= NOW() THEN 'da_ket_thuc'
                        WHEN k.ngay_bat_dau > NOW() THEN 'chua_bat_dau'
                        ELSE 'dang_dien_ra'
                    END AS trang_thai_hien_thi
             FROM ky_thi AS k
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             WHERE k.lop_hoc_id = :lop_hoc_id
             ORDER BY k.ngay_bat_dau DESC, k.id DESC"
        );
        $stmt->execute(["lop_hoc_id" => $hoc_sinh["lop_hoc_id"]]);
        $danh_sach_ky_thi = $stmt->fetchAll();
    }

    $stmt = $conn->prepare(
        "SELECT SUM(
                    CASE
                        WHEN trang_thai IN ('da_nop', 'da_cham')
                          OR thoi_gian_nop IS NOT NULL
                        THEN 1 ELSE 0
                    END
                ) AS bai_da_hoan_thanh,
                AVG(
                    CASE
                        WHEN trang_thai = 'da_cham' AND diem IS NOT NULL
                        THEN diem ELSE NULL
                    END
                ) AS diem_trung_binh
         FROM bai_lam
         WHERE hoc_sinh_id = :hoc_sinh_id"
    );
    $stmt->execute(["hoc_sinh_id" => $hoc_sinh["id"]]);
    $thong_ke_bai_lam = $stmt->fetch();

    $stmt = $conn->prepare(
        "SELECT bl.id, bl.trang_thai, bl.diem, bl.thoi_gian_bat_dau, bl.thoi_gian_nop,
                k.ten_ky_thi, m.ten_mon
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         WHERE bl.hoc_sinh_id = :hoc_sinh_id
         ORDER BY COALESCE(bl.thoi_gian_nop, bl.thoi_gian_bat_dau) DESC, bl.id DESC"
    );
    $stmt->execute(["hoc_sinh_id" => $hoc_sinh["id"]]);
    $lich_su_bai_lam = $stmt->fetchAll();

    $stmt = $conn->query(
        "SELECT id, ten_lop, khoi_lop, nam_hoc
         FROM lop_hoc
         WHERE khoi_lop IN ('10', '11', '12')
         ORDER BY CAST(khoi_lop AS UNSIGNED), ten_lop"
    );
    $danh_sach_lop = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải dữ liệu Dashboard học sinh lúc này.");
}

$ho_ten = (string) $hoc_sinh["ho_ten"];
$ten_viet_tat = function_exists("mb_substr")
    ? mb_substr($ho_ten, 0, 1, "UTF-8")
    : substr($ho_ten, 0, 1);
$so_ky_thi_sap_dien_ra = 0;
foreach ($danh_sach_ky_thi as $ky_thi) {
    if ($ky_thi["trang_thai_hien_thi"] === "chua_bat_dau") {
        $so_ky_thi_sap_dien_ra++;
    }
}
$diem_trung_binh = $thong_ke_bai_lam["diem_trung_binh"] === null
    ? "—"
    : number_format((float) $thong_ke_bai_lam["diem_trung_binh"], 2, ",", ".");
$ket_qua_thi = array_values(array_filter(
    $lich_su_bai_lam,
    static function (array $bai_lam): bool {
        return $bai_lam["trang_thai"] === "da_cham" && $bai_lam["diem"] !== null;
    }
));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Dashboard học tập dành cho học sinh.">
    <title>Dashboard học sinh | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body {
            min-height: 100vh;
            background: #f4f7fc;
        }

        .student-layout {
            min-height: 100vh;
        }

        .student-sidebar {
            position: fixed;
            z-index: 20;
            inset: 0 auto 0 0;
            display: flex;
            width: 264px;
            flex-direction: column;
            padding: 23px 16px 18px;
            border-right: 1px solid #e8eef7;
            background: #fff;
        }

        .student-brand {
            display: flex;
            min-height: 54px;
            align-items: center;
            gap: 10px;
            margin: 0 9px 32px;
            color: var(--navy);
        }

        .student-brand .brand-mark {
            width: 48px;
            height: 48px;
        }

        .student-brand .brand-copy strong {
            font-size: 10px;
        }

        .student-brand .brand-copy small {
            color: var(--muted);
            font-size: 8px;
        }

        .sidebar-caption {
            margin: 0 12px 10px;
            color: #91a0b8;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .8px;
            text-transform: uppercase;
        }

        .student-nav {
            display: grid;
            gap: 5px;
        }

        .student-nav-link {
            display: flex;
            min-height: 43px;
            align-items: center;
            gap: 12px;
            padding: 0 12px;
            border-radius: 9px;
            color: #596b87;
            font-size: 12px;
            font-weight: 600;
            transition: background .15s ease, color .15s ease;
        }

        .student-nav-link i {
            width: 18px;
            color: #8091aa;
            font-size: 16px;
            text-align: center;
        }

        .student-nav-link:hover,
        .student-nav-link.active {
            background: #edf5ff;
            color: #0878f9;
        }

        .student-nav-link.active i {
            color: #0878f9;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 14px;
            border-top: 1px solid #edf1f7;
        }

        .student-nav-link.logout,
        .student-nav-link.logout i {
            color: #d04d58;
        }

        .student-content {
            min-height: 100vh;
            margin-left: 264px;
        }

        .dashboard-topbar {
            position: sticky;
            z-index: 10;
            top: 0;
            display: flex;
            min-height: 76px;
            align-items: center;
            justify-content: space-between;
            padding: 12px clamp(20px, 4vw, 54px);
            border-bottom: 1px solid #e9eef6;
            background: rgba(255, 255, 255, .96);
            backdrop-filter: blur(12px);
        }

        .topbar-title {
            margin: 0;
            color: var(--navy);
            font-size: 17px;
            font-weight: 700;
        }

        .topbar-subtitle {
            margin: 3px 0 0;
            color: var(--muted);
            font-size: 11px;
        }

        .student-profile {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .profile-avatar {
            display: grid;
            width: 39px;
            height: 39px;
            place-items: center;
            border-radius: 50%;
            background: #e8f2ff;
            color: #0878f9;
            font-size: 15px;
            font-weight: 700;
        }
        .profile-avatar-image { object-fit: cover; }

        .profile-name {
            display: block;
            color: #203452;
            font-size: 11px;
            font-weight: 700;
        }

        .profile-role {
            display: block;
            margin-top: 2px;
            color: #8391a7;
            font-size: 10px;
        }

        .dashboard-main {
            width: min(100%, 1440px);
            margin: 0 auto;
            padding: 34px clamp(20px, 4vw, 54px) 48px;
        }

        .welcome-panel {
            position: relative;
            display: flex;
            min-height: 180px;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            overflow: hidden;
            padding: 30px 34px;
            border-radius: 16px;
            background: linear-gradient(112deg, #0a67d8 0%, #1686ff 100%);
            box-shadow: 0 12px 28px rgba(8, 120, 249, .16);
            color: #fff;
        }

        .welcome-panel::after {
            position: absolute;
            top: -100px;
            right: 11%;
            width: 280px;
            height: 280px;
            border: 1px solid rgba(255, 255, 255, .15);
            border-radius: 50%;
            box-shadow: 0 0 0 35px rgba(255, 255, 255, .05), 0 0 0 70px rgba(255, 255, 255, .035);
            content: "";
        }

        .welcome-copy,
        .welcome-icon {
            position: relative;
            z-index: 1;
        }

        .welcome-kicker {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 10px;
            color: #d8eaff;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .7px;
            text-transform: uppercase;
        }

        .welcome-panel h2 {
            margin: 0 0 8px;
            font-size: clamp(20px, 2.3vw, 27px);
            font-weight: 700;
        }

        .welcome-panel p {
            max-width: 620px;
            margin: 0;
            color: #e8f3ff;
            font-size: 12px;
            line-height: 1.7;
        }

        .welcome-icon {
            display: grid;
            width: 90px;
            height: 90px;
            flex: 0 0 90px;
            place-items: center;
            border: 1px solid rgba(255, 255, 255, .25);
            border-radius: 24px;
            background: rgba(255, 255, 255, .14);
            color: #fff;
            font-size: 42px;
        }

        .section-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 16px;
            margin: 30px 0 15px;
            scroll-margin-top: 95px;
        }

        .section-heading h2 {
            margin: 0;
            color: var(--navy);
            font-size: 15px;
            font-weight: 700;
        }

        .section-heading p {
            margin: 5px 0 0;
            color: var(--muted);
            font-size: 11px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
        }

        .stat-card {
            min-height: 144px;
            padding: 19px 18px;
            border: 1px solid #e9eef6;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(28, 59, 102, .035);
        }

        .stat-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .stat-label {
            color: #71819a;
            font-size: 11px;
            font-weight: 600;
        }

        .stat-icon {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 10px;
            background: #edf5ff;
            color: #0878f9;
            font-size: 17px;
        }

        .stat-card:nth-child(2) .stat-icon {
            background: #eef8f4;
            color: #20a477;
        }

        .stat-card:nth-child(3) .stat-icon {
            background: #fff6e8;
            color: #df9220;
        }

        .stat-card:nth-child(4) .stat-icon {
            background: #f3efff;
            color: #8261d3;
        }

        .stat-value {
            display: block;
            margin-top: 15px;
            color: #142d51;
            font-size: 27px;
            font-weight: 700;
            line-height: 1;
        }

        .stat-note {
            display: block;
            margin-top: 7px;
            color: #96a2b4;
            font-size: 10px;
        }

        .data-card {
            overflow: hidden;
            border: 1px solid #e9eef6;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(28, 59, 102, .035);
        }

        .data-card .table {
            min-width: 690px;
            color: #425571;
            font-size: 11px;
        }

        .data-card .table th {
            padding: 13px 16px;
            color: #71819a;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .data-card .table td {
            padding: 13px 16px;
            vertical-align: middle;
        }

        .exam-name {
            display: block;
            color: #203452;
            font-weight: 700;
        }

        .exam-subtitle {
            display: block;
            margin-top: 3px;
            color: #8a98ad;
            font-size: 10px;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 8px;
            border-radius: 20px;
            background: #fff6e8;
            color: #b87910;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-badge.is-active,
        .status-badge.is-graded {
            background: #eaf8f1;
            color: #178657;
        }

        .status-badge.is-ended {
            background: #f0f2f6;
            color: #68768b;
        }

        .status-badge.is-working {
            background: #edf5ff;
            color: #1766bd;
        }

        .empty-state {
            padding: 38px 18px;
            color: #8391a7;
            font-size: 12px;
            text-align: center;
        }

        .empty-state i {
            display: block;
            margin-bottom: 9px;
            color: #91bfff;
            font-size: 27px;
        }

        .class-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
        }

        .class-card {
            min-height: 100px;
            padding: 17px;
            border: 1px solid #e9eef6;
            border-radius: 12px;
            background: #fff;
        }

        .class-card.is-current {
            border-color: #8bbdff;
            background: #f3f8ff;
            box-shadow: 0 5px 18px rgba(28, 103, 196, .08);
        }

        .class-card strong {
            display: block;
            color: #203452;
            font-size: 12px;
        }

        .class-card span {
            display: block;
            margin-top: 7px;
            color: #8391a7;
            font-size: 10px;
        }

        .profile-card {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            padding: 22px;
            border: 1px solid #e9eef6;
            border-radius: 13px;
            background: #fff;
        }

        .profile-field span {
            display: block;
            margin-bottom: 5px;
            color: #8391a7;
            font-size: 10px;
        }

        .profile-field strong {
            color: #203452;
            font-size: 12px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .mobile-menu-button,
        .sidebar-backdrop {
            display: none;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 767.98px) {
            .student-sidebar {
                transform: translateX(-100%);
                transition: transform .2s ease;
            }

            .student-sidebar.is-open {
                transform: translateX(0);
            }

            .sidebar-backdrop.is-open {
                position: fixed;
                z-index: 15;
                inset: 0;
                display: block;
                border: 0;
                background: rgba(16, 40, 88, .42);
            }

            .student-content {
                margin-left: 0;
            }

            .dashboard-topbar {
                min-height: 68px;
                padding: 10px 18px;
            }

            .topbar-title {
                font-size: 14px;
            }

            .topbar-subtitle {
                display: none;
            }

            .mobile-menu-button {
                display: inline-grid;
                width: 36px;
                height: 36px;
                flex: 0 0 36px;
                place-items: center;
                margin-right: 11px;
                border: 1px solid #e5edf8;
                border-radius: 9px;
                background: #fff;
                color: #31567f;
                font-size: 18px;
            }

            .topbar-heading {
                display: flex;
                align-items: center;
            }

            .profile-copy {
                display: none;
            }

            .dashboard-main {
                padding: 22px 16px 32px;
            }

            .welcome-panel {
                min-height: 160px;
                padding: 23px 20px;
            }

            .welcome-icon {
                width: 58px;
                height: 58px;
                flex-basis: 58px;
                border-radius: 17px;
                font-size: 28px;
            }

            .class-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                min-height: 132px;
                padding: 14px 12px;
            }

            .stat-label {
                max-width: 100px;
                font-size: 10px;
            }

            .stat-icon {
                width: 33px;
                height: 33px;
                font-size: 15px;
            }

            .stat-value {
                font-size: 24px;
            }

            .welcome-panel {
                gap: 12px;
            }

            .welcome-panel p {
                font-size: 11px;
            }

            .welcome-icon {
                display: none;
            }

            .section-heading {
                align-items: start;
                flex-direction: column;
                gap: 4px;
            }

            .profile-card {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="student-layout">
        <aside class="student-sidebar" id="studentSidebar" aria-label="Menu học sinh">
            <a class="student-brand" href="../index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong>
                    <small>KHU VỰC HỌC SINH</small>
                </span>
            </a>

            <p class="sidebar-caption">Không gian học tập</p>
            <nav class="student-nav" aria-label="Điều hướng Dashboard">
                <a class="student-nav-link active" href="#tong-quan" aria-current="page">
                    <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span>
                </a>
                <a class="student-nav-link" href="ky_thi.php">
                    <i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Kỳ thi của tôi</span>
                </a>
                <a class="student-nav-link" href="lich_su.php">
                    <i class="bi bi-clock-history" aria-hidden="true"></i><span>Lịch sử làm bài</span>
                </a>
                <a class="student-nav-link" href="ket_qua.php">
                    <i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span>
                </a>
                <a class="student-nav-link" href="lop_hoc.php">
                    <i class="bi bi-people" aria-hidden="true"></i><span>Danh sách lớp học</span>
                </a>
                <a class="student-nav-link" href="ban_cung_lop.php">
                    <i class="bi bi-person-badge" aria-hidden="true"></i><span>Bạn cùng lớp</span>
                </a>
                <a class="student-nav-link" href="ho_so.php">
                    <i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span>
                </a>
            </nav>

            <div class="sidebar-bottom">
                <a class="student-nav-link logout" href="../dang_xuat.php">
                    <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span>
                </a>
            </div>
        </aside>

        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

        <div class="student-content">
            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="studentSidebar" aria-expanded="false">
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>
                    <div>
                        <h1 class="topbar-title">Dashboard học sinh</h1>
                        <p class="topbar-subtitle">Theo dõi kỳ thi và kết quả học tập của bạn</p>
                    </div>
                </div>
                <div class="student-profile">
                    <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, $ho_ten) ?>
                    <span class="profile-copy">
                        <span class="profile-name"><?= $escape($ho_ten) ?></span>
                        <span class="profile-role">Học sinh<?= $hoc_sinh["ten_lop"] ? " · " . $escape($hoc_sinh["ten_lop"]) : "" ?></span>
                    </span>
                </div>
            </header>

            <main class="dashboard-main" id="tong-quan">
                <section class="welcome-panel" aria-labelledby="welcomeTitle">
                    <div class="welcome-copy">
                        <span class="welcome-kicker"><i class="bi bi-stars" aria-hidden="true"></i>Không gian học tập của bạn</span>
                        <h2 id="welcomeTitle">Xin chào, <?= $escape($ho_ten) ?>!</h2>
                        <p>
                            <?php if ($hoc_sinh["ten_lop"]): ?>
                                <?= $escape($hoc_sinh["ten_lop"]) ?> · Khối <?= $escape($hoc_sinh["khoi_lop"]) ?>
                                <?php if ($hoc_sinh["nam_hoc"]): ?> · Năm học <?= $escape($hoc_sinh["nam_hoc"]) ?><?php endif; ?>
                            <?php else: ?>
                                Tài khoản hiện chưa được xếp lớp. Vui lòng liên hệ nhà trường để được hỗ trợ.
                            <?php endif; ?>
                        </p>
                    </div>
                    <span class="welcome-icon" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
                </section>

                <div class="section-heading">
                    <div>
                        <h2>Tổng quan học tập</h2>
                        <p>Các số liệu được cập nhật từ kỳ thi và bài làm của bạn.</p>
                    </div>
                </div>
                <section class="stats-grid" aria-label="Thống kê học tập">
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Kỳ thi được phân công</span>
                            <span class="stat-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= count($danh_sach_ky_thi) ?></strong>
                        <span class="stat-note">Dành cho lớp của bạn</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Bài thi đã hoàn thành</span>
                            <span class="stat-icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= (int) ($thong_ke_bai_lam["bai_da_hoan_thanh"] ?? 0) ?></strong>
                        <span class="stat-note">Theo lịch sử bài làm của bạn</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Điểm trung bình</span>
                            <span class="stat-icon"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= $escape($diem_trung_binh) ?></strong>
                        <span class="stat-note">Trên các bài đã được chấm</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Kỳ thi sắp diễn ra</span>
                            <span class="stat-icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= $so_ky_thi_sap_dien_ra ?></strong>
                        <span class="stat-note">Chưa đến thời gian bắt đầu</span>
                    </article>
                </section>

                <section aria-labelledby="examTitle">
                    <div class="section-heading" id="ky-thi">
                        <div>
                            <h2 id="examTitle">Kỳ thi của tôi</h2>
                            <p>Các kỳ thi được phân công cho lớp <?= $escape($hoc_sinh["ten_lop"] ?: "chưa xếp lớp") ?>.</p>
                        </div>
                    </div>
                    <div class="data-card table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Kỳ thi</th>
                                    <th scope="col">Môn học</th>
                                    <th scope="col">Thời gian bắt đầu</th>
                                    <th scope="col">Thời gian kết thúc</th>
                                    <th scope="col">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$danh_sach_ky_thi): ?>
                                    <tr><td colspan="5" class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i>Chưa có kỳ thi được phân công.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                                        <?php
                                        $trang_thai_ky_thi = [
                                            "chua_bat_dau" => ["Sắp diễn ra", ""],
                                            "dang_dien_ra" => ["Đang diễn ra", "is-active"],
                                            "da_ket_thuc" => ["Đã kết thúc", "is-ended"]
                                        ][$ky_thi["trang_thai_hien_thi"]];
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="exam-name"><?= $escape($ky_thi["ten_ky_thi"]) ?></span>
                                            </td>
                                            <td><?= $escape($ky_thi["ten_mon"]) ?></td>
                                            <td><?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_bat_dau"])) ?></td>
                                            <td><?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_ket_thuc"])) ?></td>
                                            <td><span class="status-badge <?= $escape($trang_thai_ky_thi[1]) ?>"><?= $escape($trang_thai_ky_thi[0]) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="historyTitle">
                    <div class="section-heading" id="lich-su">
                        <div>
                            <h2 id="historyTitle">Lịch sử làm bài</h2>
                            <p>Chỉ hiển thị các bài làm thuộc tài khoản của bạn.</p>
                        </div>
                    </div>
                    <div class="data-card table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Kỳ thi</th>
                                    <th scope="col">Môn học</th>
                                    <th scope="col">Bắt đầu làm</th>
                                    <th scope="col">Nộp bài</th>
                                    <th scope="col">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$lich_su_bai_lam): ?>
                                    <tr><td colspan="5" class="empty-state"><i class="bi bi-clock-history" aria-hidden="true"></i>Bạn chưa có bài làm nào.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($lich_su_bai_lam as $bai_lam): ?>
                                        <?php
                                        $lop_trang_thai_bai = [
                                            "da_cham" => "is-graded",
                                            "da_nop" => "is-ended",
                                            "dang_lam" => "is-working"
                                        ][$bai_lam["trang_thai"]] ?? "is-ended";
                                        ?>
                                        <tr>
                                            <td><span class="exam-name"><?= $escape($bai_lam["ten_ky_thi"]) ?></span></td>
                                            <td><?= $escape($bai_lam["ten_mon"]) ?></td>
                                            <td><?= $escape($dinh_dang_thoi_gian($bai_lam["thoi_gian_bat_dau"])) ?></td>
                                            <td><?= $escape($dinh_dang_thoi_gian($bai_lam["thoi_gian_nop"])) ?></td>
                                            <td><span class="status-badge <?= $escape($lop_trang_thai_bai) ?>"><?= $escape($nhan_trang_thai_bai_lam((string) $bai_lam["trang_thai"])) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="resultTitle">
                    <div class="section-heading" id="ket-qua">
                        <div>
                            <h2 id="resultTitle">Kết quả thi</h2>
                            <p>Điểm số của các bài thi đã được chấm.</p>
                        </div>
                        <a class="btn btn-outline-primary btn-sm" href="ket_qua.php">Xem tất cả kết quả</a>
                    </div>
                    <div class="data-card table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Kỳ thi</th>
                                    <th scope="col">Môn học</th>
                                    <th scope="col">Ngày nộp</th>
                                    <th scope="col">Điểm</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$ket_qua_thi): ?>
                                    <tr><td colspan="4" class="empty-state"><i class="bi bi-bar-chart-line" aria-hidden="true"></i>Chưa có kết quả được chấm.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($ket_qua_thi as $bai_lam): ?>
                                        <tr>
                                            <td><span class="exam-name"><?= $escape($bai_lam["ten_ky_thi"]) ?></span></td>
                                            <td><?= $escape($bai_lam["ten_mon"]) ?></td>
                                            <td><?= $escape($dinh_dang_thoi_gian($bai_lam["thoi_gian_nop"])) ?></td>
                                            <td><span class="status-badge is-graded"><?= $escape(number_format((float) $bai_lam["diem"], 2, ",", ".")) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="classTitle">
                    <div class="section-heading" id="lop-hoc">
                        <div>
                            <h2 id="classTitle">Danh sách lớp học</h2>
                            <p>Các lớp thuộc khối 10, 11 và 12. Lớp của bạn được đánh dấu.</p>
                        </div>
                        <a class="btn btn-outline-primary btn-sm" href="lop_hoc.php">Xem danh sách lớp</a>
                    </div>
                    <div class="class-grid">
                        <?php if (!$danh_sach_lop): ?>
                            <div class="data-card empty-state"><i class="bi bi-people" aria-hidden="true"></i>Chưa có dữ liệu lớp học.</div>
                        <?php else: ?>
                            <?php foreach ($danh_sach_lop as $lop): ?>
                                <?php $la_lop_hien_tai = (string) $lop["id"] === (string) $hoc_sinh["lop_hoc_id"]; ?>
                                <article class="class-card<?= $la_lop_hien_tai ? " is-current" : "" ?>">
                                    <strong><?= $escape($lop["ten_lop"]) ?><?= $la_lop_hien_tai ? " · Lớp của bạn" : "" ?></strong>
                                    <span>Khối <?= $escape($lop["khoi_lop"]) ?><?php if ($lop["nam_hoc"]): ?> · Năm học <?= $escape($lop["nam_hoc"]) ?><?php endif; ?></span>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section aria-labelledby="profileTitle">
                    <div class="section-heading" id="ho-so">
                        <div>
                            <h2 id="profileTitle">Hồ sơ cá nhân</h2>
                            <p>Thông tin của tài khoản đang đăng nhập.</p>
                        </div>
                        <a class="btn btn-outline-primary btn-sm" href="ho_so.php">Quản lý hồ sơ</a>
                    </div>
                    <div class="profile-card">
                        <div class="profile-field"><span>Họ và tên</span><strong><?= $escape($hoc_sinh["ho_ten"]) ?></strong></div>
                        <div class="profile-field"><span>Tên đăng nhập</span><strong><?= $escape($hoc_sinh["ten_dang_nhap"]) ?></strong></div>
                        <div class="profile-field"><span>Lớp học</span><strong><?= $escape($hoc_sinh["ten_lop"] ?: "Chưa xếp lớp") ?></strong></div>
                        <div class="profile-field"><span>Khối</span><strong><?= $hoc_sinh["khoi_lop"] !== null ? "Khối " . $escape($hoc_sinh["khoi_lop"]) : "—" ?></strong></div>
                    </div>
                </section>
            </main>
        </div>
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
        sidebar.querySelectorAll("a[href^='#']").forEach(function (link) {
            link.addEventListener("click", function () {
                setSidebarOpen(false);
            });
        });
    </script>
</body>
</html>
