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

$id_hoc_sinh = filter_var(
    $_SESSION["user_id"],
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);
if ($id_hoc_sinh === false) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../dang_nhap.php");
    exit;
}

try {
    $stmt = $conn->prepare(
        "SELECT u.id, u.ho_ten, u.anh_dai_dien, u.lop_hoc_id
         FROM nguoi_dung AS u
         WHERE u.id = :hoc_sinh_id
           AND u.vai_tro = 'hocsinh'
         LIMIT 1"
    );
    $stmt->execute(["hoc_sinh_id" => $id_hoc_sinh]);
    $hoc_sinh = $stmt->fetch();
    if (!$hoc_sinh) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $lop_cua_toi = null;
    if ($hoc_sinh["lop_hoc_id"] !== null) {
        $stmt = $conn->prepare(
            "SELECT l.id, l.ten_lop, l.khoi_lop, l.nam_hoc
             FROM lop_hoc AS l
             WHERE l.id = :lop_hoc_id
             LIMIT 1"
        );
        $stmt->execute(["lop_hoc_id" => (int) $hoc_sinh["lop_hoc_id"]]);
        $lop_cua_toi = $stmt->fetch() ?: null;
    }

    $ban_cung_lop = [];
    if ($lop_cua_toi !== null) {
        $stmt = $conn->prepare(
            "SELECT u.ho_ten, u.anh_dai_dien
             FROM nguoi_dung AS u
             WHERE u.lop_hoc_id = :lop_hoc_id
               AND u.vai_tro = 'hocsinh'
               AND u.id <> :self_id
             ORDER BY u.ho_ten, u.id"
        );
        $stmt->execute([
            "lop_hoc_id" => (int) $lop_cua_toi["id"],
            "self_id" => (int) $hoc_sinh["id"]
        ]);
        $ban_cung_lop = $stmt->fetchAll();
    }
} catch (Throwable $e) {
    error_log("Student classmates list load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải danh sách bạn cùng lớp lúc này.");
}

$ho_ten = (string) $hoc_sinh["ho_ten"];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Danh sách học sinh cùng lớp với tài khoản của bạn.">
    <title>Bạn cùng lớp | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .roster-panel { overflow: hidden; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28, 59, 102, .035); }
        .roster-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; padding: 15px 20px; border-bottom: 1px solid #edf1f7; background: #f3f8ff; color: #334b6b; font-size: 11px; font-weight: 600; }
        .roster-summary .roster-count { margin-left: auto; padding: 4px 10px; border-radius: 20px; background: #fff; color: #0878f9; font-size: 10px; font-weight: 700; }
        .roster-table { width: 100%; border-collapse: collapse; }
        .roster-table caption { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .roster-table th { padding: 11px 20px; border-bottom: 1px solid #edf1f7; color: #91a0b8; font-size: 10px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; text-align: left; white-space: nowrap; }
        .roster-table td { padding: 11px 20px; border-bottom: 1px solid #f2f5fa; font-size: 13px; }
        .roster-table tbody tr:last-child td { border-bottom: 0; }
        .roster-table tbody tr:hover { background: #f8fbff; }
        .roster-index { width: 64px; color: #8391a7; font-size: 12px; font-weight: 700; }
        .roster-avatar { width: 80px; }
        .roster-name { color: #203452; font-weight: 600; }
        .empty-state { padding: 38px 18px; border: 1px solid #e9eef6; border-radius: 13px; background: #fff; color: #8391a7; font-size: 12px; text-align: center; }
        .empty-state i { display: block; margin-bottom: 9px; color: #91bfff; font-size: 27px; }
        .privacy-note { margin: 14px 0 0; color: #8391a7; font-size: 11px; }
        .mobile-menu-button, .sidebar-backdrop { display: none; }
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
            .roster-table th, .roster-table td { padding: 10px 14px; }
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
            <a class="student-nav-link" href="lop_hoc.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách lớp học</span></a>
            <a class="student-nav-link active" href="ban_cung_lop.php" aria-current="page"><i class="bi bi-person-badge" aria-hidden="true"></i><span>Bạn cùng lớp</span></a>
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
                <div><h1 class="topbar-title">Bạn cùng lớp</h1><p class="topbar-subtitle">Danh sách học sinh thuộc lớp của bạn</p></div>
            </div>
            <div class="student-profile">
                <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, $ho_ten) ?>
                <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Học sinh</span></span>
            </div>
        </header>

        <main class="dashboard-main">
            <?php if ($lop_cua_toi === null): ?>
                <div class="section-heading">
                    <div><h2>Bạn cùng lớp</h2><p>Thông tin lớp được lấy từ tài khoản của bạn</p></div>
                </div>
                <div class="empty-state">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    Tài khoản của bạn chưa được xếp lớp. Vui lòng liên hệ giáo viên chủ nhiệm để được hỗ trợ.
                </div>
            <?php else: ?>
                <div class="section-heading">
                    <div>
                        <h2>Lớp <?= $escape($lop_cua_toi["ten_lop"]) ?></h2>
                        <p>Khối <?= $escape($lop_cua_toi["khoi_lop"]) ?> · Năm học <?= $escape($lop_cua_toi["nam_hoc"]) ?> · Danh sách do nhà trường quản lý</p>
                    </div>
                </div>

                <?php if ($ban_cung_lop === []): ?>
                    <div class="empty-state">
                        <i class="bi bi-person-dash" aria-hidden="true"></i>
                        Lớp <?= $escape($lop_cua_toi["ten_lop"]) ?> chưa có học sinh nào khác trong danh sách.
                    </div>
                <?php else: ?>
                    <section class="roster-panel" aria-labelledby="rosterHeading">
                        <div class="roster-summary">
                            <span><i class="bi bi-people me-1" aria-hidden="true"></i>Lớp <?= $escape($lop_cua_toi["ten_lop"]) ?></span>
                            <span class="roster-count"><?= count($ban_cung_lop) ?> bạn</span>
                        </div>
                        <table class="roster-table">
                            <caption>Danh sách học sinh cùng lớp với bạn, không bao gồm chính bạn</caption>
                            <thead>
                                <tr id="rosterHeading">
                                    <th class="roster-index" scope="col">STT</th>
                                    <th class="roster-avatar" scope="col">Ảnh</th>
                                    <th scope="col">Họ và tên</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ban_cung_lop as $stt => $ban): ?>
                                    <tr>
                                        <td class="roster-index"><?= $stt + 1 ?></td>
                                        <td class="roster-avatar"><?= hien_thi_avatar_hoc_sinh($ban["anh_dai_dien"] ?? null, (string) $ban["ho_ten"]) ?></td>
                                        <td class="roster-name"><?= $escape($ban["ho_ten"]) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </section>
                <?php endif; ?>

                <p class="privacy-note"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>Chỉ hiển thị ảnh và họ tên của bạn cùng lớp.</p>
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
