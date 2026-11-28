<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "admin"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/../giao_vien/_ho_tro_avatar.php";

$ho_ten = (string) ($_SESSION["ho_ten"] ?? "Quản trị viên");
$thu_muc_avatar_admin = __DIR__ . DIRECTORY_SEPARATOR . "uploads"
    . DIRECTORY_SEPARATOR . "avatars";

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :id AND vai_tro = 'admin'
         LIMIT 1"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $admin = $stmt->fetch();
    if (!$admin) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }
    if (!empty($admin["ho_ten"])) {
        $ho_ten = (string) $admin["ho_ten"];
    }

    // 1. Thống kê số lượng học sinh thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'hocsinh'");
    $so_hoc_sinh = (int) $stmt->fetchColumn();

    // 2. Thống kê số lượng giáo viên & số giáo viên đang chờ duyệt thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien'");
    $so_giao_vien = (int) $stmt->fetchColumn();

    $stmt = $conn->query(
        "SELECT COUNT(*) FROM nguoi_dung
         WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'"
    );
    $so_gv_cho_duyet = (int) $stmt->fetchColumn();

    // 3. Thống kê số lượng lớp học thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM lop_hoc");
    $so_lop_hoc = (int) $stmt->fetchColumn();

    // 4. Thống kê số lượng môn học thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM mon_hoc");
    $so_mon_hoc = (int) $stmt->fetchColumn();

    // 5. Thống kê số lượng kỳ thi thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM ky_thi");
    $so_ky_thi = (int) $stmt->fetchColumn();

    // 6. Thống kê số lượng bài thi / lượt làm bài thực tế
    $stmt = $conn->query("SELECT COUNT(*) FROM bai_lam");
    $so_bai_thi = (int) $stmt->fetchColumn();

    // 7. Danh sách kỳ thi mới nhất (tối đa 5 kỳ thi thực tế từ MySQL)
    $stmt = $conn->query(
        "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc, k.trang_thai,
                m.ten_mon, l.ten_lop, COALESCE(u.ho_ten, 'Chưa xác định') AS ten_giao_vien
         FROM ky_thi AS k
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         LEFT JOIN nguoi_dung AS u ON u.id = d.giao_vien_id
         LEFT JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         ORDER BY k.ngay_tao DESC, k.id DESC
         LIMIT 5"
    );
    $cac_ky_thi_moi = $stmt->fetchAll();

    // 8. Danh sách bài thi nộp gần nhất (tối đa 5 bài thi thực tế từ MySQL)
    $stmt = $conn->query(
        "SELECT bl.id, bl.thoi_gian_bat_dau, bl.thoi_gian_nop, bl.diem, bl.trang_thai,
                COALESCE(hs.ho_ten, 'Chưa xác định') AS ten_hoc_sinh,
                l.ten_lop, k.ten_ky_thi, m.ten_mon
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         LEFT JOIN nguoi_dung AS hs ON hs.id = bl.hoc_sinh_id
         LEFT JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         ORDER BY COALESCE(bl.thoi_gian_nop, bl.thoi_gian_bat_dau) DESC, bl.id DESC
         LIMIT 5"
    );
    $cac_bai_thi_moi = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Admin Dashboard Error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải dữ liệu Bảng điều khiển quản trị lúc này. Vui lòng thử lại sau.");
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

$dinh_dang_thoi_gian = static function ($value): string {
    if (!$value) {
        return "—";
    }
    $ts = strtotime((string) $value);
    return $ts === false ? "—" : date("d/m/Y H:i", $ts);
};

