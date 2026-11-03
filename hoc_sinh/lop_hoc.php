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
$khoi_loc = null;
if (array_key_exists("khoi", $_GET)) {
    if (!is_string($_GET["khoi"])) {
        http_response_code(400);
        exit("Khối học không hợp lệ.");
    }

    $gia_tri_khoi = trim($_GET["khoi"]);
    if ($gia_tri_khoi !== "" && !in_array($gia_tri_khoi, ["10", "11", "12"], true)) {
        http_response_code(400);
        exit("Khối học không hợp lệ.");
    }
    $khoi_loc = $gia_tri_khoi === "" ? null : $gia_tri_khoi;
}

try {
    $stmt = $conn->prepare(
        "SELECT u.id, u.ho_ten, u.anh_dai_dien, u.lop_hoc_id
         FROM nguoi_dung AS u
         WHERE u.id = :hoc_sinh_id
           AND u.vai_tro = 'hocsinh'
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

    $sql = "SELECT id, ten_lop, khoi_lop
            FROM lop_hoc
            WHERE khoi_lop IN ('10', '11', '12')";
    $tham_so = [];
    if ($khoi_loc !== null) {
        $sql .= " AND khoi_lop = :khoi_lop";
        $tham_so["khoi_lop"] = $khoi_loc;
    }
    $sql .= " ORDER BY CAST(khoi_lop AS UNSIGNED), ten_lop, id";
    $stmt = $conn->prepare($sql);
    $stmt->execute($tham_so);
    $danh_sach_lop = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log("Student class list load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải danh sách lớp học lúc này.");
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
    <meta name="description" content="Danh sách các lớp khối 10, 11 và 12.">
    <title>Danh sách lớp học | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .filter-form { display: flex; align-items: end; gap: 10px; margin-bottom: 18px; }
        .filter-field { width: min(100%, 310px); }
        .filter-field label { display: block; margin-bottom: 6px; color: #71819a; font-size: 11px; font-weight: 600; }
        .filter-field .form-select { border-color: #e2eaf4; color: #334b6b; font-size: 12px; }
        .filter-form .btn { font-size: 11px; }
        .class-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .class-card { position: relative; display: flex; min-height: 128px; align-items: center; gap: 16px; padding: 20px; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28, 59, 102, .035); }
        .class-card.is-current { border-color: #8bbdff; background: #f3f8ff; box-shadow: 0 5px 18px rgba(28, 103, 196, .08); }
        a.class-card { color: inherit; text-decoration: none; }
        a.class-card:hover { border-color: #5aa2ff; box-shadow: 0 8px 22px rgba(28, 103, 196, .13); }
        .class-card-link { display: inline-flex !important; align-items: center; gap: 5px; margin-top: 7px; color: #0878f9; font-size: 10px; font-weight: 700; }
        .class-icon { display: grid; width: 48px; height: 48px; flex: 0 0 48px; place-items: center; border-radius: 13px; background: #edf5ff; color: #0878f9; font-size: 22px; }
        .class-card.is-current .class-icon { background: #dcecff; }
        .class-copy { min-width: 0; }
        .class-copy strong { display: block; color: #203452; font-size: 15px; font-weight: 700; }
        .class-copy span { display: block; margin-top: 5px; color: #8391a7; font-size: 11px; }
        .current-badge { display: inline-flex; align-items: center; gap: 5px; margin-top: 10px; padding: 5px 8px; border-radius: 20px; background: #eaf8f1; color: #178657; font-size: 10px; font-weight: 700; }
        .empty-state { padding: 38px 18px; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; color: #8391a7; font-size: 12px; text-align: center; }
        .empty-state i { display: block; margin-bottom: 9px; color: #91bfff; font-size: 27px; }
        .mobile-menu-button, .sidebar-backdrop { display: none; }
        @media (max-width: 1050px) { .class-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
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
        @media (max-width: 575.98px) {
            .class-grid { grid-template-columns: 1fr; gap: 10px; }
            .class-card { min-height: 108px; padding: 16px; }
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
            <a class="student-nav-link" href="ket_qua.php"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
            <a class="student-nav-link active" href="lop_hoc.php" aria-current="page"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách lớp học</span></a>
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
                <div><h1 class="topbar-title">Danh sách lớp học</h1><p class="topbar-subtitle">Các lớp thuộc khối 10, 11 và 12</p></div>
            </div>
            <div class="student-profile">
                <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, $ho_ten) ?>
                <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Học sinh</span></span>
            </div>
        </header>

        <main class="dashboard-main">
            <div class="section-heading">
                <div><h2>Các lớp trong trường</h2><p>Chỉ hiển thị tên lớp và khối học. Không hiển thị thông tin cá nhân học sinh.</p></div>
            </div>

            <form class="filter-form" method="get" action="lop_hoc.php">
                <div class="filter-field">
                    <label for="gradeFilter">Lọc theo khối</label>
                    <select class="form-select" id="gradeFilter" name="khoi">
                        <option value="">Tất cả các khối</option>
                        <option value="10" <?= $khoi_loc === "10" ? "selected" : "" ?>>Khối 10</option>
                        <option value="11" <?= $khoi_loc === "11" ? "selected" : "" ?>>Khối 11</option>
                        <option value="12" <?= $khoi_loc === "12" ? "selected" : "" ?>>Khối 12</option>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Lọc lớp</button>
                <?php if ($khoi_loc !== null): ?>
                    <a class="btn btn-outline-secondary" href="lop_hoc.php">Xóa bộ lọc</a>
                <?php endif; ?>
            </form>

            <?php if (!$danh_sach_lop): ?>
                <div class="empty-state"><i class="bi bi-inbox" aria-hidden="true"></i>Không có lớp học phù hợp với bộ lọc.</div>
            <?php else: ?>
                <section class="class-grid" aria-label="Danh sách lớp học">
                    <?php foreach ($danh_sach_lop as $lop): ?>
                        <?php $la_lop_hien_tai = $hoc_sinh["lop_hoc_id"] !== null && (int) $hoc_sinh["lop_hoc_id"] === (int) $lop["id"]; ?>
                        <<?= $la_lop_hien_tai ? "a" : "article" ?> class="class-card<?= $la_lop_hien_tai ? " is-current" : "" ?>"<?= $la_lop_hien_tai ? ' href="ban_cung_lop.php" aria-label="Xem danh sách bạn cùng lớp ' . $escape($lop["ten_lop"]) . '"' : "" ?>>
                            <span class="class-icon" aria-hidden="true"><i class="bi bi-building"></i></span>
                            <span class="class-copy">
                                <strong><?= $escape($lop["ten_lop"]) ?></strong>
                                <span>Khối <?= $escape($lop["khoi_lop"]) ?></span>
                                <?php if ($la_lop_hien_tai): ?>
                                    <span class="current-badge"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Lớp của tôi</span>
                                    <span class="class-card-link">Xem bạn cùng lớp <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                                <?php endif; ?>
                            </span>
                        </<?= $la_lop_hien_tai ? "a" : "article" ?>>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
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
