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
$do_dai = static function (string $value): int {
    return function_exists("mb_strlen") ? mb_strlen($value, "UTF-8") : strlen($value);
};
$dinh_dang_thoi_gian = static function ($value): string {
    if (!$value) {
        return "—";
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

if (
    !isset($_SESSION["csrf_ho_so"])
    || !is_string($_SESSION["csrf_ho_so"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_ho_so"]) !== 1
) {
    $_SESSION["csrf_ho_so"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_ho_so"];
$id_hoc_sinh = (int) $_SESSION["user_id"];
$thong_bao = $_SESSION["thong_bao_ho_so"] ?? null;
unset($_SESSION["thong_bao_ho_so"]);
$loai_thong_bao = is_array($thong_bao) && ($thong_bao["type"] ?? "") === "success"
    ? "success"
    : "danger";
$thong_bao = is_array($thong_bao) ? (string) ($thong_bao["message"] ?? "") : "";
$ho_ten_nhap = null;
$email_nhap = null;
$duong_dan_tep_avatar_moi = null;

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";
    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        http_response_code(403);
        exit("Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.");
    }

    try {
        if ($hanh_dong === "cap_nhat_ho_so") {
            $ho_ten_nhap = isset($_POST["ho_ten"]) && is_string($_POST["ho_ten"])
                ? trim($_POST["ho_ten"])
                : "";
            $email_nhap = isset($_POST["email"]) && is_string($_POST["email"])
                ? trim($_POST["email"])
                : "";

            if ($ho_ten_nhap === "" || $email_nhap === "") {
                $thong_bao = "Vui lòng nhập họ tên và email.";
            } elseif ($do_dai($ho_ten_nhap) > 100) {
                $thong_bao = "Họ tên không được vượt quá 100 ký tự.";
            } elseif (
                $do_dai($email_nhap) > 100
                || filter_var($email_nhap, FILTER_VALIDATE_EMAIL) === false
            ) {
                $thong_bao = "Vui lòng nhập địa chỉ email hợp lệ, tối đa 100 ký tự.";
            } else {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT id
                     FROM nguoi_dung
                     WHERE email = :email
                       AND id <> :hoc_sinh_id
                     LIMIT 1"
                );
                $stmt->execute([
                    "email" => $email_nhap,
                    "hoc_sinh_id" => $id_hoc_sinh
                ]);
                if ($stmt->fetchColumn()) {
                    $conn->rollBack();
                    $thong_bao = "Email này đã được sử dụng bởi một tài khoản khác.";
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE nguoi_dung
                         SET ho_ten = :ho_ten,
                             email = :email
                         WHERE id = :hoc_sinh_id
                           AND vai_tro = 'hocsinh'"
                    );
                    $stmt->execute([
                        "ho_ten" => $ho_ten_nhap,
                        "email" => $email_nhap,
                        "hoc_sinh_id" => $id_hoc_sinh
                    ]);
                    if ($stmt->rowCount() > 1) {
                        throw new RuntimeException("Unexpected number of student profiles updated.");
                    }
                    $conn->commit();
                    $_SESSION["thong_bao_ho_so"] = [
                        "type" => "success",
                        "message" => "Thông tin hồ sơ đã được cập nhật."
                    ];
                    header("Location: ho_so.php");
                    exit;
                }
            }
        } elseif ($hanh_dong === "cap_nhat_anh_dai_dien") {
            $tep_tai_len = $_FILES["anh_dai_dien"] ?? null;
            if (
                !is_array($tep_tai_len)
                || !isset($tep_tai_len["error"], $tep_tai_len["tmp_name"])
                || !is_int($tep_tai_len["error"])
            ) {
                $thong_bao = "Vui lòng chọn ảnh đại diện cần tải lên.";
            } elseif ($tep_tai_len["error"] !== UPLOAD_ERR_OK) {
                $thong_bao = match ($tep_tai_len["error"]) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ảnh vượt quá dung lượng cho phép 2MB.",
                    UPLOAD_ERR_NO_FILE => "Vui lòng chọn ảnh đại diện cần tải lên.",
                    default => "Không thể nhận tệp ảnh. Vui lòng thử lại."
                };
            } elseif (
                !is_string($tep_tai_len["tmp_name"])
                || !is_uploaded_file($tep_tai_len["tmp_name"])
                || !is_file($tep_tai_len["tmp_name"])
            ) {
                $thong_bao = "Tệp tải lên không hợp lệ.";
            } else {
                $dung_luong_tep = @filesize($tep_tai_len["tmp_name"]);
                if (!is_int($dung_luong_tep) || $dung_luong_tep < 1 || $dung_luong_tep > 2 * 1024 * 1024) {
                    $thong_bao = "Ảnh phải có dung lượng tối đa 2MB.";
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($tep_tai_len["tmp_name"]);
                    $thong_tin_anh = @getimagesize($tep_tai_len["tmp_name"]);
                    $dinh_dang_anh = [
                        "image/jpeg" => ["jpg", IMAGETYPE_JPEG],
                        "image/png" => ["png", IMAGETYPE_PNG],
                        "image/webp" => ["webp", IMAGETYPE_WEBP]
                    ];

                    if (
                        !is_string($mime)
                        || !isset($dinh_dang_anh[$mime])
                        || !is_array($thong_tin_anh)
                        || ($thong_tin_anh[2] ?? null) !== $dinh_dang_anh[$mime][1]
                        || ($thong_tin_anh[0] ?? 0) < 1
                        || ($thong_tin_anh[1] ?? 0) < 1
                    ) {
                        $thong_bao = "Tệp tải lên không phải ảnh JPG, PNG hoặc WebP hợp lệ.";
                    } else {
                        $thu_muc_anh = __DIR__ . "/uploads/avatars";
                        $duoi_tep = $dinh_dang_anh[$mime][0];
                        $ten_tep_moi = bin2hex(random_bytes(16)) . "." . $duoi_tep;
                        $duong_dan_tep_avatar_moi = $thu_muc_anh . DIRECTORY_SEPARATOR . $ten_tep_moi;
                        $gia_tri_anh_moi = "uploads/avatars/" . $ten_tep_moi;

                        if (!move_uploaded_file($tep_tai_len["tmp_name"], $duong_dan_tep_avatar_moi)) {
                            throw new RuntimeException("Unable to move uploaded student avatar.");
                        }

                        $conn->beginTransaction();
                        $stmt = $conn->prepare(
                            "SELECT anh_dai_dien
                             FROM nguoi_dung
                             WHERE id = :hoc_sinh_id
                               AND vai_tro = 'hocsinh'
                             FOR UPDATE"
                        );
                        $stmt->execute(["hoc_sinh_id" => $id_hoc_sinh]);
                        $anh_cu = $stmt->fetchColumn();
                        if ($anh_cu === false) {
                            throw new RuntimeException("Student account no longer exists.");
                        }

                        $stmt = $conn->prepare(
                            "UPDATE nguoi_dung
                             SET anh_dai_dien = :anh_dai_dien
                             WHERE id = :hoc_sinh_id
                               AND vai_tro = 'hocsinh'"
                        );
                        $stmt->execute([
                            "anh_dai_dien" => $gia_tri_anh_moi,
                            "hoc_sinh_id" => $id_hoc_sinh
                        ]);
                        if ($stmt->rowCount() !== 1) {
                            throw new RuntimeException("Student avatar was not updated.");
                        }
                        $conn->commit();
                        $duong_dan_tep_avatar_moi = null;

                        if (
                            is_string($anh_cu)
                            && preg_match(
                                '#\Auploads/avatars/([a-f0-9]{32}\.(?:jpg|png|webp))\z#',
                                $anh_cu,
                                $matches
                            ) === 1
                        ) {
                            $duong_dan_anh_cu = $thu_muc_anh . DIRECTORY_SEPARATOR . $matches[1];
                            if (is_file($duong_dan_anh_cu) && !@unlink($duong_dan_anh_cu)) {
                                error_log("Unable to remove replaced student avatar file.");
                            }
                        }

                        $_SESSION["thong_bao_ho_so"] = [
                            "type" => "success",
                            "message" => "Ảnh đại diện đã được cập nhật."
                        ];
                        header("Location: ho_so.php");
                        exit;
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
                $thong_bao = "Vui lòng nhập đầy đủ các trường đổi mật khẩu.";
            } elseif (
                strlen($mat_khau_moi) < 8
                || strlen($mat_khau_moi) > 72
                || preg_match("/[A-Z]/", $mat_khau_moi) !== 1
                || preg_match("/[a-z]/", $mat_khau_moi) !== 1
                || preg_match("/[0-9]/", $mat_khau_moi) !== 1
            ) {
                $thong_bao = "Mật khẩu mới cần dài từ 8 đến 72 byte và có chữ hoa, chữ thường cùng chữ số.";
            } elseif ($mat_khau_moi !== $xac_nhan_mat_khau) {
                $thong_bao = "Mật khẩu mới và xác nhận mật khẩu không khớp.";
            } elseif ($mat_khau_hien_tai === $mat_khau_moi) {
                $thong_bao = "Mật khẩu mới phải khác mật khẩu hiện tại.";
            } else {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT mat_khau
                     FROM nguoi_dung
                     WHERE id = :hoc_sinh_id
                       AND vai_tro = 'hocsinh'
                     FOR UPDATE"
                );
                $stmt->execute(["hoc_sinh_id" => $id_hoc_sinh]);
                $mat_khau_hash_hien_tai = $stmt->fetchColumn();
                if (
                    !is_string($mat_khau_hash_hien_tai)
                    || !password_verify($mat_khau_hien_tai, $mat_khau_hash_hien_tai)
                ) {
                    $conn->rollBack();
                    $thong_bao = "Mật khẩu hiện tại không chính xác.";
                } else {
                    $mat_khau_hash_moi = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
                    if (!is_string($mat_khau_hash_moi)) {
                        throw new RuntimeException("Password hashing failed.");
                    }
                    $stmt = $conn->prepare(
                        "UPDATE nguoi_dung
                         SET mat_khau = :mat_khau
                         WHERE id = :hoc_sinh_id
                           AND vai_tro = 'hocsinh'"
                    );
                    $stmt->execute([
                        "mat_khau" => $mat_khau_hash_moi,
                        "hoc_sinh_id" => $id_hoc_sinh
                    ]);
                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException("Student password was not updated.");
                    }
                    $conn->commit();
                    session_regenerate_id(true);
                    $_SESSION["thong_bao_ho_so"] = [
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
        if (
            is_string($duong_dan_tep_avatar_moi)
            && is_file($duong_dan_tep_avatar_moi)
            && !@unlink($duong_dan_tep_avatar_moi)
        ) {
            error_log("Unable to remove uncommitted student avatar file.");
        }
        error_log("Student profile update failed: " . $e->getMessage());
        http_response_code(500);
        exit("Không thể cập nhật hồ sơ lúc này. Vui lòng thử lại.");
    }
}

try {
    $stmt = $conn->prepare(
        "SELECT u.ho_ten, u.ten_dang_nhap, u.email, u.anh_dai_dien, u.vai_tro, u.ngay_tao,
                u.trang_thai_duyet, l.ten_lop, l.khoi_lop
         FROM nguoi_dung AS u
         LEFT JOIN lop_hoc AS l ON l.id = u.lop_hoc_id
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
} catch (Throwable $e) {
    error_log("Student profile load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải hồ sơ cá nhân lúc này.");
}

if ($ho_ten_nhap === null) {
    $ho_ten_nhap = (string) $hoc_sinh["ho_ten"];
}
if ($email_nhap === null) {
    $email_nhap = (string) ($hoc_sinh["email"] ?? "");
}
$ten_viet_tat = function_exists("mb_substr")
    ? mb_substr((string) $hoc_sinh["ho_ten"], 0, 1, "UTF-8")
    : substr((string) $hoc_sinh["ho_ten"], 0, 1);
$vai_tro_hien_thi = [
    "hocsinh" => "Học sinh",
    "giaovien" => "Giáo viên",
    "admin" => "Admin"
][$hoc_sinh["vai_tro"]] ?? "Không xác định";
$trang_thai_duyet_hien_thi = [
    "da_duyet" => "Đã duyệt",
    "cho_duyet" => "Chờ duyệt",
    "tu_choi" => "Từ chối"
][$hoc_sinh["trang_thai_duyet"]] ?? "Không xác định";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Xem và cập nhật hồ sơ cá nhân học sinh.">
    <title>Hồ sơ cá nhân | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f3f7fc; }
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
        .profile-avatar { display: grid; width: 39px; height: 39px; flex: 0 0 auto; place-items: center; border: 2px solid #fff; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { object-fit: cover; }
        .profile-name { display: block; color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { display: block; margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 28px clamp(20px, 3.4vw, 48px) 48px; }
        .page-intro { margin-bottom: 20px; }
        .page-eyebrow { display: inline-flex; align-items: center; gap: 7px; margin-bottom: 7px; color: #0878f9; font-size: 10px; font-weight: 800; letter-spacing: .11em; text-transform: uppercase; }
        .page-heading { margin: 0; color: #17365f; font-size: clamp(21px, 2.2vw, 27px); font-weight: 800; letter-spacing: -.035em; }
        .page-description { margin: 6px 0 0; color: #71829a; font-size: 12px; }
        .alert { margin-bottom: 18px; border-radius: 11px; font-size: 12px; }
        .profile-hero { position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: clamp(20px, 3vw, 34px); overflow: hidden; margin-bottom: 20px; padding: clamp(22px, 3vw, 32px); border: 1px solid #dce9f8; border-radius: 19px; background: linear-gradient(115deg, #fff 10%, #f6faff 66%, #eaf4ff 100%); box-shadow: 0 10px 30px rgba(34, 82, 145, .065); }
        .profile-hero::after { position: absolute; top: -96px; right: -65px; width: 250px; height: 250px; border: 1px solid rgba(8, 120, 249, .08); border-radius: 50%; box-shadow: 0 0 0 26px rgba(8, 120, 249, .025), 0 0 0 54px rgba(8, 120, 249, .02); content: ""; pointer-events: none; }
        .avatar-editor { position: relative; z-index: 1; display: grid; justify-items: center; gap: 13px; margin: 0; }
        .avatar-stage { position: relative; width: 132px; height: 132px; }
        .avatar-stage .profile-avatar { width: 132px; height: 132px; border: 5px solid #fff; background: #e5f1ff; box-shadow: 0 0 0 1px #d9e7f7, 0 8px 20px rgba(35, 77, 129, .14); font-size: 43px; }
        .avatar-camera { position: absolute; right: 1px; bottom: 4px; display: grid; width: 39px; height: 39px; place-items: center; border: 3px solid #fff; border-radius: 50%; background: #0878f9; color: #fff; cursor: pointer; font-size: 15px; box-shadow: 0 4px 10px rgba(8, 81, 177, .22); transition: transform .15s ease, background .15s ease; }
        .avatar-camera:hover { transform: translateY(-2px); background: #0668dc; }
        .avatar-file-input { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; clip-path: inset(50%); }
        .avatar-file-input:focus-visible + .avatar-camera { outline: 3px solid rgba(8, 120, 249, .3); outline-offset: 3px; }
        .avatar-editor .btn { min-width: 144px; }
        .profile-hero-copy { position: relative; z-index: 1; min-width: 0; }
        .profile-hero-copy .eyebrow { margin: 0 0 5px; color: #6681a2; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .profile-hero-copy h2 { margin: 0; color: #17365f; font-size: clamp(22px, 2.6vw, 31px); font-weight: 800; letter-spacing: -.035em; overflow-wrap: anywhere; }
        .profile-classline { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; color: #536983; font-size: 12px; font-weight: 600; }
        .profile-classline span { display: inline-flex; align-items: center; gap: 6px; }
        .profile-classline span + span { padding-left: 10px; border-left: 1px solid #d9e4f2; }
        .profile-badges { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 17px; }
        .profile-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #dbe8f7; border-radius: 999px; background: rgba(255, 255, 255, .8); color: #42607f; font-size: 10px; font-weight: 700; }
        .profile-badge.is-approved { border-color: #ccebdc; background: #effaf4; color: #19734b; }
        .profile-badge i { font-size: 12px; }
        .profile-section-grid, .profile-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .info-card, .form-card { min-width: 0; padding: 22px; border: 1px solid #e5ecf5; border-radius: 15px; background: #fff; box-shadow: 0 6px 20px rgba(28, 59, 102, .045); }
        .card-heading { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 19px; }
        .card-heading-icon { display: grid; width: 38px; height: 38px; flex: 0 0 38px; place-items: center; border-radius: 11px; background: #edf5ff; color: #0878f9; font-size: 17px; }
        .card-heading h3 { margin: 1px 0 4px; color: #203c61; font-size: 14px; font-weight: 800; }
        .card-heading p { margin: 0; color: #8391a7; font-size: 10px; line-height: 1.55; }
        .info-list { display: grid; gap: 0; }
        .info-item { display: grid; grid-template-columns: 30px minmax(0, 1fr); align-items: center; gap: 10px; min-height: 58px; padding: 9px 0; border-top: 1px solid #eff3f8; }
        .info-item:first-child { border-top: 0; }
        .info-item-icon { display: grid; width: 30px; height: 30px; place-items: center; border-radius: 9px; background: #f4f8fd; color: #6484aa; font-size: 14px; }
        .info-item-label { display: block; margin-bottom: 3px; color: #8998ad; font-size: 10px; }
        .info-item-value { display: block; color: #263f60; font-size: 12px; font-weight: 700; overflow-wrap: anywhere; }
        .profile-form-grid { margin-top: 18px; align-items: stretch; }
        .form-card { display: flex; flex-direction: column; padding: 22px; }
        .form-card form { display: flex; flex: 1; flex-direction: column; }
        .form-card h3 { margin: 0 0 5px; color: #203c61; font-size: 14px; font-weight: 800; }
        .form-card > p { margin: 0 0 19px; color: #8391a7; font-size: 10px; line-height: 1.6; }
        .form-label { margin-bottom: 6px; color: #526783; font-size: 10px; font-weight: 700; }
        .form-control { min-height: 43px; border-color: #dfe8f3; border-radius: 9px; color: #243d5e; font-size: 12px; box-shadow: none; }
        .form-control:focus { border-color: #77b2fb; box-shadow: 0 0 0 3px rgba(8, 120, 249, .11); }
        .form-text { color: #8391a7; font-size: 10px; }
        .form-actions { display: flex; justify-content: flex-end; margin-top: auto; padding-top: 18px; }
        .profile-action { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; gap: 7px; padding: 0 17px; border: 1px solid #0878f9; border-radius: 9px; background: #0878f9; color: #fff; font-size: 11px; font-weight: 700; box-shadow: 0 5px 12px rgba(8, 120, 249, .16); transition: background .15s ease, transform .15s ease, box-shadow .15s ease; }
        .profile-action:hover { transform: translateY(-1px); border-color: #0669df; background: #0669df; color: #fff; box-shadow: 0 7px 15px rgba(8, 120, 249, .2); }
        .profile-action:focus-visible { outline: 3px solid rgba(8, 120, 249, .25); outline-offset: 2px; }
        .avatar-note { margin-top: -4px; color: #8797ad; font-size: 10px; text-align: center; }
        .password-grid { row-gap: 14px; }
        .mobile-menu-button, .sidebar-backdrop { display: none; }
        @media (max-width: 991.98px) {
            .profile-section-grid, .profile-form-grid { grid-template-columns: 1fr; }
        }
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
            .profile-hero { grid-template-columns: 1fr; justify-items: center; gap: 18px; padding: 23px 18px; text-align: center; }
            .profile-hero-copy { width: 100%; }
            .profile-classline, .profile-badges { justify-content: center; }
            .info-card, .form-card { padding: 18px; }
            .profile-action { width: 100%; }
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
            <a class="student-nav-link" href="ban_cung_lop.php"><i class="bi bi-person-badge" aria-hidden="true"></i><span>Bạn cùng lớp</span></a>
            <a class="student-nav-link active" href="ho_so.php" aria-current="page"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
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
                <div><h1 class="topbar-title">Hồ sơ cá nhân</h1><p class="topbar-subtitle">Quản lý thông tin tài khoản của bạn</p></div>
            </div>
            <div class="student-profile">
                <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, (string) $hoc_sinh["ho_ten"]) ?>
                <span class="profile-copy"><span class="profile-name"><?= $escape($hoc_sinh["ho_ten"]) ?></span><span class="profile-role">Học sinh</span></span>
            </div>
        </header>

        <main class="dashboard-main">
            <div class="page-intro">
                <span class="page-eyebrow"><i class="bi bi-person-vcard" aria-hidden="true"></i> Tài khoản học sinh</span>
                <h2 class="page-heading">Hồ sơ cá nhân</h2>
                <p class="page-description">Quản lý thông tin cá nhân và bảo mật tài khoản của bạn.</p>
            </div>

            <?php if ($thong_bao !== ""): ?>
                <div class="alert alert-<?= $escape($loai_thong_bao) ?>" role="alert"><?= $escape($thong_bao) ?></div>
            <?php endif; ?>

            <section class="profile-hero" aria-labelledby="profileHeroTitle">
                <form class="avatar-editor" method="post" action="ho_so.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="cap_nhat_anh_dai_dien">
                    <div class="avatar-stage" id="avatarPreview">
                        <?= hien_thi_avatar_hoc_sinh($hoc_sinh["anh_dai_dien"] ?? null, (string) $hoc_sinh["ho_ten"]) ?>
                        <input class="avatar-file-input" id="anhDaiDien" name="anh_dai_dien" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-label="Chọn ảnh đại diện" required>
                        <label class="avatar-camera" for="anhDaiDien" title="Chọn ảnh đại diện"><i class="bi bi-camera-fill" aria-hidden="true"></i></label>
                    </div>
                    <button class="profile-action" type="submit"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>Tải ảnh lên</button>
                    <span class="avatar-note">JPG, PNG hoặc WebP · tối đa 2MB</span>
                </form>
                <div class="profile-hero-copy">
                    <p class="eyebrow">Hồ sơ học sinh</p>
                    <h2 id="profileHeroTitle"><?= $escape($hoc_sinh["ho_ten"]) ?></h2>
                    <div class="profile-classline">
                        <span><i class="bi bi-mortarboard" aria-hidden="true"></i><?= $escape($hoc_sinh["ten_lop"] ?: "Chưa xếp lớp") ?></span>
                        <span><i class="bi bi-layers" aria-hidden="true"></i><?= $hoc_sinh["khoi_lop"] !== null ? "Khối " . $escape($hoc_sinh["khoi_lop"]) : "Chưa xác định khối" ?></span>
                    </div>
                    <div class="profile-badges">
                        <span class="profile-badge"><i class="bi bi-person-badge" aria-hidden="true"></i><?= $escape($vai_tro_hien_thi) ?></span>
                        <span class="profile-badge is-approved"><i class="bi bi-patch-check-fill" aria-hidden="true"></i><?= $escape($trang_thai_duyet_hien_thi) ?></span>
                    </div>
                </div>
            </section>

            <section class="profile-section-grid" aria-label="Thông tin hồ sơ">
                <article class="info-card" aria-labelledby="personalInfoTitle">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></span>
                        <div><h3 id="personalInfoTitle">Thông tin cá nhân</h3><p>Thông tin cơ bản của tài khoản học sinh.</p></div>
                    </div>
                    <div class="info-list">
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-person" aria-hidden="true"></i></span><div><span class="info-item-label">Họ và tên</span><strong class="info-item-value"><?= $escape($hoc_sinh["ho_ten"]) ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-at" aria-hidden="true"></i></span><div><span class="info-item-label">Tên đăng nhập</span><strong class="info-item-value"><?= $escape($hoc_sinh["ten_dang_nhap"]) ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span><div><span class="info-item-label">Email</span><strong class="info-item-value"><?= $escape($hoc_sinh["email"] ?: "Chưa cập nhật") ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span><div><span class="info-item-label">Ngày tạo tài khoản</span><strong class="info-item-value"><?= $escape($dinh_dang_thoi_gian($hoc_sinh["ngay_tao"])) ?></strong></div></div>
                    </div>
                </article>

                <article class="info-card" aria-labelledby="studyInfoTitle">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></span>
                        <div><h3 id="studyInfoTitle">Thông tin học tập</h3><p>Thông tin lớp và quyền truy cập do nhà trường quản lý.</p></div>
                    </div>
                    <div class="info-list">
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-building" aria-hidden="true"></i></span><div><span class="info-item-label">Lớp học</span><strong class="info-item-value"><?= $escape($hoc_sinh["ten_lop"] ?: "Chưa xếp lớp") ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-layers" aria-hidden="true"></i></span><div><span class="info-item-label">Khối học</span><strong class="info-item-value"><?= $hoc_sinh["khoi_lop"] !== null ? "Khối " . $escape($hoc_sinh["khoi_lop"]) : "—" ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span><div><span class="info-item-label">Vai trò</span><strong class="info-item-value"><?= $escape($vai_tro_hien_thi) ?></strong></div></div>
                        <div class="info-item"><span class="info-item-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></span><div><span class="info-item-label">Trạng thái duyệt</span><strong class="info-item-value"><?= $escape($trang_thai_duyet_hien_thi) ?></strong></div></div>
                    </div>
                </article>
            </section>

            <section class="profile-form-grid" aria-label="Cài đặt tài khoản">
                <article class="form-card" aria-labelledby="editProfileTitle">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
                        <div><h3 id="editProfileTitle">Cập nhật thông tin</h3><p>Chỉnh sửa họ tên và email liên hệ.</p></div>
                    </div>
                    <form method="post" action="ho_so.php" autocomplete="on">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="cap_nhat_ho_so">
                        <div class="mb-3">
                            <label class="form-label" for="hoTen">Họ và tên</label>
                            <input class="form-control" id="hoTen" name="ho_ten" type="text" maxlength="100" value="<?= $escape($ho_ten_nhap) ?>" autocomplete="name" required>
                        </div>
                        <div>
                            <label class="form-label" for="email">Email</label>
                            <input class="form-control" id="email" name="email" type="email" maxlength="100" value="<?= $escape($email_nhap) ?>" autocomplete="email" required>
                        </div>
                        <div class="form-actions"><button class="profile-action" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i>Lưu thay đổi</button></div>
                    </form>
                </article>

                <article class="form-card" aria-labelledby="changePasswordTitle">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                        <div><h3 id="changePasswordTitle">Đổi mật khẩu</h3><p>Mật khẩu mới cần có chữ hoa, chữ thường và chữ số.</p></div>
                    </div>
                    <form method="post" action="ho_so.php" autocomplete="on">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="doi_mat_khau">
                        <div class="password-grid">
                            <div class="mb-3">
                                <label class="form-label" for="matKhauHienTai">Mật khẩu hiện tại</label>
                                <input class="form-control" id="matKhauHienTai" name="mat_khau_hien_tai" type="password" maxlength="72" autocomplete="current-password" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="matKhauMoi">Mật khẩu mới</label>
                                <input class="form-control" id="matKhauMoi" name="mat_khau_moi" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            </div>
                            <div>
                                <label class="form-label" for="xacNhanMatKhau">Xác nhận mật khẩu mới</label>
                                <input class="form-control" id="xacNhanMatKhau" name="xac_nhan_mat_khau" type="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            </div>
                        </div>
                        <div class="form-actions"><button class="profile-action" type="submit"><i class="bi bi-key-fill" aria-hidden="true"></i>Đổi mật khẩu</button></div>
                    </form>
                </article>
            </section>
        </main>
    </div>

    <script>
        const avatarInput = document.getElementById("anhDaiDien");
        const avatarPreview = document.getElementById("avatarPreview");
        let avatarPreviewUrl = null;

        avatarInput.addEventListener("change", function () {
            const file = avatarInput.files && avatarInput.files[0];
            if (!file) {
                return;
            }

            if (avatarPreviewUrl) {
                URL.revokeObjectURL(avatarPreviewUrl);
            }
            avatarPreviewUrl = URL.createObjectURL(file);

            let previewImage = avatarPreview.querySelector(".profile-avatar");
            if (!previewImage || previewImage.tagName !== "IMG") {
                const previousAvatar = previewImage;
                previewImage = document.createElement("img");
                previewImage.className = "profile-avatar profile-avatar-image";
                previewImage.alt = "";
                previewImage.setAttribute("aria-hidden", "true");
                if (previousAvatar) {
                    previousAvatar.replaceWith(previewImage);
                } else {
                    avatarPreview.prepend(previewImage);
                }
            }
            previewImage.src = avatarPreviewUrl;
        });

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