// Hàm chuyển đổi trạng thái kỳ thi sang tiếng Việt chuẩn theo thời gian thực tế
$nhan_trang_thai_ky_thi = static function (array $ky_thi): array {
    $now = time();
    $start = !empty($ky_thi["ngay_bat_dau"]) ? strtotime((string) $ky_thi["ngay_bat_dau"]) : false;
    $end = !empty($ky_thi["ngay_ket_thuc"]) ? strtotime((string) $ky_thi["ngay_ket_thuc"]) : false;

    // Ưu tiên kiểm tra mốc thời gian bắt đầu và kết thúc thực tế
    if ($end !== false && $now >= $end) {
        return ["Đã kết thúc", "badge text-bg-secondary"];
    }
    if ($start !== false && $now < $start) {
        return ["Sắp diễn ra", "badge text-bg-warning text-dark"];
    }
    if ($start !== false && $end !== false && $now >= $start && $now < $end) {
        return ["Đang diễn ra", "badge text-bg-success"];
    }

    // Dự phòng theo giá trị cột trang_thai trong CSDL
    switch ($ky_thi["trang_thai"] ?? "") {
        case "dang_dien_ra":
            return ["Đang diễn ra", "badge text-bg-success"];
        case "da_ket_thuc":
            return ["Đã kết thúc", "badge text-bg-secondary"];
        case "chua_bat_dau":
            return ["Sắp diễn ra", "badge text-bg-warning text-dark"];
        default:
            return ["Chưa bắt đầu", "badge text-bg-light border text-secondary"];
    }
};

