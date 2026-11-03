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

$id_admin = (int) $_SESSION["user_id"];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$do_dai = static function (string $value): int {
    return function_exists("mb_strlen") ? mb_strlen($value, "UTF-8") : strlen($value);
};
$thu_muc_avatar = __DIR__ . DIRECTORY_SEPARATOR . "uploads"
    . DIRECTORY_SEPARATOR . "avatars";

if (
    !isset($_SESSION["csrf_ho_so_admin"])
    || !is_string($_SESSION["csrf_ho_so_admin"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_ho_so_admin"]) !== 1
) {
    $_SESSION["csrf_ho_so_admin"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_ho_so_admin"];

$thong_bao = $_SESSION["thong_bao_ho_so_admin"] ?? null;
unset($_SESSION["thong_bao_ho_so_admin"]);
$noi_dung_thong_bao = is_array($thong_bao)
    ? (string) ($thong_bao["message"] ?? "")
    : "";
$loai_thong_bao = is_array($thong_bao) && ($thong_bao["type"] ?? "") === "success"
    ? "success"
    : "danger";
$loi = "";
$ho_ten_nhap = null;
$tep_avatar_moi = null;

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";

    if (
        !is_string($token_gui_len)
        || !hash_equals($csrf_token, $token_gui_len)
    ) {
        http_response_code(403);
        exit("Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.");
    }

    try {
        if ($hanh_dong === "cap_nhat_ho_ten") {
            $ho_ten_nhap = isset($_POST["ho_ten"]) && is_string($_POST["ho_ten"])
                ? trim($_POST["ho_ten"])
                : "";

            if ($ho_ten_nhap === "") {
                $loi = "Vui lòng nhập họ tên.";
            } elseif ($do_dai($ho_ten_nhap) > 100) {
                $loi = "Họ tên không được vượt quá 100 ký tự.";
            } else {
                $stmt = $conn->prepare(
                    "UPDATE nguoi_dung
                     SET ho_ten = :ho_ten
                     WHERE id = :id AND vai_tro = 'admin'"
                );
                $stmt->execute([
                    "ho_ten" => $ho_ten_nhap,
                    "id" => $id_admin
                ]);

                $_SESSION["ho_ten"] = $ho_ten_nhap;
                $_SESSION["thong_bao_ho_so_admin"] = [
                    "type" => "success",
                    "message" => "Họ tên đã được cập nhật."
                ];
                header("Location: ho_so.php");
                exit;
            }
        } elseif ($hanh_dong === "cap_nhat_anh_dai_dien") {
            $tep_tai_len = $_FILES["anh_dai_dien"] ?? null;

            if (
                !is_array($tep_tai_len)
                || !isset($tep_tai_len["error"], $tep_tai_len["tmp_name"])
                || !is_int($tep_tai_len["error"])
            ) {
                $loi = "Vui lòng chọn ảnh đại diện cần tải lên.";
            } elseif ($tep_tai_len["error"] !== UPLOAD_ERR_OK) {
                $loi = match ($tep_tai_len["error"]) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ảnh vượt quá dung lượng cho phép 2MB.",
                    UPLOAD_ERR_NO_FILE => "Vui lòng chọn ảnh đại diện cần tải lên.",
                    default => "Không thể nhận tệp ảnh. Vui lòng thử lại."
                };
            } elseif (
                !is_string($tep_tai_len["tmp_name"])
                || !is_uploaded_file($tep_tai_len["tmp_name"])
                || !is_file($tep_tai_len["tmp_name"])
            ) {
                $loi = "Tệp tải lên không hợp lệ.";
            } else {
                $dung_luong = @filesize($tep_tai_len["tmp_name"]);
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tep_tai_len["tmp_name"]);
                $thong_tin_anh = @getimagesize($tep_tai_len["tmp_name"]);
                $dinh_dang = [
                    "image/jpeg" => ["jpg", IMAGETYPE_JPEG],
                    "image/png" => ["png", IMAGETYPE_PNG],
                    "image/webp" => ["webp", IMAGETYPE_WEBP]
                ];

                if (!is_int($dung_luong) || $dung_luong < 1 || $dung_luong > 2 * 1024 * 1024) {
                    $loi = "Ảnh phải có dung lượng tối đa 2MB.";
                } elseif (
                    !is_string($mime)
                    || !isset($dinh_dang[$mime])
                    || !is_array($thong_tin_anh)
                    || ($thong_tin_anh[2] ?? null) !== $dinh_dang[$mime][1]
                    || ($thong_tin_anh[0] ?? 0) < 1
                    || ($thong_tin_anh[1] ?? 0) < 1
                ) {
                    $loi = "Tệp tải lên không phải ảnh JPG, PNG hoặc WebP hợp lệ.";
                } else {
                    $thu_muc_uploads = dirname($thu_muc_avatar);
                    if (
                        (!is_dir($thu_muc_uploads) && !mkdir($thu_muc_uploads, 0750, true) && !is_dir($thu_muc_uploads))
                        || (!is_dir($thu_muc_avatar) && !mkdir($thu_muc_avatar, 0750, true) && !is_dir($thu_muc_avatar))
                    ) {
                        $loi = "Không thể tạo thư mục lưu ảnh đại diện.";
                    } else {
                        $thu_muc_admin_thuc = realpath(__DIR__);
                        $thu_muc_uploads_thuc = realpath($thu_muc_uploads);
                        $thu_muc_avatar_thuc = realpath($thu_muc_avatar);

                        if (
                            $thu_muc_admin_thuc === false
                            || $thu_muc_uploads_thuc === false
                            || $thu_muc_avatar_thuc === false
                            || dirname($thu_muc_uploads_thuc) !== $thu_muc_admin_thuc
                            || dirname($thu_muc_avatar_thuc) !== $thu_muc_uploads_thuc
                        ) {
                            $loi = "Thư mục lưu ảnh không nằm trong khu vực được phép.";
                        } else {
                            $duoi_tep = $dinh_dang[$mime][0];
                            $ten_tep_moi = bin2hex(random_bytes(16)) . "." . $duoi_tep;
                            $tep_avatar_moi = $thu_muc_avatar_thuc . DIRECTORY_SEPARATOR . $ten_tep_moi;

                            if (!move_uploaded_file($tep_tai_len["tmp_name"], $tep_avatar_moi)) {
                                $tep_avatar_moi = null;
                                $loi = "Không thể lưu ảnh đại diện. Vui lòng thử lại.";
                            } else {
                                $conn->beginTransaction();
                                $stmt = $conn->prepare(
                                    "SELECT anh_dai_dien
                                     FROM nguoi_dung
                                     WHERE id = :id AND vai_tro = 'admin'
                                     FOR UPDATE"
                                );
                                $stmt->execute(["id" => $id_admin]);
                                $anh_cu = $stmt->fetchColumn();

                                if ($anh_cu === false) {
                                    throw new RuntimeException("Admin account no longer exists.");
                                }

                                $stmt = $conn->prepare(
                                    "UPDATE nguoi_dung
                                     SET anh_dai_dien = :anh_dai_dien
                                     WHERE id = :id AND vai_tro = 'admin'"
                                );
                                $stmt->execute([
                                    "anh_dai_dien" => "uploads/avatars/" . $ten_tep_moi,
                                    "id" => $id_admin
                                ]);
                                $conn->commit();

                                $tep_avatar_moi = null;
                                if (
                                    is_string($anh_cu)
                                    && preg_match(
                                        '#\Auploads/avatars/([a-f0-9]{32}\.(?:jpg|png|webp))\z#',
                                        $anh_cu,
                                        $matches
                                    ) === 1
                                ) {
                                    $tep_cu = $thu_muc_avatar_thuc . DIRECTORY_SEPARATOR . $matches[1];
                                    $tep_cu_thuc = realpath($tep_cu);
                                    if (
                                        $tep_cu_thuc !== false
                                        && is_file($tep_cu_thuc)
                                        && dirname($tep_cu_thuc) === $thu_muc_avatar_thuc
                                        && !unlink($tep_cu_thuc)
                                    ) {
                                        error_log("Unable to remove replaced admin avatar file.");
                                    }
                                }

                                $_SESSION["thong_bao_ho_so_admin"] = [
                                    "type" => "success",
                                    "message" => "Ảnh đại diện đã được cập nhật."
                                ];
                                header("Location: ho_so.php");
                                exit;
                            }
                        }
                    }
                }
            }
        } elseif ($hanh_dong === "doi_mat_khau") {
            $mat_khau_hien_tai = isset($_POST["mat_khau_hien_tai"]) && is_string($_POST["mat_khau_hien_tai"])
                ? $_POST["mat_khau_hien_tai"]
                : "";
            $mat_khau_moi = isset($_POST["mat_khau_moi"]) && is_string($_POST["mat_khau_moi"])
                ? $_POST["mat_khau_moi"]
                : "";
            $xac_nhan_mat_khau = isset($_POST["xac_nhan_mat_khau"]) && is_string($_POST["xac_nhan_mat_khau"])
                ? $_POST["xac_nhan_mat_khau"]
                : "";

            if ($mat_khau_hien_tai === "" || $mat_khau_moi === "" || $xac_nhan_mat_khau === "") {
                $loi = "Vui lòng nhập đầy đủ các trường đổi mật khẩu.";
            } elseif (
                strlen($mat_khau_moi) < 8
                || strlen($mat_khau_moi) > 72
                || preg_match("/[A-Z]/", $mat_khau_moi) !== 1
                || preg_match("/[a-z]/", $mat_khau_moi) !== 1
                || preg_match("/[0-9]/", $mat_khau_moi) !== 1
            ) {
                $loi = "Mật khẩu mới cần dài từ 8 đến 72 ký tự và có chữ hoa, chữ thường cùng chữ số.";
            } elseif ($mat_khau_moi !== $xac_nhan_mat_khau) {
                $loi = "Mật khẩu mới và xác nhận mật khẩu không khớp.";
            } elseif ($mat_khau_hien_tai === $mat_khau_moi) {
                $loi = "Mật khẩu mới phải khác mật khẩu hiện tại.";
            } else {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT mat_khau
                     FROM nguoi_dung
                     WHERE id = :id AND vai_tro = 'admin'
                     FOR UPDATE"
                );
                $stmt->execute(["id" => $id_admin]);
                $hash_hien_tai = $stmt->fetchColumn();

                if (
                    !is_string($hash_hien_tai)
                    || !password_verify($mat_khau_hien_tai, $hash_hien_tai)
                ) {
                    $conn->rollBack();
                    $loi = "Mật khẩu hiện tại không chính xác.";
                } else {
                    $hash_moi = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
                    if (!is_string($hash_moi)) {
                        throw new RuntimeException("Admin password hashing failed.");
                    }

                    $stmt = $conn->prepare(
                        "UPDATE nguoi_dung
                         SET mat_khau = :mat_khau
                         WHERE id = :id AND vai_tro = 'admin'"
                    );
                    $stmt->execute([
                        "mat_khau" => $hash_moi,
                        "id" => $id_admin
                    ]);
                    $conn->commit();
                    session_regenerate_id(true);
                    $_SESSION["thong_bao_ho_so_admin"] = [
                        "type" => "success",
                        "message" => "Mật khẩu đã được đổi thành công."
                    ];
                    header("Location: ho_so.php");
                    exit;
                }
            }
        } else {
            http_response_code(400);
            exit("Yêu cầu không hợp lệ.");
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if (is_string($tep_avatar_moi) && is_file($tep_avatar_moi) && !unlink($tep_avatar_moi)) {
            error_log("Unable to remove uncommitted admin avatar file.");
        }
        error_log("Admin profile update failed: " . $e->getMessage());
        http_response_code(500);
        exit("Không thể cập nhật hồ sơ lúc này. Vui lòng thử lại.");
    }
}

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, email, anh_dai_dien, vai_tro
         FROM nguoi_dung
         WHERE id = :id AND vai_tro = 'admin'
         LIMIT 1"
    );
    $stmt->execute(["id" => $id_admin]);
    $admin = $stmt->fetch();
    if (!$admin) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }
} catch (PDOException $e) {
    error_log("Admin profile load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải hồ sơ quản trị lúc này.");
}

