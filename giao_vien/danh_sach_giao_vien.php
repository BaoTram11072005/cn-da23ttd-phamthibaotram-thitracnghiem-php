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

$ten_tim_kiem = isset($_GET["ten"]) && is_string($_GET["ten"])
    ? trim($_GET["ten"])
    : "";
$mon_hoc_id = isset($_GET["mon_hoc_id"]) && is_string($_GET["mon_hoc_id"])
    ? filter_var($_GET["mon_hoc_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$mon_hoc_id = $mon_hoc_id === false ? null : $mon_hoc_id;

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :id
           AND vai_tro = 'giaovien'
           AND trang_thai_duyet = 'da_duyet'
         LIMIT 1"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $giao_vien_dang_nhap = $stmt->fetch();

    if (!$giao_vien_dang_nhap) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $stmt = $conn->query(
        "SELECT id, ten_mon
         FROM mon_hoc
         ORDER BY ten_mon"
    );
    $danh_sach_mon_hoc = $stmt->fetchAll();

    $sql = "SELECT u.id, u.ho_ten, u.trang_thai_duyet, u.anh_dai_dien
            FROM nguoi_dung AS u
            WHERE u.vai_tro = 'giaovien'
              AND u.trang_thai_duyet = 'da_duyet'";
    $tham_so = [];

    if ($ten_tim_kiem !== "") {
        $sql .= " AND u.ho_ten LIKE :ten_giao_vien";
        $tham_so["ten_giao_vien"] = "%" . $ten_tim_kiem . "%";
    }

    if ($mon_hoc_id !== null) {
        $sql .= " AND EXISTS (
                      SELECT 1
                      FROM giao_vien_mon_hoc AS gm_loc
                      WHERE gm_loc.giao_vien_id = u.id
                        AND gm_loc.mon_hoc_id = :mon_hoc_id
                  )";
        $tham_so["mon_hoc_id"] = $mon_hoc_id;
    }

    $sql .= " ORDER BY u.ho_ten, u.id";
    $stmt = $conn->prepare($sql);
    $stmt->execute($tham_so);
    $danh_sach_giao_vien = $stmt->fetchAll();

    $mon_hoc_theo_giao_vien = [];
    if (count($danh_sach_giao_vien) > 0) {
        $tham_so_giao_vien = [];
        $dieu_kien_giao_vien = [];
        foreach ($danh_sach_giao_vien as $chi_so => $giao_vien) {
            $ten_tham_so = "giao_vien_" . $chi_so;
            $dieu_kien_giao_vien[] = ":" . $ten_tham_so;
            $tham_so_giao_vien[$ten_tham_so] = (int) $giao_vien["id"];
            $mon_hoc_theo_giao_vien[(int) $giao_vien["id"]] = [];
        }

        $sql_mon_hoc = "SELECT gm.giao_vien_id, m.ten_mon
                        FROM giao_vien_mon_hoc AS gm
                        INNER JOIN mon_hoc AS m ON m.id = gm.mon_hoc_id
                        WHERE gm.giao_vien_id IN (" . implode(", ", $dieu_kien_giao_vien) . ")
                        ORDER BY m.ten_mon";
        $stmt = $conn->prepare($sql_mon_hoc);
        $stmt->execute($tham_so_giao_vien);
        foreach ($stmt->fetchAll() as $phan_cong) {
            $mon_hoc_theo_giao_vien[(int) $phan_cong["giao_vien_id"]][] = $phan_cong["ten_mon"];
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải danh sách giáo viên lúc này.");
}

$ho_ten = (string) $giao_vien_dang_nhap["ho_ten"];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$co_bo_loc = $ten_tim_kiem !== "" || $mon_hoc_id !== null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Danh sách giáo viên đã được phê duyệt trên hệ thống.">
    <title>Danh sách giáo viên | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
            border-right: 1px solid #e8eef7;
            background: #fff;
        }

        .teacher-brand {
            display: flex;
            min-height: 54px;
            align-items: center;
            gap: 10px;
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
            gap: 15px;
            margin-bottom: 24px;
        }

        .page-intro-icon {
            display: grid;
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            place-items: center;
            border-radius: 13px;
            background: #e8f2ff;
            color: #0878f9;
            font-size: 22px;
        }

        .page-intro h2 {
            margin: 0;
            color: var(--navy);
            font-size: 19px;
            font-weight: 700;
        }

        .page-intro p {
            margin: 5px 0 0;
            color: #71819a;
            font-size: 11px;
        }

        .list-panel {
            overflow: hidden;
            border: 1px solid #e8eef7;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(28, 59, 102, .035);
        }

        .list-toolbar {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 18px;
            padding: 20px 22px;
            border-bottom: 1px solid #edf1f7;
        }

        .list-toolbar h3 {
            margin: 0;
            color: #203452;
            font-size: 13px;
            font-weight: 700;
        }

        .list-count {
            margin-top: 5px;
            color: #8290a5;
            font-size: 10px;
        }

        .teacher-filters {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .teacher-filters .form-control,
        .teacher-filters .form-select {
            min-height: 38px;
            border-color: #e1e9f3;
            border-radius: 8px;
            color: #334967;
            font-family: var(--font);
            font-size: 11px;
        }

        .teacher-filters .form-control {
            width: 215px;
        }

        .teacher-filters .form-select {
            width: 175px;
        }

        .teacher-filters .btn {
            min-height: 38px;
            border-radius: 8px;
            font-size: 11px;
            white-space: nowrap;
        }

        .teacher-table {
            margin: 0;
        }

        .teacher-table thead th {
            padding: 13px 22px;
            border-bottom: 1px solid #edf1f7;
            background: #f8faff;
            color: #7d8ca3;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .25px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .teacher-table tbody td {
            padding: 15px 22px;
            border-color: #f0f3f8;
            color: #425570;
            font-size: 11px;
            vertical-align: middle;
        }

        .teacher-name-cell {
            display: flex;
            min-width: 180px;
            align-items: center;
            gap: 10px;
            color: #243c5e;
            font-weight: 600;
        }

        .teacher-row-avatar {
            display: grid;
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            place-items: center;
            overflow: hidden;
            border-radius: 50%;
            background: #edf5ff;
            color: #0878f9;
            font-size: 12px;
            font-weight: 700;
        }

        .subject-list {
            display: flex;
            min-width: 180px;
            flex-wrap: wrap;
            gap: 6px;
        }

        .subject-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 9px;
            border: 1px solid #dceaff;
            border-radius: 18px;
            background: #f3f8ff;
            color: #2665ae;
            font-size: 10px;
            font-weight: 600;
        }

        .no-subject {
            color: #8a98ad;
            font-size: 10px;
        }

        .approval-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 9px;
            border-radius: 18px;
            background: #eaf8f1;
            color: #18845f;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .list-empty {
            padding: 52px 20px;
            color: #7e8da3;
            font-size: 11px;
            text-align: center;
        }

        .list-empty i {
            display: block;
            margin-bottom: 12px;
            color: #8ebcf4;
            font-size: 34px;
        }

        .sidebar-backdrop,
        .mobile-menu-button {
            display: none;
        }

        @media (max-width: 1100px) {
            .list-toolbar {
                align-items: stretch;
                flex-direction: column;
            }

            .teacher-filters .form-control {
                width: 100%;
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

            .topbar-heading {
                display: flex;
                align-items: center;
            }

            .topbar-title {
                font-size: 14px;
            }

            .topbar-subtitle,
            .profile-copy {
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

            .dashboard-main {
                padding: 24px 16px 34px;
            }

            .list-toolbar {
                padding: 17px 16px;
            }

            .teacher-filters {
                align-items: stretch;
                flex-wrap: wrap;
            }

            .teacher-filters .form-control,
            .teacher-filters .form-select {
                width: 100%;
            }

            .teacher-table thead th,
            .teacher-table tbody td {
                padding-right: 14px;
                padding-left: 14px;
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
                <a class="teacher-nav-link" href="index.php">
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
                <a class="teacher-nav-link active" href="danh_sach_giao_vien.php" aria-current="page">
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
                        <h1 class="topbar-title">Danh sách giáo viên</h1>
                        <p class="topbar-subtitle">Tra cứu giáo viên đã được phê duyệt trên hệ thống</p>
                    </div>
                </div>
                <div class="teacher-profile">
                    <?= hien_thi_avatar_giao_vien(
                        isset($giao_vien_dang_nhap["anh_dai_dien"]) ? (string) $giao_vien_dang_nhap["anh_dai_dien"] : null,
                        $ho_ten
                    ) ?>
                    <span class="profile-copy">
                        <span class="profile-name"><?= $escape($ho_ten) ?></span>
                        <span class="profile-role">Giáo viên đã được phê duyệt</span>
                    </span>
                </div>
            </header>

            <main class="dashboard-main">
                <section class="page-intro" aria-labelledby="pageTitle">
                    <span class="page-intro-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="pageTitle">Danh sách giáo viên</h2>
                        <p>Thông tin chỉ xem của các giáo viên có tài khoản đã được phê duyệt.</p>
                    </div>
                </section>

                <section class="list-panel" aria-labelledby="listTitle">
                    <div class="list-toolbar">
                        <div>
                            <h3 id="listTitle">Giáo viên trong hệ thống</h3>
                            <div class="list-count">
                                <?= number_format(count($danh_sach_giao_vien), 0, ",", ".") ?>
                                giáo viên
                                <?= $co_bo_loc ? "phù hợp với bộ lọc" : "đã được phê duyệt" ?>
                            </div>
                        </div>
                        <form class="teacher-filters" method="get" action="danh_sach_giao_vien.php" role="search">
                            <label class="visually-hidden" for="teacherNameSearch">Tìm theo tên giáo viên</label>
                            <input
                                class="form-control"
                                id="teacherNameSearch"
                                name="ten"
                                type="search"
                                value="<?= $escape($ten_tim_kiem) ?>"
                                placeholder="Tìm tên giáo viên..."
                                maxlength="100"
                            >
                            <label class="visually-hidden" for="subjectFilter">Lọc theo môn học</label>
                            <select class="form-select" id="subjectFilter" name="mon_hoc_id">
                                <option value="">Tất cả môn học</option>
                                <?php foreach ($danh_sach_mon_hoc as $mon_hoc): ?>
                                    <option
                                        value="<?= (int) $mon_hoc["id"] ?>"
                                        <?= $mon_hoc_id === (int) $mon_hoc["id"] ? "selected" : "" ?>
                                    ><?= $escape($mon_hoc["ten_mon"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-search me-1" aria-hidden="true"></i>Tìm kiếm
                            </button>
                            <?php if ($co_bo_loc): ?>
                                <a class="btn btn-outline-secondary" href="danh_sach_giao_vien.php">Xóa lọc</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <?php if (count($danh_sach_giao_vien) > 0): ?>
                        <div class="table-responsive">
                            <table class="table teacher-table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col">Giáo viên</th>
                                        <th scope="col">Môn học phụ trách</th>
                                        <th scope="col">Trạng thái tài khoản</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($danh_sach_giao_vien as $giao_vien): ?>
                                        <?php
                                        $ten_giao_vien = (string) $giao_vien["ho_ten"];
                                        $cac_mon = $mon_hoc_theo_giao_vien[(int) $giao_vien["id"]] ?? [];
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="teacher-name-cell">
                                                    <?= hien_thi_avatar_giao_vien(
                                                        isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                                                        $ten_giao_vien,
                                                        "teacher-row-avatar"
                                                    ) ?>
                                                    <span><?= $escape($ten_giao_vien) ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if (count($cac_mon) > 0): ?>
                                                    <div class="subject-list">
                                                        <?php foreach ($cac_mon as $ten_mon): ?>
                                                            <span class="subject-badge"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($ten_mon) ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="no-subject">Chưa có môn học được phân công</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="approval-badge">
                                                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                                    <?= $escape($giao_vien["trang_thai_duyet"] === "da_duyet" ? "Đã phê duyệt" : $giao_vien["trang_thai_duyet"]) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="list-empty" role="status">
                            <i class="bi bi-person-lines-fill" aria-hidden="true"></i>
                            <?php if ($co_bo_loc): ?>
                                Không tìm thấy giáo viên đã được phê duyệt phù hợp với điều kiện tìm kiếm.
                            <?php else: ?>
                                Hiện chưa có giáo viên nào được phê duyệt.
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>
                <?php if (!$co_bo_loc && count($danh_sach_giao_vien) === 1 && (int) $danh_sach_giao_vien[0]["id"] === (int) $giao_vien_dang_nhap["id"]): ?>
                    <p class="mt-3 mb-0 text-secondary small" role="status">
                        Đây là tài khoản giáo viên đã được phê duyệt duy nhất hiện có, vì vậy danh sách đang hiển thị tài khoản của bạn.
                    </p>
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
