<?php
/**
 * Header dùng chung cho khu vực Quản trị.
 *
 * Trang gọi PHẢI khai báo các biến sau trước khi include:
 *   $admin        — mảng kết quả fetch() từ bảng nguoi_dung, bao gồm cột anh_dai_dien
 *   $ho_ten_admin — (string) họ tên hiển thị
 *   $trang_hien_tai — (string) tên file của trang đang hoạt động, ví dụ "quan_ly_giao_vien.php"
 *   $so_gv_cho_duyet — (int) số giáo viên chờ duyệt (dùng để hiện badge trên nav)
 *
 * Helper hien_thi_avatar_giao_vien() phải được require_once trước khi include file này.
 */
require_once __DIR__ . '/../giao_vien/_ho_tro_avatar.php';
// Bảo vệ: không cho truy cập trực tiếp file này
if (!defined("_ADMIN_HEADER_INCLUDED")) {
    define("_ADMIN_HEADER_INCLUDED", true);
}

$_thu_muc_avatar_admin = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "avatars";

// Danh sách các mục menu — [href, icon, label]
$_admin_nav_items = [
    ["index.php",              "bi-speedometer2",       "Tổng quan"],
    ["duyet_giao_vien.php",    "bi-person-check-fill",  "Duyệt giáo viên"],
    ["quan_ly_hoc_sinh.php",   "bi-people-fill",        "Học sinh"],
    ["quan_ly_giao_vien.php",  "bi-person-badge-fill",  "Giáo viên"],
    ["quan_ly_lop_hoc.php",    "bi-diagram-3-fill",     "Lớp học"],
    ["quan_ly_mon_hoc.php",    "bi-book-half",          "Môn học"],
    ["phan_cong_giang_day.php", "bi-person-lines-fill", "Phân công"],
    ["quan_ly_ky_thi.php",     "bi-journal-check",      "Kỳ thi"],
    ["quan_ly_ket_qua.php",    "bi-award-fill",         "Kết quả thi"],
    ["thong_ke.php",           "bi-graph-up-arrow",     "Báo cáo"],
    ["quan_ly_tin_tuc.php",    "bi-newspaper",          "Tin tức"],
    ["quan_ly_lien_he.php",    "bi-headset",            "Liên hệ"],
];

$_escape_hdr = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

$_so_gv = isset($so_gv_cho_duyet) && is_int($so_gv_cho_duyet) ? $so_gv_cho_duyet : 0;
$_trang = isset($trang_hien_tai) && is_string($trang_hien_tai) ? $trang_hien_tai : "";
?>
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
                    $ho_ten_admin,
                    "admin-avatar",
                    $_thu_muc_avatar_admin
                ) ?>
                <span class="admin-profile-copy">
                    <span class="admin-profile-name"><?= $_escape_hdr($ho_ten_admin) ?></span>
                    <span class="admin-profile-role">Quản trị viên</span>
                </span>
            </a>
            <a class="btn btn-outline-primary btn-sm" href="index.php">
                <i class="bi bi-grid-fill me-1" aria-hidden="true"></i>Bảng điều khiển
            </a>
            <a class="btn btn-outline-danger btn-sm" href="../dang_xuat.php">
                <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Đăng xuất
            </a>
        </div>
    </nav>
</header>

<div class="bg-white border-bottom shadow-sm">
    <div class="container page-container">
        <nav class="admin-nav-bar" aria-label="Menu chức năng quản trị">
            <?php foreach ($_admin_nav_items as [$_href, $_icon, $_label]): ?>
                <?php $_is_active = ($_trang === $_href); ?>
                <a
                    class="admin-nav-link<?= $_is_active ? " active" : "" ?>"
                    href="<?= $_escape_hdr($_href) ?>"
                    <?= $_is_active ? 'aria-current="page"' : "" ?>
                ><i class="bi <?= $_escape_hdr($_icon) ?>" aria-hidden="true"></i><?= $_escape_hdr($_label) ?><?php if ($_href === "duyet_giao_vien.php" && $_so_gv > 0): ?><span class="badge text-bg-warning rounded-pill ms-1"><?= $_so_gv ?></span><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</div>