$ho_ten = (string) $admin["ho_ten"];
if ($ho_ten_nhap === null) {
    $ho_ten_nhap = $ho_ten;
}
$email = (string) ($admin["email"] ?? "");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hồ sơ cá nhân | Khu vực Quản trị</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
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
        .profile-card { border: 1px solid #e7edf6; border-radius: 14px; background: #fff; box-shadow: 0 4px 14px rgba(22,53,98,.04); }
        .profile-avatar { display: inline-grid; width: 112px; height: 112px; place-items: center; border-radius: 50%; background: #e0eeff; color: #0878f9; font-size: 38px; font-weight: 700; }
        .profile-avatar-image { display: block; object-fit: cover; }
        .admin-header-profile { display: flex; align-items: center; gap: 9px; text-decoration: none; color: inherit; }
        .admin-header-profile .profile-avatar { width: 40px; height: 40px; font-size: 15px; }
        .admin-header-copy { display: grid; text-align: left; line-height: 1.3; }
        .admin-header-name { color: #203452; font-size: 12px; font-weight: 700; }
        .admin-header-role { color: #8391a7; font-size: 10px; }
        .profile-label { color: #405572; font-size: 12px; font-weight: 600; }
        @media (max-width: 767.98px) {
            .admin-header-copy { display: none; }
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
                <a class="admin-header-profile" href="ho_so.php" aria-label="Hồ sơ Quản trị viên">
                    <?= hien_thi_avatar_giao_vien(
                        isset($admin["anh_dai_dien"]) ? (string) $admin["anh_dai_dien"] : null,
                        $ho_ten,
                        "profile-avatar",
                        $thu_muc_avatar
                    ) ?>
                    <span class="admin-header-copy">
                        <span class="admin-header-name"><?= $escape($ho_ten) ?></span>
                        <span class="admin-header-role">Quản trị viên</span>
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
                <a class="admin-nav-link" href="index.php"><i class="bi bi-speedometer2" aria-hidden="true"></i>Tổng quan</a>
                <a class="admin-nav-link" href="duyet_giao_vien.php"><i class="bi bi-person-check-fill" aria-hidden="true"></i>Duyệt giáo viên</a>
                <a class="admin-nav-link" href="quan_ly_hoc_sinh.php"><i class="bi bi-people-fill" aria-hidden="true"></i>Học sinh</a>
                <a class="admin-nav-link" href="quan_ly_giao_vien.php"><i class="bi bi-person-badge-fill" aria-hidden="true"></i>Giáo viên</a>
                <a class="admin-nav-link" href="quan_ly_lop_hoc.php"><i class="bi bi-diagram-3-fill" aria-hidden="true"></i>Lớp học</a>
                <a class="admin-nav-link" href="quan_ly_mon_hoc.php"><i class="bi bi-book-half" aria-hidden="true"></i>Môn học</a>
                <a class="admin-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-journal-check" aria-hidden="true"></i>Kỳ thi</a>
                <a class="admin-nav-link" href="quan_ly_ket_qua.php"><i class="bi bi-award-fill" aria-hidden="true"></i>Kết quả thi</a>
                <a class="admin-nav-link" href="thong_ke.php"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i>Báo cáo</a>
                <a class="admin-nav-link" href="quan_ly_tin_tuc.php"><i class="bi bi-newspaper" aria-hidden="true"></i>Tin tức</a>
                <a class="admin-nav-link" href="quan_ly_lien_he.php"><i class="bi bi-headset" aria-hidden="true"></i>Liên hệ</a>
            </nav>
        </div>
    </div>

    <main class="container page-container py-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li>
                <li class="breadcrumb-item active" aria-current="page">Hồ sơ cá nhân</li>
            </ol>
        </nav>
        <div class="mb-4">
            <h1 class="h4 fw-bold text-navy mb-1">Hồ sơ cá nhân</h1>
            <p class="text-secondary small mb-0">Cập nhật thông tin và bảo mật tài khoản quản trị.</p>
        </div>

        <?php if ($loi !== ""): ?>
            <div class="alert alert-danger small" role="alert"><?= $escape($loi) ?></div>
        <?php elseif ($noi_dung_thong_bao !== ""): ?>
            <div class="alert alert-<?= $loai_thong_bao ?> small" role="<?= $loai_thong_bao === "success" ? "status" : "alert" ?>">
                <?= $escape($noi_dung_thong_bao) ?>
            </div>
        <?php endif; ?>

        <section class="profile-card p-4 mb-4" aria-labelledby="profileSummaryHeading">
            <h2 id="profileSummaryHeading" class="h6 fw-bold text-navy mb-3">Thông tin tài khoản</h2>
            <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-4">
                <?= hien_thi_avatar_giao_vien(
                    isset($admin["anh_dai_dien"]) ? (string) $admin["anh_dai_dien"] : null,
                    $ho_ten,
                    "profile-avatar",
                    $thu_muc_avatar
                ) ?>
                <div class="text-center text-sm-start">
                    <h3 class="h5 fw-bold text-navy mb-1"><?= $escape($ho_ten) ?></h3>
                    <p class="text-secondary small mb-2"><?= $email !== "" ? $escape($email) : "Chưa cập nhật email" ?></p>
                    <span class="badge text-bg-primary">Quản trị viên</span>
                </div>
            </div>
        </section>

        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <section class="profile-card p-4 h-100" aria-labelledby="personalInfoHeading">
                    <h2 id="personalInfoHeading" class="h6 fw-bold text-navy mb-3">Cập nhật họ tên</h2>
                    <form method="post" action="ho_so.php">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="cap_nhat_ho_ten">
                        <label class="form-label profile-label" for="hoTen">Họ và tên</label>
                        <input class="form-control mb-3" id="hoTen" name="ho_ten" type="text" maxlength="100" required value="<?= $escape($ho_ten_nhap) ?>">
                        <button class="btn btn-primary btn-sm" type="submit">
                            <i class="bi bi-check2 me-1" aria-hidden="true"></i>Lưu họ tên
                        </button>
                    </form>
                </section>
            </div>
            <div class="col-12 col-lg-6">
                <section class="profile-card p-4 h-100" aria-labelledby="avatarHeading">
                    <h2 id="avatarHeading" class="h6 fw-bold text-navy mb-3">Ảnh đại diện</h2>
                    <form method="post" action="ho_so.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="cap_nhat_anh_dai_dien">
                        <label class="form-label profile-label" for="anhDaiDien">Chọn ảnh JPG, PNG hoặc WebP (tối đa 2MB)</label>
                        <input class="form-control mb-3" id="anhDaiDien" name="anh_dai_dien" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                        <button class="btn btn-primary btn-sm" type="submit">
                            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Cập nhật ảnh
                        </button>
                    </form>
                </section>
            </div>
            <div class="col-12">
                <section class="profile-card p-4" aria-labelledby="passwordHeading">
                    <h2 id="passwordHeading" class="h6 fw-bold text-navy mb-1">Đổi mật khẩu</h2>
                    <p class="text-secondary small mb-3">Mật khẩu mới cần dài từ 8 đến 72 ký tự và có chữ hoa, chữ thường cùng chữ số.</p>
                    <form method="post" action="ho_so.php">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="doi_mat_khau">
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label profile-label" for="matKhauHienTai">Mật khẩu hiện tại</label>
                                <input class="form-control" id="matKhauHienTai" name="mat_khau_hien_tai" type="password" autocomplete="current-password" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label profile-label" for="matKhauMoi">Mật khẩu mới</label>
                                <input class="form-control" id="matKhauMoi" name="mat_khau_moi" type="password" autocomplete="new-password" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label profile-label" for="xacNhanMatKhau">Xác nhận mật khẩu mới</label>
                                <input class="form-control" id="xacNhanMatKhau" name="xac_nhan_mat_khau" type="password" autocomplete="new-password" required>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm mt-3" type="submit">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>Đổi mật khẩu
                        </button>
                    </form>
                </section>
            </div>
        </div>
    </main>
</body>
</html>
