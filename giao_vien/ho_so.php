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

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$do_dai = static function (string $value): int {
    return function_exists("mb_strlen") ? mb_strlen($value, "UTF-8") : strlen($value);
};
$dinh_dang_ngay = static function ($value): string {
    if (!$value) {
        return "—";
    }
    $ts = strtotime((string) $value);
    return $ts === false ? "—" : date("d/m/Y", $ts);
};

// Khởi tạo CSRF token
if (
    !isset($_SESSION["csrf_ho_so_gv"])
    || !is_string($_SESSION["csrf_ho_so_gv"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_ho_so_gv"]) !== 1
) {
    $_SESSION["csrf_ho_so_gv"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_ho_so_gv"];
$id_giao_vien = (int) $_SESSION["user_id"];

// Đọc thông báo từ redirect
$thong_bao = $_SESSION["thong_bao_ho_so_gv"] ?? null;
unset($_SESSION["thong_bao_ho_so_gv"]);
$loai_thong_bao = is_array($thong_bao) && ($thong_bao["type"] ?? "") === "success"
    ? "success"
    : "danger";
$noi_dung_thong_bao = is_array($thong_bao) ? (string) ($thong_bao["message"] ?? "") : "";

// Giữ lại giá trị form khi có lỗi
$ho_ten_nhap = null;
$email_nhap = null;
$duong_dan_tep_avatar_moi = null;

// ──────────────────────────────────────────
// Xử lý POST
// ──────────────────────────────────────────
if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        http_response_code(403);
        exit("Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.");
    }

    try {
        // ── Cập nhật họ tên và email ──────────────────
        if ($hanh_dong === "cap_nhat_ho_so") {
            $ho_ten_nhap = isset($_POST["ho_ten"]) && is_string($_POST["ho_ten"])
                ? trim($_POST["ho_ten"])
                : "";
            $email_nhap = isset($_POST["email"]) && is_string($_POST["email"])
                ? trim($_POST["email"])
                : "";

            if ($ho_ten_nhap === "" || $email_nhap === "") {
                $noi_dung_thong_bao = "Vui lòng nhập họ tên và email.";
            } elseif ($do_dai($ho_ten_nhap) > 100) {
                $noi_dung_thong_bao = "Họ tên không được vượt quá 100 ký tự.";
            } elseif (
                $do_dai($email_nhap) > 100
                || filter_var($email_nhap, FILTER_VALIDATE_EMAIL) === false
            ) {
                $noi_dung_thong_bao = "Vui lòng nhập địa chỉ email hợp lệ, tối đa 100 ký tự.";
            } else {
                $conn->beginTransaction();
                // Kiểm tra email trùng
                $stmt = $conn->prepare(
                    "SELECT id
                     FROM nguoi_dung
                     WHERE email = :email
                       AND id <> :giao_vien_id
                     LIMIT 1"
                );
                $stmt->execute([
                    "email"       => $email_nhap,
                    "giao_vien_id" => $id_giao_vien
                ]);
                if ($stmt->fetchColumn()) {
                    $conn->rollBack();
                    $noi_dung_thong_bao = "Email này đã được sử dụng bởi một tài khoản khác.";
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE nguoi_dung
                         SET ho_ten = :ho_ten,
                             email  = :email
                         WHERE id       = :giao_vien_id
                           AND vai_tro  = 'giaovien'"
                    );
                    $stmt->execute([
                        "ho_ten"       => $ho_ten_nhap,
                        "email"        => $email_nhap,
                        "giao_vien_id" => $id_giao_vien
                    ]);
                    if ($stmt->rowCount() > 1) {
                        throw new RuntimeException("Unexpected number of teacher profiles updated.");
                    }
                    $conn->commit();
                    // Cập nhật tên trong session
                    $_SESSION["ho_ten"] = $ho_ten_nhap;
                    $_SESSION["thong_bao_ho_so_gv"] = [
                        "type"    => "success",
                        "message" => "Thông tin hồ sơ đã được cập nhật."
                    ];
                    header("Location: ho_so.php");
                    exit;
                }
            }

        // ── Cập nhật ảnh đại diện ─────────────────────
        } elseif ($hanh_dong === "cap_nhat_anh_dai_dien") {
            $tep_tai_len = $_FILES["anh_dai_dien"] ?? null;

            if (
                !is_array($tep_tai_len)
                || !isset($tep_tai_len["error"], $tep_tai_len["tmp_name"])
                || !is_int($tep_tai_len["error"])
            ) {
                $noi_dung_thong_bao = "Vui lòng chọn ảnh đại diện cần tải lên.";
            } elseif ($tep_tai_len["error"] !== UPLOAD_ERR_OK) {
                $noi_dung_thong_bao = match ($tep_tai_len["error"]) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ảnh vượt quá dung lượng cho phép 2MB.",
                    UPLOAD_ERR_NO_FILE                        => "Vui lòng chọn ảnh đại diện cần tải lên.",
                    default                                   => "Không thể nhận tệp ảnh. Vui lòng thử lại."
                };
            } elseif (
                !is_string($tep_tai_len["tmp_name"])
                || !is_uploaded_file($tep_tai_len["tmp_name"])
                || !is_file($tep_tai_len["tmp_name"])
            ) {
                $noi_dung_thong_bao = "Tệp tải lên không hợp lệ.";
            } else {
                $dung_luong = @filesize($tep_tai_len["tmp_name"]);
                if (!is_int($dung_luong) || $dung_luong < 1 || $dung_luong > 2 * 1024 * 1024) {
                    $noi_dung_thong_bao = "Ảnh phải có dung lượng tối đa 2MB.";
                } else {
                    $finfo     = new finfo(FILEINFO_MIME_TYPE);
                    $mime      = $finfo->file($tep_tai_len["tmp_name"]);
                    $thong_tin = @getimagesize($tep_tai_len["tmp_name"]);
                    $dinh_dang = [
                        "image/jpeg" => ["jpg",  IMAGETYPE_JPEG],
                        "image/png"  => ["png",  IMAGETYPE_PNG],
                        "image/webp" => ["webp", IMAGETYPE_WEBP]
                    ];

                    if (
                        !is_string($mime)
                        || !isset($dinh_dang[$mime])
                        || !is_array($thong_tin)
                        || ($thong_tin[2] ?? null) !== $dinh_dang[$mime][1]
                        || ($thong_tin[0] ?? 0) < 1
                        || ($thong_tin[1] ?? 0) < 1
                    ) {
                        $noi_dung_thong_bao = "Tệp tải lên không phải ảnh JPG, PNG hoặc WebP hợp lệ.";
                    } else {
                        $thu_muc          = __DIR__ . "/uploads/avatars";
                        $duoi_tep         = $dinh_dang[$mime][0];
                        $ten_tep_moi      = bin2hex(random_bytes(16)) . "." . $duoi_tep;
                        $duong_dan_tep_avatar_moi = $thu_muc . DIRECTORY_SEPARATOR . $ten_tep_moi;
                        $gia_tri_anh_moi  = "uploads/avatars/" . $ten_tep_moi;

                        if (!move_uploaded_file($tep_tai_len["tmp_name"], $duong_dan_tep_avatar_moi)) {
                            throw new RuntimeException("Unable to move uploaded teacher avatar.");
                        }

                        $conn->beginTransaction();
                        $stmt = $conn->prepare(
                            "SELECT anh_dai_dien
                             FROM nguoi_dung
                             WHERE id      = :giao_vien_id
                               AND vai_tro = 'giaovien'
                             FOR UPDATE"
                        );
                        $stmt->execute(["giao_vien_id" => $id_giao_vien]);
                        $anh_cu = $stmt->fetchColumn();
                        if ($anh_cu === false) {
                            throw new RuntimeException("Teacher account no longer exists.");
                        }

                        $stmt = $conn->prepare(
                            "UPDATE nguoi_dung
                             SET anh_dai_dien = :anh_dai_dien
                             WHERE id      = :giao_vien_id
                               AND vai_tro = 'giaovien'"
                        );
                        $stmt->execute([
                            "anh_dai_dien" => $gia_tri_anh_moi,
                            "giao_vien_id" => $id_giao_vien
                        ]);
                        if ($stmt->rowCount() !== 1) {
                            throw new RuntimeException("Teacher avatar was not updated.");
                        }
                        $conn->commit();
                        $duong_dan_tep_avatar_moi = null;

                        // Xóa ảnh cũ
                        if (
                            is_string($anh_cu)
                            && preg_match(
                                '#\Auploads/avatars/([a-f0-9]{32}\.(?:jpg|png|webp))\z#',
                                $anh_cu,
                                $matches
                            ) === 1
                        ) {
                            $anh_cu_path = $thu_muc . DIRECTORY_SEPARATOR . $matches[1];
                            if (is_file($anh_cu_path) && !@unlink($anh_cu_path)) {
                                error_log("Unable to remove replaced teacher avatar file.");
                            }
                        }

                        $_SESSION["thong_bao_ho_so_gv"] = [
                            "type"    => "success",
                            "message" => "Ảnh đại diện đã được cập nhật."
                        ];
                        header("Location: ho_so.php");
                        exit;
                    }
                }
            }

        // ── Đổi mật khẩu ──────────────────────────────
        } elseif ($hanh_dong === "doi_mat_khau") {
            $mat_khau_hien_tai  = isset($_POST["mat_khau_hien_tai"])  && is_string($_POST["mat_khau_hien_tai"])  ? $_POST["mat_khau_hien_tai"]  : "";
            $mat_khau_moi       = isset($_POST["mat_khau_moi"])       && is_string($_POST["mat_khau_moi"])       ? $_POST["mat_khau_moi"]       : "";
            $xac_nhan_mat_khau  = isset($_POST["xac_nhan_mat_khau"])  && is_string($_POST["xac_nhan_mat_khau"])  ? $_POST["xac_nhan_mat_khau"]  : "";

            if ($mat_khau_hien_tai === "" || $mat_khau_moi === "" || $xac_nhan_mat_khau === "") {
                $noi_dung_thong_bao = "Vui lòng nhập đầy đủ các trường đổi mật khẩu.";
            } elseif (
                strlen($mat_khau_moi) < 8
                || strlen($mat_khau_moi) > 72
                || preg_match("/[A-Z]/", $mat_khau_moi) !== 1
                || preg_match("/[a-z]/", $mat_khau_moi) !== 1
                || preg_match("/[0-9]/", $mat_khau_moi) !== 1
            ) {
                $noi_dung_thong_bao = "Mật khẩu mới cần dài từ 8 đến 72 ký tự và có chữ hoa, chữ thường cùng chữ số.";
            } elseif ($mat_khau_moi !== $xac_nhan_mat_khau) {
                $noi_dung_thong_bao = "Mật khẩu mới và xác nhận mật khẩu không khớp.";
            } elseif ($mat_khau_hien_tai === $mat_khau_moi) {
                $noi_dung_thong_bao = "Mật khẩu mới phải khác mật khẩu hiện tại.";
            } else {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT mat_khau
                     FROM nguoi_dung
                     WHERE id      = :giao_vien_id
                       AND vai_tro = 'giaovien'
                     FOR UPDATE"
                );
                $stmt->execute(["giao_vien_id" => $id_giao_vien]);
                $hash_hien_tai = $stmt->fetchColumn();

                if (
                    !is_string($hash_hien_tai)
                    || !password_verify($mat_khau_hien_tai, $hash_hien_tai)
                ) {
                    $conn->rollBack();
                    $noi_dung_thong_bao = "Mật khẩu hiện tại không chính xác.";
                } else {
                    $hash_moi = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
                    if (!is_string($hash_moi)) {
                        throw new RuntimeException("Password hashing failed.");
                    }
                    $stmt = $conn->prepare(
                        "UPDATE nguoi_dung
                         SET mat_khau = :mat_khau
                         WHERE id      = :giao_vien_id
                           AND vai_tro = 'giaovien'"
                    );
                    $stmt->execute([
                        "mat_khau"     => $hash_moi,
                        "giao_vien_id" => $id_giao_vien
                    ]);
                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException("Teacher password was not updated.");
                    }
                    $conn->commit();
                    session_regenerate_id(true);
                    $_SESSION["thong_bao_ho_so_gv"] = [
                        "type"    => "success",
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
            error_log("Unable to remove uncommitted teacher avatar file.");
        }
        error_log("Teacher profile update failed: " . $e->getMessage());
        http_response_code(500);
        exit("Không thể cập nhật hồ sơ lúc này. Vui lòng thử lại.");
    }
}

// ──────────────────────────────────────────
// Tải dữ liệu giáo viên
// ──────────────────────────────────────────
try {
    $stmt = $conn->prepare(
        "SELECT u.id, u.ho_ten, u.ten_dang_nhap, u.email, u.anh_dai_dien,
                u.vai_tro, u.trang_thai_duyet, u.ngay_tao
         FROM nguoi_dung AS u
         WHERE u.id      = :giao_vien_id
           AND u.vai_tro = 'giaovien'
         LIMIT 1"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $giao_vien = $stmt->fetch();

    if (!$giao_vien) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    // Môn học được phân công
    $stmt = $conn->prepare(
        "SELECT DISTINCT m.id, m.ten_mon
         FROM giao_vien_mon_hoc AS gm
         INNER JOIN mon_hoc AS m ON m.id = gm.mon_hoc_id
         WHERE gm.giao_vien_id = :giao_vien_id
         ORDER BY m.ten_mon"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $cac_mon_hoc = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log("Teacher profile load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải hồ sơ cá nhân lúc này.");
}

// Điền lại giá trị form nếu có lỗi POST
if ($ho_ten_nhap === null) {
    $ho_ten_nhap = (string) $giao_vien["ho_ten"];
}
if ($email_nhap === null) {
    $email_nhap = (string) ($giao_vien["email"] ?? "");
}

$ho_ten       = (string) $giao_vien["ho_ten"];
$ten_viet_tat = function_exists("mb_substr")
    ? mb_substr($ho_ten, 0, 1, "UTF-8")
    : substr($ho_ten, 0, 1);

$trang_thai_hien_thi = [
    "da_duyet"  => "Đã phê duyệt",
    "cho_duyet" => "Chờ duyệt",
    "tu_choi"   => "Từ chối"
][$giao_vien["trang_thai_duyet"]] ?? "Không xác định";
$la_da_duyet = $giao_vien["trang_thai_duyet"] === "da_duyet";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Xem và cập nhật hồ sơ cá nhân giáo viên.">
    <title>Hồ sơ cá nhân | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        /* ── Layout ──────────────────────────────────── */
        body { min-height: 100vh; background: #f4f7fc; }
        .teacher-layout { min-height: 100vh; }

        /* ── Sidebar ─────────────────────────────────── */
        .teacher-sidebar {
            position: fixed; z-index: 20; inset: 0 auto 0 0; display: flex;
            width: 264px; flex-direction: column; padding: 23px 16px 18px;
            border-right: 1px solid #e8eef7; background: #fff;
        }
        .teacher-brand { display: flex; min-height: 54px; align-items: center; gap: 10px; margin: 0 9px 32px; color: var(--navy); }
        .teacher-brand .brand-mark { width: 48px; height: 48px; }
        .teacher-brand .brand-copy strong { font-size: 10px; }
        .teacher-brand .brand-copy small { color: var(--muted); font-size: 8px; }
        .sidebar-caption { margin: 0 12px 10px; color: #91a0b8; font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .teacher-nav { display: grid; gap: 5px; }
        .teacher-nav-link { display: flex; min-height: 43px; align-items: center; gap: 12px; padding: 0 12px; border-radius: 9px; color: #596b87; font-size: 12px; font-weight: 600; transition: background .15s ease, color .15s ease; }
        .teacher-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .teacher-nav-link:hover, .teacher-nav-link.active { background: #edf5ff; color: #0878f9; }
        .teacher-nav-link.active i { color: #0878f9; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .teacher-nav-link.logout, .teacher-nav-link.logout i { color: #d04d58; }

        /* ── Topbar ──────────────────────────────────── */
        .teacher-content { min-height: 100vh; margin-left: 264px; }
        .dashboard-topbar {
            position: sticky; z-index: 10; top: 0; display: flex; min-height: 76px;
            align-items: center; justify-content: space-between;
            padding: 12px clamp(20px, 4vw, 54px);
            border-bottom: 1px solid #e9eef6;
            background: rgba(255, 255, 255, .96); backdrop-filter: blur(12px);
        }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .teacher-profile { display: flex; align-items: center; gap: 10px; }
        .profile-avatar {
            display: grid; width: 39px; height: 39px; flex: 0 0 auto; place-items: center;
            border: 2px solid #fff; border-radius: 50%; background: #e8f2ff;
            color: #0878f9; font-size: 15px; font-weight: 700; overflow: hidden;
        }
        .profile-avatar-image { width: 39px; height: 39px; object-fit: cover; display: block; }
        .profile-name { display: block; color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { display: block; margin-top: 2px; color: #8391a7; font-size: 10px; }

        /* ── Main content ────────────────────────────── */
        .dashboard-main {
            width: min(100%, 1440px); margin: 0 auto;
            padding: 28px clamp(20px, 3.4vw, 48px) 48px;
        }
        .page-intro { margin-bottom: 20px; }
        .page-eyebrow {
            display: inline-flex; align-items: center; gap: 7px; margin-bottom: 7px;
            color: #0878f9; font-size: 10px; font-weight: 800; letter-spacing: .11em; text-transform: uppercase;
        }
        .page-heading { margin: 0; color: #17365f; font-size: clamp(21px, 2.2vw, 27px); font-weight: 800; letter-spacing: -.035em; }
        .page-description { margin: 6px 0 0; color: #71829a; font-size: 12px; }
        .alert { margin-bottom: 18px; border-radius: 11px; font-size: 12px; }

        /* ── Hero ────────────────────────────────────── */
        .profile-hero {
            position: relative; display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            align-items: center; gap: clamp(20px, 3vw, 34px);
            overflow: hidden; margin-bottom: 20px;
            padding: clamp(22px, 3vw, 32px);
            border: 1px solid #dce9f8; border-radius: 19px;
            background: linear-gradient(115deg, #fff 10%, #f6faff 66%, #eaf4ff 100%);
            box-shadow: 0 10px 30px rgba(34, 82, 145, .065);
        }
        .profile-hero::after {
            position: absolute; top: -96px; right: -65px;
            width: 250px; height: 250px;
            border: 1px solid rgba(8, 120, 249, .08); border-radius: 50%;
            box-shadow: 0 0 0 26px rgba(8, 120, 249, .025), 0 0 0 54px rgba(8, 120, 249, .02);
            content: ""; pointer-events: none;
        }

        /* Avatar editor */
        .avatar-editor { position: relative; z-index: 1; display: grid; justify-items: center; gap: 13px; margin: 0; }
        .avatar-stage { position: relative; width: 132px; height: 132px; }
        .avatar-stage .profile-avatar {
            width: 132px; height: 132px;
            border: 5px solid #fff; background: #e5f1ff;
            box-shadow: 0 0 0 1px #d9e7f7, 0 8px 20px rgba(35, 77, 129, .14);
            font-size: 43px;
        }
        .avatar-stage .profile-avatar-image { width: 132px; height: 132px; }
        .avatar-camera {
            position: absolute; right: 1px; bottom: 4px;
            display: grid; width: 39px; height: 39px; place-items: center;
            border: 3px solid #fff; border-radius: 50%;
            background: #0878f9; color: #fff; cursor: pointer; font-size: 15px;
            box-shadow: 0 4px 10px rgba(8, 81, 177, .22);
            transition: transform .15s ease, background .15s ease;
        }
        .avatar-camera:hover { transform: translateY(-2px); background: #0668dc; }
        .avatar-file-input {
            position: absolute; width: 1px; height: 1px; overflow: hidden;
            clip: rect(0, 0, 0, 0); white-space: nowrap; clip-path: inset(50%);
        }
        .avatar-file-input:focus-visible + .avatar-camera { outline: 3px solid rgba(8, 120, 249, .3); outline-offset: 3px; }
        .avatar-editor .btn { min-width: 144px; }
        .avatar-note { margin-top: -4px; color: #8797ad; font-size: 10px; text-align: center; }

        /* Hero copy */
        .profile-hero-copy { position: relative; z-index: 1; min-width: 0; }
        .profile-hero-copy .eyebrow { margin: 0 0 5px; color: #6681a2; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .profile-hero-copy h2 { margin: 0; color: #17365f; font-size: clamp(22px, 2.6vw, 31px); font-weight: 800; letter-spacing: -.035em; overflow-wrap: anywhere; }
        .profile-subline { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; color: #536983; font-size: 12px; font-weight: 600; }
        .profile-subline span { display: inline-flex; align-items: center; gap: 6px; }
        .profile-subline span + span { padding-left: 10px; border-left: 1px solid #d9e4f2; }
        .profile-badges { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 17px; }
        .profile-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid #dbe8f7; border-radius: 999px; background: rgba(255,255,255,.8); color: #42607f; font-size: 10px; font-weight: 700; }
        .profile-badge.is-approved { border-color: #ccebdc; background: #effaf4; color: #19734b; }
        .profile-badge i { font-size: 12px; }

        /* ── Info + Form grid ────────────────────────── */
        .profile-section-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
        .profile-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 18px; align-items: stretch; }

        .info-card, .form-card {
            min-width: 0; padding: 22px;
            border: 1px solid #e5ecf5; border-radius: 15px; background: #fff;
            box-shadow: 0 6px 20px rgba(28, 59, 102, .045);
        }

        /* Card heading */
        .card-heading { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 19px; }
        .card-heading-icon { display: grid; width: 38px; height: 38px; flex: 0 0 38px; place-items: center; border-radius: 11px; background: #edf5ff; color: #0878f9; font-size: 17px; }
        .card-heading h3 { margin: 1px 0 4px; color: #203c61; font-size: 14px; font-weight: 800; }
        .card-heading p { margin: 0; color: #8391a7; font-size: 10px; line-height: 1.55; }

        /* Info list */
        .info-list { display: grid; gap: 0; }
        .info-item { display: grid; grid-template-columns: 30px minmax(0, 1fr); align-items: center; gap: 10px; min-height: 58px; padding: 9px 0; border-top: 1px solid #eff3f8; }
        .info-item:first-child { border-top: 0; }
        .info-item-icon { display: grid; width: 30px; height: 30px; place-items: center; border-radius: 9px; background: #f4f8fd; color: #6484aa; font-size: 14px; }
        .info-item-label { display: block; margin-bottom: 3px; color: #8998ad; font-size: 10px; }
        .info-item-value { display: block; color: #263f60; font-size: 12px; font-weight: 700; overflow-wrap: anywhere; }

        /* Subject badges in info card */
        .subject-list { display: flex; flex-wrap: wrap; gap: 7px; padding-top: 6px; }
        .subject-badge { display: inline-flex; align-items: center; gap: 5px; padding: 6px 10px; border: 1px solid #dceaff; border-radius: 999px; background: #f3f8ff; color: #2665ae; font-size: 10px; font-weight: 600; }
        .no-subject { color: #8a98ad; font-size: 11px; }

        /* Form card */
        .form-card { display: flex; flex-direction: column; }
        .form-card form { display: flex; flex: 1; flex-direction: column; }
        .form-label { margin-bottom: 6px; color: #526783; font-size: 10px; font-weight: 700; }
        .form-control { min-height: 43px; border-color: #dfe8f3; border-radius: 9px; color: #243d5e; font-size: 12px; box-shadow: none; }
        .form-control:focus { border-color: #77b2fb; box-shadow: 0 0 0 3px rgba(8, 120, 249, .11); }
        .form-text { color: #8391a7; font-size: 10px; }
        .form-actions { display: flex; justify-content: flex-end; margin-top: auto; padding-top: 18px; }
        .profile-action {
            display: inline-flex; min-height: 40px; align-items: center; justify-content: center;
            gap: 7px; padding: 0 17px; border: 1px solid #0878f9; border-radius: 9px;
            background: #0878f9; color: #fff; font-size: 11px; font-weight: 700;
            box-shadow: 0 5px 12px rgba(8, 120, 249, .16);
            transition: background .15s ease, transform .15s ease, box-shadow .15s ease;
        }
        .profile-action:hover { transform: translateY(-1px); border-color: #0669df; background: #0669df; color: #fff; box-shadow: 0 7px 15px rgba(8, 120, 249, .2); }
        .profile-action:focus-visible { outline: 3px solid rgba(8, 120, 249, .25); outline-offset: 2px; }
        .password-grid { row-gap: 14px; }

        /* ── Mobile menu ──────────────────────────────── */
        .mobile-menu-button, .sidebar-backdrop { display: none; }

        /* ── Responsive ──────────────────────────────── */
        @media (max-width: 991.98px) {
            .profile-section-grid, .profile-form-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 767.98px) {
            .teacher-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .teacher-sidebar.is-open { transform: translateX(0); }
            .sidebar-backdrop.is-open { position: fixed; z-index: 15; inset: 0; display: block; border: 0; background: rgba(16, 40, 88, .42); }
            .teacher-content { margin-left: 0; }
            .dashboard-topbar { min-height: 68px; padding: 10px 18px; }
            .topbar-heading { display: flex; align-items: center; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle { display: none; }
            .mobile-menu-button {
                display: inline-grid; width: 36px; height: 36px; flex: 0 0 36px;
                place-items: center; margin-right: 11px; border: 1px solid #e5edf8;
                border-radius: 9px; background: #fff; color: #31567f; font-size: 18px;
            }
            .profile-copy { display: none; }
            .dashboard-main { padding: 22px 16px 32px; }
        }
        @media (max-width: 575.98px) {
            .profile-hero { grid-template-columns: 1fr; justify-items: center; gap: 18px; padding: 23px 18px; text-align: center; }
            .profile-hero-copy { width: 100%; }
            .profile-subline, .profile-badges { justify-content: center; }
            .info-card, .form-card { padding: 18px; }
            .profile-action { width: 100%; }
        }
    </style>
</head>
<body>
<div class="teacher-layout">

    <!-- ── Sidebar ──────────────────────────────────── -->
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
            <a class="teacher-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
            <a class="teacher-nav-link" href="lop_giang_day.php"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i><span>Lớp giảng dạy</span></a>
            <a class="teacher-nav-link" href="quan_ly_cau_hoi.php"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
            <a class="teacher-nav-link" href="quan_ly_de_thi.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
            <a class="teacher-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span></a>
            <a class="teacher-nav-link" href="ket_qua_thi.php"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
            <a class="teacher-nav-link" href="danh_sach_giao_vien.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách giáo viên</span></a>
            <a class="teacher-nav-link active" href="ho_so.php" aria-current="page"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
        </nav>

        <div class="sidebar-bottom">
            <a class="teacher-nav-link logout" href="../dang_xuat.php">
                <i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span>
            </a>
        </div>
    </aside>

    <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

    <!-- ── Main ─────────────────────────────────────── -->
    <div class="teacher-content">
        <header class="dashboard-topbar">
            <div class="topbar-heading">
                <button class="mobile-menu-button" id="menuToggle" type="button"
                        aria-label="Mở menu" aria-controls="teacherSidebar" aria-expanded="false">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <div>
                    <h1 class="topbar-title">Hồ sơ cá nhân</h1>
                    <p class="topbar-subtitle">Xem và cập nhật thông tin tài khoản giáo viên</p>
                </div>
            </div>
            <div class="teacher-profile">
                <!-- Avatar topbar (link tới trang hồ sơ) -->
                <a href="ho_so.php" aria-label="Xem hồ sơ cá nhân" style="text-decoration:none;">
                    <?= hien_thi_avatar_giao_vien(
                        $giao_vien["anh_dai_dien"] ?? null,
                        $ho_ten
                    ) ?>
                </a>
                <span class="profile-copy">
                    <span class="profile-name"><?= $escape($ho_ten) ?></span>
                    <span class="profile-role">Giáo viên</span>
                </span>
            </div>
        </header>

        <main class="dashboard-main">

            <!-- Thông báo -->
            <?php if ($noi_dung_thong_bao !== ""): ?>
                <div class="alert alert-<?= $loai_thong_bao ?> d-flex align-items-start gap-2 py-2 small"
                     role="<?= $loai_thong_bao === "success" ? "status" : "alert" ?>">
                    <i class="bi bi-<?= $loai_thong_bao === "success" ? "check-circle-fill" : "exclamation-circle-fill" ?> mt-1" aria-hidden="true"></i>
                    <span><?= $escape($noi_dung_thong_bao) ?></span>
                </div>
            <?php endif; ?>

            <!-- ── Hero: avatar + tên ────────────────── -->
            <section class="profile-hero" aria-label="Thông tin tổng quan giáo viên">
                <!-- Avatar + nút upload -->
                <figure class="avatar-editor">
                    <div class="avatar-stage">
                        <?= hien_thi_avatar_giao_vien(
                            $giao_vien["anh_dai_dien"] ?? null,
                            $ho_ten
                        ) ?>
                        <form method="POST" action="ho_so.php" enctype="multipart/form-data"
                              id="formAvatar" style="display:contents;">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                            <input type="hidden" name="hanh_dong" value="cap_nhat_anh_dai_dien">
                            <input class="avatar-file-input"
                                   id="anhDaiDienInput"
                                   type="file"
                                   name="anh_dai_dien"
                                   accept="image/jpeg,image/png,image/webp"
                                   aria-label="Chọn ảnh đại diện">
                            <label class="avatar-camera" for="anhDaiDienInput" title="Đổi ảnh đại diện" aria-label="Đổi ảnh đại diện">
                                <i class="bi bi-camera-fill" aria-hidden="true"></i>
                            </label>
                        </form>
                    </div>
                    <button type="submit" form="formAvatar"
                            class="btn btn-primary btn-sm profile-action"
                            id="btnSaveAvatar" style="display:none;" aria-live="polite">
                        <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Lưu ảnh
                    </button>
                    <p class="avatar-note">JPG · PNG · WebP · tối đa 2MB</p>
                </figure>

                <!-- Copy -->
                <div class="profile-hero-copy">
                    <p class="eyebrow">Hồ sơ giáo viên</p>
                    <h2><?= $escape($ho_ten) ?></h2>
                    <div class="profile-subline">
                        <span><i class="bi bi-at" aria-hidden="true"></i><?= $escape($giao_vien["ten_dang_nhap"]) ?></span>
                        <?php if (!empty($giao_vien["email"])): ?>
                            <span><i class="bi bi-envelope" aria-hidden="true"></i><?= $escape($giao_vien["email"]) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="profile-badges">
                        <span class="profile-badge <?= $la_da_duyet ? "is-approved" : "" ?>">
                            <i class="bi bi-<?= $la_da_duyet ? "check-circle-fill" : "clock" ?>" aria-hidden="true"></i>
                            <?= $escape($trang_thai_hien_thi) ?>
                        </span>
                        <span class="profile-badge">
                            <i class="bi bi-person-badge" aria-hidden="true"></i>Giáo viên
                        </span>
                        <?php if (!empty($giao_vien["ngay_tao"])): ?>
                            <span class="profile-badge">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                Tham gia <?= $escape($dinh_dang_ngay($giao_vien["ngay_tao"])) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- ── Thông tin + Môn học ───────────────── -->
            <section class="profile-section-grid" aria-label="Thông tin tài khoản">

                <!-- Thông tin tài khoản -->
                <article class="info-card">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></span>
                        <div>
                            <h3>Thông tin tài khoản</h3>
                            <p>Dữ liệu được lấy trực tiếp từ cơ sở dữ liệu.</p>
                        </div>
                    </div>
                    <ul class="info-list" role="list">
                        <li class="info-item">
                            <span class="info-item-icon"><i class="bi bi-person-fill" aria-hidden="true"></i></span>
                            <div>
                                <span class="info-item-label">Họ và tên</span>
                                <span class="info-item-value"><?= $escape($giao_vien["ho_ten"]) ?></span>
                            </div>
                        </li>
                        <li class="info-item">
                            <span class="info-item-icon"><i class="bi bi-at" aria-hidden="true"></i></span>
                            <div>
                                <span class="info-item-label">Tên đăng nhập</span>
                                <span class="info-item-value"><?= $escape($giao_vien["ten_dang_nhap"]) ?></span>
                            </div>
                        </li>
                        <li class="info-item">
                            <span class="info-item-icon"><i class="bi bi-envelope-fill" aria-hidden="true"></i></span>
                            <div>
                                <span class="info-item-label">Email</span>
                                <span class="info-item-value">
                                    <?= !empty($giao_vien["email"]) ? $escape($giao_vien["email"]) : "<em style='color:#aab4c4;font-weight:400;'>Chưa cập nhật</em>" ?>
                                </span>
                            </div>
                        </li>
                        <li class="info-item">
                            <span class="info-item-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
                            <div>
                                <span class="info-item-label">Trạng thái tài khoản</span>
                                <span class="info-item-value"><?= $escape($trang_thai_hien_thi) ?></span>
                            </div>
                        </li>
                        <?php if (!empty($giao_vien["ngay_tao"])): ?>
                            <li class="info-item">
                                <span class="info-item-icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span>
                                <div>
                                    <span class="info-item-label">Ngày tạo tài khoản</span>
                                    <span class="info-item-value"><?= $escape($dinh_dang_ngay($giao_vien["ngay_tao"])) ?></span>
                                </div>
                            </li>
                        <?php endif; ?>
                    </ul>
                </article>

                <!-- Môn học được phân công -->
                <article class="info-card">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-book-half" aria-hidden="true"></i></span>
                        <div>
                            <h3>Môn học được phân công</h3>
                            <p>Chỉ Admin mới có thể thay đổi phân công môn học.</p>
                        </div>
                    </div>
                    <?php if (count($cac_mon_hoc) > 0): ?>
                        <div class="subject-list">
                            <?php foreach ($cac_mon_hoc as $mon_hoc): ?>
                                <span class="subject-badge">
                                    <i class="bi bi-bookmark-fill" aria-hidden="true"></i>
                                    <?= $escape($mon_hoc["ten_mon"]) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="no-subject">Tài khoản hiện chưa được phân công môn học nào. Vui lòng liên hệ Admin.</p>
                    <?php endif; ?>
                </article>
            </section>

            <!-- ── Form chỉnh sửa ────────────────────── -->
            <section class="profile-form-grid" aria-label="Chỉnh sửa hồ sơ">

                <!-- Cập nhật họ tên & email -->
                <article class="form-card">
                    <div class="card-heading">
                        <span class="card-heading-icon"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
                        <div>
                            <h3>Cập nhật thông tin</h3>
                            <p>Chỉnh sửa họ tên và địa chỉ email của bạn.</p>
                        </div>
                    </div>
                    <form method="POST" action="ho_so.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="cap_nhat_ho_so">

                        <div class="mb-3">
                            <label class="form-label" for="hoTen">Họ và tên <span class="text-danger">*</span></label>
                            <input class="form-control"
                                   id="hoTen"
                                   type="text"
                                   name="ho_ten"
                                   maxlength="100"
                                   value="<?= $escape($ho_ten_nhap) ?>"
                                   autocomplete="name"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="email">Email <span class="text-danger">*</span></label>
                            <input class="form-control"
                                   id="email"
                                   type="email"
                                   name="email"
                                   maxlength="100"
                                   value="<?= $escape($email_nhap) ?>"
                                   autocomplete="email"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Tên đăng nhập</label>
                            <input class="form-control"
                                   type="text"
                                   value="<?= $escape($giao_vien["ten_dang_nhap"]) ?>"
                                   disabled
                                   aria-label="Tên đăng nhập (không thể thay đổi)">
                            <div class="form-text">Tên đăng nhập không thể thay đổi.</div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="profile-action">
                                <i class="bi bi-check-lg" aria-hidden="true"></i>Lưu thay đổi
                            </button>
                        </div>
                    </form>
                </article>

                <!-- Đổi mật khẩu -->
                <article class="form-card">
                    <div class="card-heading">
                        <span class="card-heading-icon" style="background:#fff3ef;color:#d95e2b;"><i class="bi bi-lock-fill" aria-hidden="true"></i></span>
                        <div>
                            <h3>Đổi mật khẩu</h3>
                            <p>Sử dụng mật khẩu mạnh gồm chữ hoa, chữ thường và chữ số.</p>
                        </div>
                    </div>
                    <form method="POST" action="ho_so.php" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                        <input type="hidden" name="hanh_dong" value="doi_mat_khau">

                        <div class="row password-grid g-0">
                            <div class="col-12 mb-3">
                                <label class="form-label" for="matKhauHienTai">Mật khẩu hiện tại <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input class="form-control border-end-0"
                                           id="matKhauHienTai"
                                           type="password"
                                           name="mat_khau_hien_tai"
                                           autocomplete="current-password"
                                           required>
                                    <button class="btn btn-outline-secondary border-start-0 toggle-pw"
                                            type="button"
                                            data-target="matKhauHienTai"
                                            aria-label="Hiện mật khẩu hiện tại">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-12 mb-3">
                                <label class="form-label" for="matKhauMoi">Mật khẩu mới <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input class="form-control border-end-0"
                                           id="matKhauMoi"
                                           type="password"
                                           name="mat_khau_moi"
                                           autocomplete="new-password"
                                           required>
                                    <button class="btn btn-outline-secondary border-start-0 toggle-pw"
                                            type="button"
                                            data-target="matKhauMoi"
                                            aria-label="Hiện mật khẩu mới">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="form-text">Tối thiểu 8 ký tự, gồm chữ hoa, chữ thường và chữ số.</div>
                            </div>

                            <div class="col-12 mb-3">
                                <label class="form-label" for="xacNhanMatKhau">Xác nhận mật khẩu mới <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input class="form-control border-end-0"
                                           id="xacNhanMatKhau"
                                           type="password"
                                           name="xac_nhan_mat_khau"
                                           autocomplete="new-password"
                                           required>
                                    <button class="btn btn-outline-secondary border-start-0 toggle-pw"
                                            type="button"
                                            data-target="xacNhanMatKhau"
                                            aria-label="Hiện xác nhận mật khẩu">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="profile-action" style="background:#d95e2b;border-color:#d95e2b;">
                                <i class="bi bi-shield-lock" aria-hidden="true"></i>Đổi mật khẩu
                            </button>
                        </div>
                    </form>
                </article>
            </section>

        </main>
    </div><!-- /.teacher-content -->
</div><!-- /.teacher-layout -->

<script>
(() => {
    // ── Sidebar toggle ───────────────────────────────
    const sidebar  = document.getElementById("teacherSidebar");
    const backdrop = document.getElementById("sidebarBackdrop");
    const toggle   = document.getElementById("menuToggle");

    const setMenuOpen = (open) => {
        sidebar.classList.toggle("is-open", open);
        backdrop.classList.toggle("is-open", open);
        toggle.setAttribute("aria-expanded", String(open));
    };
    toggle.addEventListener("click", () => setMenuOpen(!sidebar.classList.contains("is-open")));
    backdrop.addEventListener("click", () => setMenuOpen(false));
    sidebar.querySelectorAll("a:not([aria-disabled='true'])").forEach((a) => {
        a.addEventListener("click", () => setMenuOpen(false));
    });

    // ── Hiện / ẩn mật khẩu ──────────────────────────
    document.querySelectorAll(".toggle-pw").forEach((btn) => {
        btn.addEventListener("click", () => {
            const target = document.getElementById(btn.dataset.target);
            if (!target) return;
            const show = target.type === "password";
            target.type = show ? "text" : "password";
            btn.setAttribute("aria-label", show ? "Ẩn mật khẩu" : "Hiện mật khẩu");
            btn.querySelector("i").className = show ? "bi bi-eye-slash" : "bi bi-eye";
        });
    });

    // ── Preview + auto-submit avatar ────────────────
    const avatarInput  = document.getElementById("anhDaiDienInput");
    const saveBtn      = document.getElementById("btnSaveAvatar");
    const avatarForm   = document.getElementById("formAvatar");

    avatarInput.addEventListener("change", () => {
        const file = avatarInput.files[0];
        if (!file) return;

        // Kiểm tra phía client
        const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
        if (!allowedTypes.includes(file.type)) {
            alert("Chỉ hỗ trợ ảnh JPG, PNG hoặc WebP.");
            avatarInput.value = "";
            saveBtn.style.display = "none";
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            alert("Ảnh phải có dung lượng tối đa 2MB.");
            avatarInput.value = "";
            saveBtn.style.display = "none";
            return;
        }

        // Preview tức thì
        const reader = new FileReader();
        reader.onload = (e) => {
            const stage = avatarInput.closest(".avatar-stage");
            const existing = stage.querySelector(".profile-avatar, .profile-avatar-image");
            if (existing) {
                // Thay bằng thẻ img preview
                const img = document.createElement("img");
                img.className = "profile-avatar profile-avatar-image";
                img.src = e.target.result;
                img.alt = "";
                img.setAttribute("aria-hidden", "true");
                existing.replaceWith(img);
            }
        };
        reader.readAsDataURL(file);

        saveBtn.style.display = "";
    });
})();
</script>
</body>
</html>
