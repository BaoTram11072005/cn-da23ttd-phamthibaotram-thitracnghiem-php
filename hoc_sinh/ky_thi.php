<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "hocsinh"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

ob_start();
require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";
ob_end_clean();

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$dinh_dang_thoi_gian = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};
$id_vao_thi = isset($_GET["vao_thi"]) && is_string($_GET["vao_thi"])
    ? filter_var($_GET["vao_thi"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_vao_thi = $id_vao_thi === false ? null : $id_vao_thi;
$thong_bao_vao_thi = null;
$loai_thong_bao = "info";
$danh_sach_ky_thi = [];
if (
    !isset($_SESSION["csrf_lam_bai"])
    || !is_string($_SESSION["csrf_lam_bai"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_lam_bai"]) !== 1
) {
    $_SESSION["csrf_lam_bai"] = bin2hex(random_bytes(32));
}
$csrf_lam_bai = $_SESSION["csrf_lam_bai"];

try {
    $stmt = $conn->prepare(
        "SELECT u.id, u.ho_ten, u.anh_dai_dien, l.id AS lop_hoc_id, l.ten_lop, l.khoi_lop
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

    if ($hoc_sinh["lop_hoc_id"] !== null) {
        $stmt = $conn->prepare(
            "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                    d.thoi_gian, m.ten_mon,
                    CASE WHEN bl.id IS NULL THEN 0 ELSE 1 END AS so_luot,
                    CASE
                        WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                          OR bl.thoi_gian_nop IS NOT NULL
                        THEN 1 ELSE 0
                    END AS da_hoan_thanh,
                    CASE
                        WHEN bl.trang_thai = 'dang_lam'
                         AND bl.thoi_gian_nop IS NULL
                         AND NOW() >= k.ngay_bat_dau
                         AND NOW() < LEAST(
                             k.ngay_ket_thuc,
                             DATE_ADD(bl.thoi_gian_bat_dau, INTERVAL d.thoi_gian MINUTE)
                         )
                        THEN 1 ELSE 0
                    END AS co_luot_dang_lam,
                    CASE
                        WHEN k.ngay_ket_thuc <= NOW() THEN 'da_ket_thuc'
                        WHEN k.ngay_bat_dau > NOW() THEN 'chua_bat_dau'
                        ELSE 'dang_dien_ra'
                    END AS trang_thai_thoi_gian
             FROM ky_thi AS k
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             LEFT JOIN bai_lam AS bl
                 ON bl.ky_thi_id = k.id
                AND bl.hoc_sinh_id = :hoc_sinh_id
             WHERE k.lop_hoc_id = :lop_hoc_id
               AND (
                   k.ky_thi_goc_id IS NULL
                   OR (
                       bl.id IS NULL
                       AND EXISTS (
                           SELECT 1
                           FROM ky_thi AS ky_thi_goc
                           INNER JOIN nguoi_dung AS hs_goc
                               ON hs_goc.id = :hoc_sinh_id_eligibility
                              AND hs_goc.vai_tro = 'hocsinh'
                              AND hs_goc.lop_hoc_id = ky_thi_goc.lop_hoc_id
                           LEFT JOIN bai_lam AS bl_goc
                               ON bl_goc.ky_thi_id = ky_thi_goc.id
                              AND bl_goc.hoc_sinh_id = hs_goc.id
                           WHERE ky_thi_goc.id = k.ky_thi_goc_id
                             AND ky_thi_goc.ky_thi_goc_id IS NULL
                             AND ky_thi_goc.ngay_ket_thuc <= NOW()
                             AND k.lop_hoc_id = ky_thi_goc.lop_hoc_id
                             AND (
                                 bl_goc.id IS NULL
                                 OR (
                                     bl_goc.trang_thai IN ('da_nop', 'da_cham')
                                     AND bl_goc.thoi_gian_nop IS NOT NULL
                                     AND bl_goc.diem IS NOT NULL
                                     AND bl_goc.diem >= 0
                                     AND bl_goc.diem < 5
                                 )
                             )
                       )
                   )
                   OR (
                       bl.trang_thai = 'dang_lam'
                       AND bl.thoi_gian_nop IS NULL
                       AND NOW() >= k.ngay_bat_dau
                       AND NOW() < LEAST(
                           k.ngay_ket_thuc,
                           DATE_ADD(bl.thoi_gian_bat_dau, INTERVAL d.thoi_gian MINUTE)
                       )
                   )
               )
             ORDER BY k.ngay_bat_dau DESC, k.id DESC"
        );
        $stmt->execute([
            "hoc_sinh_id" => $hoc_sinh["id"],
            "lop_hoc_id" => $hoc_sinh["lop_hoc_id"],
            "hoc_sinh_id_eligibility" => $hoc_sinh["id"]
        ]);
        $danh_sach_ky_thi = $stmt->fetchAll();
    }

    if ($id_vao_thi !== null) {
        $ky_thi_duoc_chon = null;
        foreach ($danh_sach_ky_thi as $ky_thi) {
            if ((int) $ky_thi["id"] === (int) $id_vao_thi) {
                $ky_thi_duoc_chon = $ky_thi;
                break;
            }
        }

        if (!$ky_thi_duoc_chon) {
            http_response_code(404);
            $thong_bao_vao_thi = "Không tìm thấy kỳ thi trong danh sách được phân công cho lớp của bạn.";
            $loai_thong_bao = "warning";
        } elseif ((int) $ky_thi_duoc_chon["da_hoan_thanh"] === 1) {
            $thong_bao_vao_thi = "Bạn đã hoàn thành kỳ thi này và không thể thi lại.";
            $loai_thong_bao = "warning";
        } elseif ((int) $ky_thi_duoc_chon["so_luot"] > 0) {
            header("Location: lam_bai.php?ky_thi_id=" . (int) $ky_thi_duoc_chon["id"]);
            exit;
        } elseif ($ky_thi_duoc_chon["trang_thai_thoi_gian"] === "chua_bat_dau") {
            $thong_bao_vao_thi = "Chưa đến giờ thi. Bạn chỉ có thể vào thi trong thời gian được thông báo.";
            $loai_thong_bao = "warning";
        } elseif ($ky_thi_duoc_chon["trang_thai_thoi_gian"] === "da_ket_thuc") {
            $thong_bao_vao_thi = "Kỳ thi đã kết thúc. Bạn không thể bắt đầu bài thi mới.";
            $loai_thong_bao = "warning";
        } else {
            $thong_bao_vao_thi = "Hãy dùng nút Vào thi để bắt đầu an toàn và lưu lượt làm bài.";
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải danh sách kỳ thi lúc này.");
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
    <meta name="description" content="Danh sách các kỳ thi được phân công cho lớp của bạn.">
    <title>Kỳ thi của tôi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .profile-name,
        .profile-role {
            display: block;
        }

        .profile-name {
            color: #203452;
            font-size: 11px;
            font-weight: 700;
        }

        .profile-role {
            margin-top: 2px;
            color: #8391a7;
            font-size: 10px;
        }

        .dashboard-main {
            width: min(100%, 1440px);
            margin: 0 auto;
            padding: 34px clamp(20px, 4vw, 54px) 48px;
        }

        .page-intro {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
            padding: 25px 28px;
            border: 1px solid #e6eef9;
            border-radius: 15px;
            background: linear-gradient(110deg, #fff, #f3f8ff);
            box-shadow: 0 7px 22px rgba(26, 70, 132, .05);
        }

        .page-intro h2 {
            margin: 0 0 7px;
            color: var(--navy);
            font-size: 21px;
            font-weight: 700;
        }

        .page-intro p {
            margin: 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.7;
        }

        .intro-icon {
            display: grid;
            width: 55px;
            height: 55px;
            flex: 0 0 55px;
            place-items: center;
            border-radius: 15px;
            background: #e8f2ff;
            color: #0878f9;
            font-size: 25px;
        }

        .exam-list {
            display: grid;
            gap: 14px;
        }

        .exam-card {
            padding: 20px 22px;
            border: 1px solid #e7edf6;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(28, 59, 102, .035);
        }

        .exam-card-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
        }

        .exam-card h3 {
            margin: 0;
            color: #203452;
            font-size: 14px;
            font-weight: 700;
        }

        .exam-subject {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 8px;
            color: #647894;
            font-size: 11px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            flex: 0 0 auto;
            padding: 6px 9px;
            border-radius: 20px;
            background: #fff6e8;
            color: #b87910;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-badge.is-active,
        .status-badge.is-completed {
            background: #eaf8f1;
            color: #178657;
        }

        .status-badge.is-ended {
            background: #f0f2f6;
            color: #68768b;
        }

        .exam-details {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-top: 18px;
            padding-top: 15px;
            border-top: 1px solid #edf1f7;
        }

        .exam-detail span {
            display: block;
            color: #8997ab;
            font-size: 10px;
        }

        .exam-detail strong {
            display: block;
            margin-top: 5px;
            color: #344966;
            font-size: 11px;
            font-weight: 600;
        }

        .exam-card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 16px;
        }

        .exam-note {
            margin: 0;
            color: #8492a6;
            font-size: 10px;
            line-height: 1.6;
        }

        .exam-action {
            flex: 0 0 auto;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 600;
        }

        .empty-state {
            padding: 42px 20px;
            border: 1px solid #e7edf6;
            border-radius: 13px;
            background: #fff;
            color: #8391a7;
            font-size: 12px;
            text-align: center;
        }

        .empty-state i {
            display: block;
            margin-bottom: 9px;
            color: #91bfff;
            font-size: 30px;
        }

        .mobile-menu-button,
        .sidebar-backdrop {
            display: none;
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

            .topbar-subtitle,
            .profile-copy {
                display: none;
            }

            .topbar-heading {
                display: flex;
                align-items: center;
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

            .dashboard-main {
                padding: 22px 16px 32px;
            }

            .page-intro {
                padding: 20px;
            }

            .page-intro h2 {
                font-size: 18px;
            }
        }

        @media (max-width: 520px) {
            .exam-card {
                padding: 17px 15px;
            }

            .exam-details {
                grid-template-columns: 1fr 1fr;
            }

            .exam-card-footer {
                align-items: flex-start;
                flex-direction: column;
            }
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
            <span class="brand-copy">
                <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong>
                <small>KHU VỰC HỌC SINH</small>
            </span>
        </a>

        <p class="sidebar-caption">Không gian học tập</p>
        <nav class="student-nav" aria-label="Điều hướng Dashboard">
            <a class="student-nav-link" href="index.php">
                <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span>
            </a>
            <a class="student-nav-link active" href="ky_thi.php" aria-current="page">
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
                    <h1 class="topbar-title">Kỳ thi của tôi</h1>
                    <p class="topbar-subtitle">Các kỳ thi được phân công cho lớp <?= $escape($hoc_sinh["ten_lop"] ?: "chưa xếp lớp") ?></p>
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

        <main class="dashboard-main">
            <?php if ($thong_bao_vao_thi !== null): ?>
                <div class="alert alert-<?= $escape($loai_thong_bao) ?> mb-3" role="status">
                    <?= $escape($thong_bao_vao_thi) ?>
                </div>
            <?php endif; ?>

            <section class="page-intro" aria-labelledby="examListTitle">
                <div>
                    <h2 id="examListTitle">Danh sách kỳ thi</h2>
                    <p>
                        <?php if ($hoc_sinh["ten_lop"]): ?>
                            Kỳ thi dành cho <?= $escape($hoc_sinh["ten_lop"]) ?> · Khối <?= $escape($hoc_sinh["khoi_lop"]) ?>.
                        <?php else: ?>
                            Tài khoản chưa được xếp lớp nên chưa có kỳ thi được phân công.
                        <?php endif; ?>
                        Thời lượng làm bài được tính bằng phút.
                    </p>
                </div>
                <span class="intro-icon" aria-hidden="true"><i class="bi bi-calendar2-check"></i></span>
            </section>

            <section class="exam-list" aria-label="Các kỳ thi được phân công">
                <?php if (!$danh_sach_ky_thi): ?>
                    <div class="empty-state">
                        <i class="bi bi-inbox" aria-hidden="true"></i>
                        Chưa có kỳ thi nào được phân công cho lớp của bạn.
                    </div>
                <?php else: ?>
                    <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                        <?php
                        $da_hoan_thanh = (int) $ky_thi["da_hoan_thanh"] === 1;
                        $co_luot_lam = (int) $ky_thi["so_luot"] > 0;
                        $co_luot_dang_lam = (int) $ky_thi["co_luot_dang_lam"] === 1;
                        if ($da_hoan_thanh) {
                            $trang_thai = ["Đã hoàn thành", "is-completed", "bi-check-circle-fill"];
                        } elseif ($co_luot_dang_lam) {
                            $trang_thai = ["Đang làm", "is-active", "bi-pencil-square"];
                        } elseif ($co_luot_lam) {
                            $trang_thai = ["Hết thời gian", "is-ended", "bi-clock-history"];
                        } elseif ($ky_thi["trang_thai_thoi_gian"] === "chua_bat_dau") {
                            $trang_thai = ["Sắp diễn ra", "", "bi-clock"];
                        } elseif ($ky_thi["trang_thai_thoi_gian"] === "da_ket_thuc") {
                            $trang_thai = ["Đã kết thúc", "is-ended", "bi-calendar-x"];
                        } else {
                            $trang_thai = ["Đang diễn ra", "is-active", "bi-play-circle"];
                        }
                        ?>
                        <article class="exam-card">
                            <div class="exam-card-heading">
                                <div>
                                    <h3><?= $escape($ky_thi["ten_ky_thi"]) ?></h3>
                                    <span class="exam-subject"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($ky_thi["ten_mon"]) ?></span>
                                </div>
                                <span class="status-badge <?= $escape($trang_thai[1]) ?>">
                                    <i class="bi <?= $escape($trang_thai[2]) ?>" aria-hidden="true"></i><?= $escape($trang_thai[0]) ?>
                                </span>
                            </div>

                            <div class="exam-details">
                                <div class="exam-detail">
                                    <span>Thời lượng làm bài</span>
                                    <strong><?= (int) $ky_thi["thoi_gian"] ?> phút</strong>
                                </div>
                                <div class="exam-detail">
                                    <span>Thời gian bắt đầu</span>
                                    <strong><?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_bat_dau"])) ?></strong>
                                </div>
                                <div class="exam-detail">
                                    <span>Thời gian kết thúc</span>
                                    <strong><?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_ket_thuc"])) ?></strong>
                                </div>
                            </div>

                            <div class="exam-card-footer">
                                <?php if ($da_hoan_thanh): ?>
                                    <p class="exam-note">Bạn đã nộp bài thi này. Không thể thi lại.</p>
                                <?php elseif ($co_luot_dang_lam): ?>
                                    <p class="exam-note">Bài làm đang được lưu. Bạn có thể tiếp tục trong thời gian còn lại.</p>
                                <?php elseif ($co_luot_lam): ?>
                                    <p class="exam-note">Đã hết thời gian của lượt làm bài. Không thể bắt đầu lượt thi mới.</p>
                                <?php elseif ($ky_thi["trang_thai_thoi_gian"] === "chua_bat_dau"): ?>
                                    <p class="exam-note">Chưa đến giờ thi. Bạn chưa thể vào làm bài.</p>
                                <?php elseif ($ky_thi["trang_thai_thoi_gian"] === "da_ket_thuc"): ?>
                                    <p class="exam-note">Kỳ thi đã kết thúc. Không thể bắt đầu bài thi mới.</p>
                                <?php else: ?>
                                    <p class="exam-note">Kỳ thi đang mở. Lựa chọn đáp án được lưu tự động.</p>
                                <?php endif; ?>

                                <?php if (
                                    !$da_hoan_thanh
                                    && (!$co_luot_lam || $co_luot_dang_lam)
                                    && $ky_thi["trang_thai_thoi_gian"] === "dang_dien_ra"
                                ): ?>
                                    <form method="post" action="lam_bai.php?ky_thi_id=<?= (int) $ky_thi["id"] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_lam_bai) ?>">
                                        <input type="hidden" name="hanh_dong" value="bat_dau">
                                        <button class="btn btn-primary exam-action" type="submit">
                                            <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i><?= $co_luot_dang_lam ? "Tiếp tục làm bài" : "Vào thi" ?>
                                        </button>
                                    </form>
                                <?php elseif ($ky_thi["trang_thai_thoi_gian"] === "chua_bat_dau" && !$da_hoan_thanh): ?>
                                    <span class="btn btn-light border exam-action text-secondary" aria-disabled="true">Chưa đến giờ thi</span>
                                <?php elseif ($da_hoan_thanh): ?>
                                    <span class="btn btn-light border exam-action text-success" aria-disabled="true">Đã hoàn thành</span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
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