// Hàm chuyển đổi trạng thái bài thi sang tiếng Việt chuẩn
$nhan_trang_thai_bai_lam = static function (?string $trang_thai): array {
    switch ($trang_thai) {
        case "da_cham":
            return ["Đã chấm", "badge text-bg-success"];
        case "da_nop":
            return ["Đã nộp", "badge text-bg-primary"];
        case "dang_lam":
            return ["Đang làm", "badge text-bg-warning text-dark"];
        default:
            return ["Chưa hoàn thành", "badge text-bg-secondary"];
    }
};
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bảng điều khiển Quản trị | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .admin-nav-bar {
            display: flex;
            align-items: center;
            gap: 4px;
            overflow-x: auto;
            white-space: nowrap;
            padding: 4px 0;
        }

        .admin-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 8px;
            color: #4b6282;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all .15s ease;
        }

        .admin-nav-link:hover {
            background: #edf4fe;
            color: #0878f9;
        }

        .admin-nav-link.active {
            background: #e1effe;
            color: #0878f9;
            font-weight: 700;
        }

        .stat-card-link {
            display: block;
            text-decoration: none;
            color: inherit;
            height: 100%;
            transition: transform .18s ease, box-shadow .18s ease;
        }

        .stat-card-link:hover {
            transform: translateY(-4px);
        }

        .stat-box {
            position: relative;
            height: 100%;
            padding: 20px 18px;
            border: 1px solid #e7edf6;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(22, 53, 98, .04);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .stat-card-link:hover .stat-box {
            border-color: #bcd9fb;
            box-shadow: 0 10px 24px rgba(8, 120, 249, .10);
        }

        .stat-box-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }

        .stat-box-icon {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            border-radius: 12px;
            font-size: 20px;
        }

        .icon-blue   { background: #e8f2ff; color: #0878f9; }
        .icon-green  { background: #e6f9f0; color: #0eae80; }
        .icon-purple { background: #f3ebff; color: #8b43ed; }
        .icon-orange { background: #fff2df; color: #fa8b09; }
        .icon-pink   { background: #ffe9ee; color: #f33c65; }
        .icon-teal   { background: #e0f6f6; color: #0c9ea4; }

        .stat-box-title {
            color: #62748e;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        .stat-box-val {
            color: #102858;
            font-size: 28px;
            font-weight: 800;
            line-height: 1.1;
            margin-bottom: 4px;
        }

        .stat-box-sub {
            color: #8c9ba5;
            font-size: 11px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .shortcut-card {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 16px;
            border: 1px solid #e7edf6;
            border-radius: 12px;
            background: #fff;
            text-decoration: none;
            color: #243752;
            transition: all .16s ease;
        }

        .shortcut-card:hover {
            border-color: #9ac4f8;
            background: #f7faff;
            transform: translateX(3px);
            color: #0878f9;
        }

        .shortcut-icon {
            display: grid;
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            place-items: center;
            border-radius: 10px;
            font-size: 19px;
            background: #f0f5fc;
            color: #27548d;
            transition: background .16s ease, color .16s ease;
        }

        .shortcut-card:hover .shortcut-icon {
            background: #0878f9;
            color: #fff;
        }

        .shortcut-text strong {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 2px;
        }

        .shortcut-text small {
            display: block;
            color: #7b8ea7;
            font-size: 11px;
            line-height: 1.35;
        }

        .admin-hero {
            position: relative;
            border-radius: 16px;
            padding: 26px 28px;
            background: linear-gradient(135deg, #103264 0%, #0d4b9c 60%, #0878f9 100%);
            color: #fff;
            margin-bottom: 24px;
            box-shadow: 0 10px 28px rgba(13, 75, 156, .18);
        }

        .admin-hero h1 {
            font-size: 22px;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .admin-hero p {
            color: #e1edfc;
            font-size: 13px;
            margin-bottom: 0;
            max-width: 680px;
            line-height: 1.6;
        }

        .admin-profile-link {
            display: flex;
            align-items: center;
            gap: 9px;
            text-decoration: none;
        }

        .admin-avatar {
            display: inline-grid;
            width: 40px;
            height: 40px;
            flex: 0 0 40px;
            place-items: center;
            overflow: hidden;
            border: 1px solid #bae6fd;
            border-radius: 50%;
            background: #e0eeff;
            color: #0878f9;
            font-size: 15px;
            font-weight: 700;
        }

        .admin-avatar.profile-avatar-image {
            display: block;
            object-fit: cover;
        }

        .admin-profile-copy {
            display: grid;
            text-align: left;
            line-height: 1.3;
        }

        .admin-profile-name {
            color: #203452;
            font-size: 12px;
            font-weight: 700;
        }

        .admin-profile-role {
            color: #8391a7;
            font-size: 10px;
        }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="navbar container page-container" aria-label="Điều hướng quản trị">
            <a class="navbar-brand brand-lockup" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>KHU VỰC QUẢN TRỊ</small>
                </span>
            </a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a class="admin-profile-link me-2" href="ho_so.php" aria-label="Hồ sơ cá nhân Quản trị viên">
                    <?= hien_thi_avatar_giao_vien(
                        isset($admin["anh_dai_dien"]) ? (string) $admin["anh_dai_dien"] : null,
                        $ho_ten,
                        "admin-avatar",
                        $thu_muc_avatar_admin
                    ) ?>
                    <span class="admin-profile-copy">
                        <span class="admin-profile-name"><?= $escape($ho_ten) ?></span>
                        <span class="admin-profile-role">Quản trị viên</span>
                    </span>
                </a>
                <a class="btn btn-outline-primary btn-sm" href="index.php"><i class="bi bi-grid-fill me-1" aria-hidden="true"></i>Bảng điều khiển</a>
                <a class="btn btn-outline-danger btn-sm" href="../dang_xuat.php"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Đăng xuất</a>
            </div>
        </nav>
    </header>

    <div class="bg-white border-bottom shadow-sm">
        <div class="container page-container">
            <nav class="admin-nav-bar" aria-label="Menu chức năng quản trị">
                <a class="admin-nav-link active" href="index.php" aria-current="page">
                    <i class="bi bi-speedometer2" aria-hidden="true"></i>Tổng quan
                </a>
                <a class="admin-nav-link" href="duyet_giao_vien.php">
                    <i class="bi bi-person-check-fill" aria-hidden="true"></i>Duyệt giáo viên
                    <?php if ($so_gv_cho_duyet > 0): ?>
                        <span class="badge text-bg-warning rounded-pill"><?= $so_gv_cho_duyet ?></span>
                    <?php endif; ?>
                </a>
                <a class="admin-nav-link" href="quan_ly_hoc_sinh.php">
                    <i class="bi bi-people-fill" aria-hidden="true"></i>Học sinh
                </a>
                <a class="admin-nav-link" href="quan_ly_giao_vien.php">
                    <i class="bi bi-person-badge-fill" aria-hidden="true"></i>Giáo viên
                </a>
                <a class="admin-nav-link" href="quan_ly_lop_hoc.php">
                    <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>Lớp học
                </a>
                <a class="admin-nav-link" href="quan_ly_mon_hoc.php">
                    <i class="bi bi-book-half" aria-hidden="true"></i>Môn học
                </a>
                <a class="admin-nav-link" href="phan_cong_giang_day.php">
                    <i class="bi bi-person-lines-fill" aria-hidden="true"></i>Phân công
                </a>
                <a class="admin-nav-link" href="quan_ly_ky_thi.php">
                    <i class="bi bi-journal-check" aria-hidden="true"></i>Kỳ thi
                </a>
                <a class="admin-nav-link" href="quan_ly_ket_qua.php">
                    <i class="bi bi-award-fill" aria-hidden="true"></i>Kết quả thi
                </a>
                <a class="admin-nav-link" href="thong_ke.php">
                    <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>Báo cáo
                </a>
                <a class="admin-nav-link" href="quan_ly_tin_tuc.php">
                    <i class="bi bi-newspaper" aria-hidden="true"></i>Tin tức
                </a>
                <a class="admin-nav-link" href="quan_ly_lien_he.php">
                    <i class="bi bi-headset" aria-hidden="true"></i>Liên hệ
                </a>
            </nav>
        </div>
    </div>

    <main class="container page-container py-4">
        <section class="admin-hero">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h1><i class="bi bi-shield-lock-fill me-2" aria-hidden="true"></i>BẢNG ĐIỀU KHIỂN QUẢN TRỊ</h1>
                    <p>Chào mừng <strong><?= $escape($ho_ten) ?></strong> quay trở lại hệ thống. Quản trị toàn bộ tài khoản, lớp học, môn học, kỳ thi và thống kê kết quả trực tuyến.</p>
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-light btn-sm fw-semibold" href="duyet_giao_vien.php">
                        <i class="bi bi-person-check-fill me-1 text-primary" aria-hidden="true"></i>Duyệt giáo viên
                        <?php if ($so_gv_cho_duyet > 0): ?>
                            <span class="badge text-bg-danger ms-1"><?= $so_gv_cho_duyet ?></span>
                        <?php endif; ?>
                    </a>
                </div>
            </div>
        </section>

        <?php if ($so_gv_cho_duyet > 0): ?>
            <div class="alert alert-warning border-warning-subtle shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-4 rounded-3" role="status">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill fs-5 text-warning" aria-hidden="true"></i>
                    <span>Hiện đang có <strong><?= $so_gv_cho_duyet ?></strong> tài khoản giáo viên mới đăng ký đang chờ phê duyệt trước khi được đăng nhập vào hệ thống.</span>
                </div>
                <a class="btn btn-warning btn-sm fw-bold px-3" href="duyet_giao_vien.php">
                    <i class="bi bi-arrow-right-circle-fill me-1" aria-hidden="true"></i>Xem và Duyệt ngay
                </a>
            </div>
        <?php endif; ?>

        <!-- 6 Ô THỐNG KÊ KẾT NỐI MYSQL THỰC TẾ CÓ LIÊN KẾT ĐẾN TRANG QUẢN LÝ TƯƠNG ỨNG -->
        <section aria-labelledby="statsHeading" class="mb-4">
            <h2 id="statsHeading" class="h6 fw-bold text-uppercase text-secondary mb-3">
                <i class="bi bi-bar-chart-fill me-1 text-primary" aria-hidden="true"></i>Số liệu thống kê hệ thống (MySQL thực tế)
            </h2>
            <div class="row g-3">
                <!-- 1. Học sinh -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_hoc_sinh.php" class="stat-card-link" title="Xem và quản lý học sinh">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Học sinh</span>
                                    <span class="stat-box-icon icon-blue"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_hoc_sinh, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <span>Khối 10, 11, 12</span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 2. Giáo viên -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_giao_vien.php" class="stat-card-link" title="Xem và quản lý giáo viên">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Giáo viên</span>
                                    <span class="stat-box-icon icon-green"><i class="bi bi-person-badge-fill" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_giao_vien, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <?php if ($so_gv_cho_duyet > 0): ?>
                                    <span class="text-danger fw-bold"><?= $so_gv_cho_duyet ?> chờ duyệt</span>
                                <?php else: ?>
                                    <span class="text-success">Đã kích hoạt</span>
                                <?php endif; ?>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 3. Lớp học -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_lop_hoc.php" class="stat-card-link" title="Xem và quản lý lớp học">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Lớp học</span>
                                    <span class="stat-box-icon icon-purple"><i class="bi bi-diagram-3-fill" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_lop_hoc, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <span>3 Khối THPT</span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 4. Môn học -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_mon_hoc.php" class="stat-card-link" title="Xem và quản lý môn học">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Môn học</span>
                                    <span class="stat-box-icon icon-orange"><i class="bi bi-book-half" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_mon_hoc, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <span>Môn trắc nghiệm</span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 5. Kỳ thi -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_ky_thi.php" class="stat-card-link" title="Xem và quản lý kỳ thi">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Kỳ thi</span>
                                    <span class="stat-box-icon icon-pink"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_ky_thi, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <span>Lịch thi toàn trường</span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 6. Bài thi -->
                <div class="col-12 col-sm-6 col-lg-4 col-xl-2">
                    <a href="quan_ly_ket_qua.php" class="stat-card-link" title="Xem kết quả bài thi">
                        <div class="stat-box">
                            <div>
                                <div class="stat-box-top">
                                    <span class="stat-box-title">Lượt làm bài</span>
                                    <span class="stat-box-icon icon-teal"><i class="bi bi-clipboard2-data-fill" aria-hidden="true"></i></span>
                                </div>
                                <div class="stat-box-val"><?= number_format($so_bai_thi, 0, ",", ".") ?></div>
                            </div>
                            <div class="stat-box-sub">
                                <span>Đã nộp &amp; chấm điểm</span>
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                </div>
            </div>
        </section>

        <!-- PHÍM TẮT ĐIỀU HƯỚNG QUẢN TRỊ VIÊN -->
        <section aria-labelledby="shortcutsHeading" class="mb-4">
            <h2 id="shortcutsHeading" class="h6 fw-bold text-uppercase text-secondary mb-3">
                <i class="bi bi-grid-3x3-gap-fill me-1 text-primary" aria-hidden="true"></i>Phím tắt chức năng quản lý
            </h2>
            <div class="row g-3">
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="duyet_giao_vien.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-person-check-fill"></i></span>
                        <div class="shortcut-text">
                            <strong>Duyệt giáo viên</strong>
                            <small>Phê duyệt hoặc từ chối đơn đăng ký</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_hoc_sinh.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-people-fill"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý học sinh</strong>
                            <small>Xem, thêm, sửa, tìm kiếm, phân lớp</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_giao_vien.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-person-badge-fill"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý giáo viên</strong>
                            <small>Hồ sơ giáo viên, phân công môn dạy</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_lop_hoc.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-diagram-3-fill"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý lớp học</strong>
                            <small>Lớp khối 10, 11, 12 và năm học</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_mon_hoc.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-book-half"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý môn học</strong>
                            <small>Danh mục môn thi trắc nghiệm</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_ky_thi.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-journal-check"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý kỳ thi</strong>
                            <small>Lịch thi, đề thi và trạng thái tổ chức</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_ket_qua.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-award-fill"></i></span>
                        <div class="shortcut-text">
                            <strong>Kết quả thi</strong>
                            <small>Tra cứu điểm số, thời gian nộp bài</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="thong_ke.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-graph-up-arrow"></i></span>
                        <div class="shortcut-text">
                            <strong>Thống kê &amp; Báo cáo</strong>
                            <small>Phổ điểm, tỷ lệ đạt theo môn và lớp</small>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="quan_ly_tin_tuc.php" class="shortcut-card">
                        <span class="shortcut-icon"><i class="bi bi-newspaper"></i></span>
                        <div class="shortcut-text">
                            <strong>Quản lý Tin tức</strong>
                            <small>Soạn thảo, quản lý và xuất bản thông báo</small>
                        </div>
                    </a>
                </div>
            </div>
        </section>

        <!-- BẢNG HOẠT ĐỘNG THỰC TẾ: KỲ THI VÀ BÀI THI -->
        <div class="row g-4">
            <!-- Cột 1: Kỳ thi mới nhất -->
            <div class="col-12 col-lg-6">
                <section class="content-panel h-100" aria-labelledby="recentExamsTitle">
                    <div class="panel-heading mb-3">
                        <h2 id="recentExamsTitle" class="h6 mb-0 fw-bold">
                            <i class="bi bi-calendar2-event-fill me-1 text-primary" aria-hidden="true"></i>Kỳ thi mới nhất
                        </h2>
                        <a class="btn btn-outline-primary btn-sm" href="quan_ly_ky_thi.php">Xem tất cả</a>
                    </div>
                    <?php if (count($cac_ky_thi_moi) === 0): ?>
                        <div class="text-center py-4 text-secondary">
                            <i class="bi bi-inbox fs-1 d-block mb-2 text-primary"></i>
                            Chưa có kỳ thi nào được tạo trong hệ thống.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col">Tên kỳ thi</th>
                                        <th scope="col">Môn / Lớp</th>
                                        <th scope="col">Giáo viên</th>
                                        <th scope="col">Thời gian thi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cac_ky_thi_moi as $kt): ?>
                                        <?php $tt_ky_thi = $nhan_trang_thai_ky_thi($kt); ?>
                                        <tr>
                                            <td>
                                                <strong class="text-primary d-block mb-1"><?= $escape($kt["ten_ky_thi"]) ?></strong>
                                                <span class="<?= $escape($tt_ky_thi[1]) ?>">
                                                    <i class="bi <?= $tt_ky_thi[0] === 'Đang diễn ra' ? 'bi-play-circle-fill' : ($tt_ky_thi[0] === 'Sắp diễn ra' ? 'bi-clock-fill' : 'bi-check-circle-fill') ?> me-1" aria-hidden="true"></i><?= $escape($tt_ky_thi[0]) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="fw-medium text-dark"><?= $escape($kt["ten_mon"]) ?></div>
                                                <small class="text-secondary">Lớp: <?= $escape($kt["ten_lop"] ?? "Chưa gán") ?></small>
                                            </td>
                                            <td>
                                                <span class="d-inline-flex align-items-center gap-1 text-dark">
                                                    <i class="bi bi-person-fill text-secondary small" aria-hidden="true"></i><?= $escape($kt["ten_giao_vien"]) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div><?= $dinh_dang_thoi_gian($kt["ngay_bat_dau"]) ?></div>
                                                <small class="text-secondary">đến <?= $dinh_dang_thoi_gian($kt["ngay_ket_thuc"]) ?></small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <!-- Cột 2: Lượt nộp bài gần nhất -->
            <div class="col-12 col-lg-6">
                <section class="content-panel h-100" aria-labelledby="recentAttemptsTitle">
                    <div class="panel-heading mb-3">
                        <h2 id="recentAttemptsTitle" class="h6 mb-0 fw-bold">
                            <i class="bi bi-clipboard-check-fill me-1 text-primary" aria-hidden="true"></i>Lượt nộp bài gần nhất
                        </h2>
                        <a class="btn btn-outline-primary btn-sm" href="quan_ly_ket_qua.php">Xem tất cả</a>
                    </div>
                    <?php if (count($cac_bai_thi_moi) === 0): ?>
                        <div class="text-center py-4 text-secondary">
                            <i class="bi bi-inbox fs-1 d-block mb-2 text-primary"></i>
                            Chưa có học sinh nào nộp bài thi.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col">Học sinh</th>
                                        <th scope="col">Kỳ thi / Môn</th>
                                        <th scope="col">Nộp lúc</th>
                                        <th scope="col" class="text-end">Điểm</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cac_bai_thi_moi as $bt): ?>
                                        <?php $tt_bai_thi = $nhan_trang_thai_bai_lam((string) ($bt["trang_thai"] ?? "")); ?>
                                        <tr>
                                            <td>
                                                <strong class="d-block text-dark mb-1"><?= $escape($bt["ten_hoc_sinh"]) ?></strong>
                                                <span class="badge text-bg-light border text-secondary">
                                                    Lớp: <?= $escape($bt["ten_lop"] ?? "Chưa xếp") ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="fw-medium text-primary"><?= $escape($bt["ten_ky_thi"]) ?></div>
                                                <small class="text-secondary">Môn: <?= $escape($bt["ten_mon"]) ?></small>
                                            </td>
                                            <td>
                                                <div><?= $dinh_dang_thoi_gian($bt["thoi_gian_nop"] ?? $bt["thoi_gian_bat_dau"]) ?></div>
                                                <span class="<?= $escape($tt_bai_thi[1]) ?> mt-1">
                                                    <?= $escape($tt_bai_thi[0]) ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <?php if ($bt["diem"] !== null): ?>
                                                    <span class="badge text-bg-success fs-6 fw-bold px-2 py-1">
                                                        <?= number_format((float) $bt["diem"], 2, ",", ".") ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-secondary">Chưa có</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </main>

    <footer class="site-footer mt-5">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small>
                </span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
