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

try {
    $stmt = $conn->prepare(
        "SELECT u.ho_ten, u.anh_dai_dien,
                (SELECT COUNT(*) FROM cau_hoi AS q WHERE q.giao_vien_id = u.id) AS tong_cau_hoi,
                (SELECT COUNT(*) FROM de_thi AS d WHERE d.giao_vien_id = u.id) AS tong_de_thi,
                (SELECT COUNT(*)
                 FROM ky_thi AS k
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE d.giao_vien_id = u.id
                   AND k.trang_thai = 'dang_dien_ra') AS ky_thi_dang_dien_ra,
                (SELECT COUNT(DISTINCT bl.hoc_sinh_id)
                 FROM bai_lam AS bl
                 INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 INNER JOIN nguoi_dung AS hs ON hs.id = bl.hoc_sinh_id
                 WHERE d.giao_vien_id = u.id
                   AND hs.vai_tro = 'hocsinh') AS so_hoc_sinh_tham_gia
         FROM nguoi_dung AS u
         WHERE u.id = :id
           AND u.vai_tro = 'giaovien'
           AND u.trang_thai_duyet = 'da_duyet'
         LIMIT 1"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $giao_vien = $stmt->fetch();

    if (!$giao_vien) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $stmt = $conn->prepare(
        "SELECT DISTINCT m.ten_mon
         FROM giao_vien_mon_hoc AS gm
         INNER JOIN mon_hoc AS m ON m.id = gm.mon_hoc_id
         WHERE gm.giao_vien_id = :id
         ORDER BY m.ten_mon"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $cac_mon_hoc = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải dữ liệu Dashboard giáo viên lúc này.");
}

$ho_ten = (string) $giao_vien["ho_ten"];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Dashboard quản lý giảng dạy dành cho giáo viên.">
    <title>Dashboard giáo viên | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .teacher-layout {
            min-height: 100vh;
        }

        .teacher-sidebar {
            position: fixed;
            z-index: 20;
            inset: 0 auto 0 0;
            display: flex;
            width: 264px;
            flex-direction: column;
            padding: 23px 16px 18px;
            background: #fff;
            border-right: 1px solid #e8eef7;
        }

        .teacher-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 54px;
            margin: 0 9px 32px;
            color: var(--navy);
        }

        .teacher-brand .brand-mark {
            width: 48px;
            height: 48px;
        }

        .teacher-brand .brand-copy strong {
            font-size: 10px;
        }

        .teacher-brand .brand-copy small {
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

        .teacher-nav {
            display: grid;
            gap: 5px;
        }

        .teacher-nav-link {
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

        .teacher-nav-link i {
            width: 18px;
            color: #8091aa;
            font-size: 16px;
            text-align: center;
        }

        .teacher-nav-link:hover,
        .teacher-nav-link.active {
            background: #edf5ff;
            color: #0878f9;
        }

        .teacher-nav-link.active i {
            color: #0878f9;
        }

        .teacher-nav-link.is-disabled {
            color: #9aa7b9;
            cursor: not-allowed;
        }

        .teacher-nav-link.is-disabled i {
            color: #aab5c5;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 14px;
            border-top: 1px solid #edf1f7;
        }

        .teacher-nav-link.logout {
            color: #d04d58;
        }

        .teacher-nav-link.logout i {
            color: #d04d58;
        }

        .teacher-content {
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

        .teacher-profile {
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

        .profile-avatar-image {
            display: block;
            object-fit: cover;
        }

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
            overflow: hidden;
            display: flex;
            min-height: 180px;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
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

        .info-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(260px, .85fr);
            gap: 15px;
            margin-top: 18px;
        }

        .info-card {
            padding: 21px 22px;
            border: 1px solid #e9eef6;
            border-radius: 13px;
            background: #fff;
        }

        .info-card h2 {
            margin: 0 0 5px;
            color: #203452;
            font-size: 13px;
            font-weight: 700;
        }

        .info-card .card-description {
            margin: 0 0 16px;
            color: #8a98ad;
            font-size: 10px;
        }

        .subject-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .subject-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 10px;
            border: 1px solid #dceaff;
            border-radius: 20px;
            background: #f3f8ff;
            color: #2665ae;
            font-size: 10px;
            font-weight: 600;
        }

        .empty-subject {
            color: #7b899e;
            font-size: 11px;
        }

        .profile-details {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 11px;
            padding-top: 13px;
            border-top: 1px solid #edf1f7;
            color: #74839a;
            font-size: 10px;
        }

        .profile-details strong {
            color: #243c5e;
            font-size: 10px;
            font-weight: 600;
            text-align: right;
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
            .teacher-sidebar {
                transform: translateX(-100%);
                transition: transform .2s ease;
            }

            .teacher-sidebar.is-open {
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

            .teacher-content {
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

            .info-grid {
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
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong>
                    <small>KHU VỰC GIÁO VIÊN</small>
                </span>
            </a>

            <p class="sidebar-caption">Không gian làm việc</p>
            <nav class="teacher-nav" aria-label="Điều hướng Dashboard">
                <a class="teacher-nav-link active" href="#tong-quan" aria-current="page">
                    <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span>
                </a>
                <a class="teacher-nav-link" href="lop_giang_day.php">
                    <i class="bi bi-mortarboard-fill" aria-hidden="true"></i><span>Lớp giảng dạy</span>
                </a>
                <a class="teacher-nav-link" href="quan_ly_cau_hoi.php">
                    <i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span>
                </a>
                <a class="teacher-nav-link" href="quan_ly_de_thi.php">
                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span>
                </a>
                <a class="teacher-nav-link" href="quan_ly_ky_thi.php">
                    <i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span>
                </a>
                <a class="teacher-nav-link" href="ket_qua_thi.php">
                    <i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span>
                </a>
                <a class="teacher-nav-link" href="danh_sach_giao_vien.php">
                    <i class="bi bi-people" aria-hidden="true"></i><span>Danh sách giáo viên</span>
                </a>
                <a class="teacher-nav-link" href="ho_so.php">
                    <i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span>
                </a>
            </nav>

            <div class="sidebar-bottom">
                <a class="teacher-nav-link logout" href="../dang_xuat.php">
                    <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span>
                </a>
            </div>
        </aside>

        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

        <div class="teacher-content">
            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="teacherSidebar" aria-expanded="false">
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>
                    <div>
                        <h1 class="topbar-title">Dashboard giáo viên</h1>
                        <p class="topbar-subtitle">Theo dõi hoạt động giảng dạy và kỳ thi của bạn</p>
                    </div>
                </div>
                <div class="teacher-profile">
                    <?= hien_thi_avatar_giao_vien(
                        isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                        $ho_ten
                    ) ?>
                    <span class="profile-copy">
                        <span class="profile-name"><?= $escape($ho_ten) ?></span>
                        <span class="profile-role">Giáo viên đã được phê duyệt</span>
                    </span>
                </div>
            </header>

            <main class="dashboard-main" id="tong-quan">
                <section class="welcome-panel" aria-labelledby="welcomeTitle">
                    <div class="welcome-copy">
                        <span class="welcome-kicker"><i class="bi bi-stars" aria-hidden="true"></i>Không gian giảng dạy của bạn</span>
                        <h2 id="welcomeTitle">Xin chào, <?= $escape($ho_ten) ?>!</h2>
                        <p>Chúc bạn có một ngày giảng dạy hiệu quả. Dưới đây là tổng quan câu hỏi, đề thi và hoạt động học sinh trên các môn bạn phụ trách.</p>
                    </div>
                    <div class="welcome-icon" aria-hidden="true"><i class="bi bi-easel2"></i></div>
                </section>

                <div class="section-heading">
                    <div>
                        <h2>Tổng quan hoạt động</h2>
                        <p>Số liệu được cập nhật trực tiếp từ cơ sở dữ liệu.</p>
                    </div>
                </div>

                <section class="stats-grid" aria-label="Thống kê hoạt động giáo viên">
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Tổng câu hỏi</span>
                            <span class="stat-icon"><i class="bi bi-patch-question" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= number_format((int) $giao_vien["tong_cau_hoi"], 0, ",", ".") ?></strong>
                        <span class="stat-note">Câu hỏi do bạn tạo</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Tổng đề thi</span>
                            <span class="stat-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= number_format((int) $giao_vien["tong_de_thi"], 0, ",", ".") ?></strong>
                        <span class="stat-note">Đề thi do bạn tạo</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Kỳ thi đang diễn ra</span>
                            <span class="stat-icon"><i class="bi bi-calendar2-check" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= number_format((int) $giao_vien["ky_thi_dang_dien_ra"], 0, ",", ".") ?></strong>
                        <span class="stat-note">Theo trạng thái kỳ thi</span>
                    </article>
                    <article class="stat-card">
                        <div class="stat-card-top">
                            <span class="stat-label">Học sinh tham gia</span>
                            <span class="stat-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                        </div>
                        <strong class="stat-value"><?= number_format((int) $giao_vien["so_hoc_sinh_tham_gia"], 0, ",", ".") ?></strong>
                        <span class="stat-note">Học sinh duy nhất đã có bài làm</span>
                    </article>
                </section>

                <section class="info-grid">
                    <article class="info-card">
                        <h2>Môn học được phân công</h2>
                        <p class="card-description">Danh sách môn học gắn với tài khoản giáo viên của bạn.</p>
                        <?php if (count($cac_mon_hoc) > 0): ?>
                            <div class="subject-list">
                                <?php foreach ($cac_mon_hoc as $ten_mon): ?>
                                    <span class="subject-badge"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($ten_mon) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="empty-subject">Tài khoản hiện chưa được phân công môn học.</span>
                        <?php endif; ?>
                    </article>

                    <article class="info-card" id="ho-so">
                        <h2>Hồ sơ cá nhân</h2>
                        <p class="card-description">Thông tin tài khoản giáo viên đang đăng nhập.</p>
                        <div class="profile-details">
                            <span>Họ và tên</span><strong><?= $escape($ho_ten) ?></strong>
                            <span>Vai trò</span><strong>Giáo viên</strong>
                            <span>Trạng thái</span><strong>Đã phê duyệt</strong>
                        </div>
                    </article>
                </section>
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

            toggle.addEventListener("click", () => {
                setMenuOpen(!sidebar.classList.contains("is-open"));
            });
            backdrop.addEventListener("click", () => setMenuOpen(false));
            sidebar.querySelectorAll("a[aria-disabled='true']").forEach((link) => {
                link.addEventListener("click", (event) => event.preventDefault());
            });
            sidebar.querySelectorAll("a:not([aria-disabled='true'])").forEach((link) => {
                link.addEventListener("click", () => setMenuOpen(false));
            });
        })();
    </script>
</body>
</html>
