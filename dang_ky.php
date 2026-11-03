<?php
session_start();

require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

if (
    !isset($_SESSION["csrf_token"])
    || !is_string($_SESSION["csrf_token"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_token"]) !== 1
) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$thong_bao = "";
$ho_ten = "";
$ten_dang_nhap = "";
$email = "";
$vai_tro = "hocsinh";
$mon_hoc_ids = [];
$mon_hoc = [];
$loi_tai_mon = false;
$co_cot_trang_thai_duyet = false;
$co_bang_giao_vien_mon_hoc = false;

try {
    $stmt = $conn->query(
        "SELECT id, ten_mon
         FROM mon_hoc
         ORDER BY ten_mon"
    );
    $mon_hoc = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $loi_tai_mon = true;
}

try {
    $stmt = $conn->query(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'nguoi_dung'
           AND COLUMN_NAME = 'trang_thai_duyet'"
    );
    $co_cot_trang_thai_duyet = (int) $stmt->fetchColumn() === 1;

    $stmt = $conn->query(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'giao_vien_mon_hoc'
           AND COLUMN_NAME IN ('giao_vien_id', 'mon_hoc_id')"
    );
    $co_bang_giao_vien_mon_hoc = (int) $stmt->fetchColumn() === 2;
} catch (PDOException $e) {
    error_log($e->getMessage());
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $vai_tro = isset($_POST["vai_tro"]) && is_string($_POST["vai_tro"])
        ? $_POST["vai_tro"]
        : "";
    if (
        !is_string($token_gui_len)
        || !hash_equals($_SESSION["csrf_token"], $token_gui_len)
    ) {
        $thong_bao = "Phiên đăng ký không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
    } elseif (
        $vai_tro === "giaovien"
        && (!$co_cot_trang_thai_duyet || !$co_bang_giao_vien_mon_hoc)
    ) {
        $thong_bao = "Đăng ký giáo viên chưa được cấu hình đầy đủ. Vui lòng liên hệ quản trị viên.";
    } else {
        $ho_ten = isset($_POST["ho_ten"]) && is_string($_POST["ho_ten"])
            ? trim($_POST["ho_ten"])
            : "";
        $ten_dang_nhap = isset($_POST["ten_dang_nhap"]) && is_string($_POST["ten_dang_nhap"])
            ? trim($_POST["ten_dang_nhap"])
            : "";
        $email = isset($_POST["email"]) && is_string($_POST["email"])
            ? trim($_POST["email"])
            : "";
        $mat_khau = isset($_POST["mat_khau"]) && is_string($_POST["mat_khau"])
            ? $_POST["mat_khau"]
            : "";
        $xac_nhan_mat_khau = isset($_POST["xac_nhan_mat_khau"]) && is_string($_POST["xac_nhan_mat_khau"])
            ? $_POST["xac_nhan_mat_khau"]
            : "";
        $mon_hoc_ids = [];
        $mon_hoc_input_hop_le = isset($_POST["mon_hoc_ids"]) && is_array($_POST["mon_hoc_ids"]);
        if ($mon_hoc_input_hop_le) {
            foreach ($_POST["mon_hoc_ids"] as $mon_id) {
                if (!is_string($mon_id)) {
                    $mon_hoc_input_hop_le = false;
                    break;
                }
                $mon_hoc_ids[] = $mon_id;
            }
        }

        $do_dai = static function (string $gia_tri): int {
            return function_exists("mb_strlen")
                ? mb_strlen($gia_tri, "UTF-8")
                : strlen($gia_tri);
        };

        if (!in_array($vai_tro, ["hocsinh", "giaovien"], true)) {
            $thong_bao = "Vai trò đăng ký không hợp lệ.";
        } elseif (
            $ho_ten === ""
            || $ten_dang_nhap === ""
            || $email === ""
            || $mat_khau === ""
            || $xac_nhan_mat_khau === ""
        ) {
            $thong_bao = "Vui lòng nhập đầy đủ các thông tin bắt buộc.";
        } elseif ($do_dai($ho_ten) > 100 || $do_dai($ten_dang_nhap) > 50) {
            $thong_bao = "Họ tên tối đa 100 ký tự và tên đăng nhập tối đa 50 ký tự.";
        } elseif ($do_dai($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $thong_bao = "Vui lòng nhập địa chỉ email hợp lệ, tối đa 100 ký tự.";
        } elseif (
            strlen($mat_khau) < 8
            || strlen($mat_khau) > 72
            || preg_match("/[A-Z]/", $mat_khau) !== 1
            || preg_match("/[a-z]/", $mat_khau) !== 1
            || preg_match("/[0-9]/", $mat_khau) !== 1
        ) {
            $thong_bao = "Mật khẩu cần dài từ 8 đến 72 byte và có chữ hoa, chữ thường cùng chữ số.";
        } elseif ($mat_khau !== $xac_nhan_mat_khau) {
            $thong_bao = "Mật khẩu xác nhận không khớp.";
        } else {
            $mon_id_hop_le = null;
            $lua_chon_mon_hop_le = false;

            if ($vai_tro === "hocsinh") {
                // R1: hoc sinh khong tu chon lop; Admin sep lop qua
                // admin/quan_ly_hoc_sinh.php, tai khoan moi co lop_hoc_id = NULL.
            } else {
                if (!$mon_hoc_input_hop_le || count($mon_hoc_ids) === 0) {
                    $thong_bao = "Vui lòng chọn ít nhất một môn học giảng dạy.";
                } elseif ($loi_tai_mon) {
                    $thong_bao = "Hiện chưa thể tải danh sách môn học. Vui lòng thử lại sau.";
                } else {
                    $mon_ids_hop_le = [];
                    foreach ($mon_hoc_ids as $mon_id) {
                        $mon_id_hop_le = filter_var(
                            $mon_id,
                            FILTER_VALIDATE_INT,
                            ["options" => ["min_range" => 1]]
                        );
                        $mon_id_ton_tai = false;
                        foreach ($mon_hoc as $mon) {
                            if ((int) $mon["id"] === $mon_id_hop_le) {
                                $mon_id_ton_tai = true;
                                break;
                            }
                        }
                        if (!$mon_id_ton_tai) {
                            $thong_bao = "Danh sách môn học không hợp lệ. Vui lòng chọn lại.";
                            break;
                        }
                        $mon_ids_hop_le[$mon_id_hop_le] = $mon_id_hop_le;
                    }
                    if ($thong_bao === "" && count($mon_ids_hop_le) > 0) {
                        $lua_chon_mon_hop_le = true;
                    } elseif ($thong_bao === "") {
                        $thong_bao = "Vui lòng chọn ít nhất một môn học giảng dạy.";
                    }
                    if ($thong_bao === "" && !$lua_chon_mon_hop_le) {
                        $thong_bao = "Vui lòng chọn môn học hợp lệ.";
                    }
                    if ($thong_bao === "") {
                        $mon_hoc_ids = array_values($mon_ids_hop_le);
                    }
                }
            }

            if ($thong_bao === "") {
                try {
                    $stmt = $conn->prepare(
                        "SELECT id FROM nguoi_dung
                         WHERE ten_dang_nhap = :ten_dang_nhap
                         LIMIT 1"
                    );
                    $stmt->execute(["ten_dang_nhap" => $ten_dang_nhap]);

                    if ($stmt->fetch()) {
                        $thong_bao = "Tên đăng nhập đã được sử dụng.";
                    } else {
                        $stmt = $conn->prepare(
                            "SELECT id FROM nguoi_dung
                             WHERE email = :email
                             LIMIT 1"
                        );
                        $stmt->execute(["email" => $email]);

                        if ($stmt->fetch()) {
                            $thong_bao = "Email đã được sử dụng.";
                        } else {
                            $mat_khau_hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                            $trang_thai_duyet = $vai_tro === "giaovien" ? "cho_duyet" : "da_duyet";
                            $conn->beginTransaction();
                            if ($co_cot_trang_thai_duyet) {
                                $insert_sql = "INSERT INTO nguoi_dung
                                    (ho_ten, ten_dang_nhap, email, mat_khau, vai_tro, trang_thai_duyet, lop_hoc_id)
                                 VALUES
                                    (:ho_ten, :ten_dang_nhap, :email, :mat_khau, :vai_tro, :trang_thai_duyet, :lop_hoc_id)";
                            } else {
                                $insert_sql = "INSERT INTO nguoi_dung
                                    (ho_ten, ten_dang_nhap, email, mat_khau, vai_tro, lop_hoc_id)
                                 VALUES
                                    (:ho_ten, :ten_dang_nhap, :email, :mat_khau, :vai_tro, :lop_hoc_id)";
                            }
                            $stmt = $conn->prepare($insert_sql);
                            $stmt->bindValue(":ho_ten", $ho_ten, PDO::PARAM_STR);
                            $stmt->bindValue(":ten_dang_nhap", $ten_dang_nhap, PDO::PARAM_STR);
                            $stmt->bindValue(":email", $email, PDO::PARAM_STR);
                            $stmt->bindValue(":mat_khau", $mat_khau_hash, PDO::PARAM_STR);
                            $stmt->bindValue(":vai_tro", $vai_tro, PDO::PARAM_STR);
                            if ($co_cot_trang_thai_duyet) {
                                $stmt->bindValue(":trang_thai_duyet", $trang_thai_duyet, PDO::PARAM_STR);
                            }
                            $stmt->bindValue(":lop_hoc_id", null, PDO::PARAM_NULL);
                            $stmt->execute();

                            if ($vai_tro === "giaovien") {
                                $user_id = (int) $conn->lastInsertId();
                                $stmt = $conn->prepare(
                                    "INSERT INTO giao_vien_mon_hoc (giao_vien_id, mon_hoc_id)
                                     VALUES (:giao_vien_id, :mon_hoc_id)"
                                );
                                foreach ($mon_hoc_ids as $mon_id_hop_le) {
                                    $stmt->execute([
                                        "giao_vien_id" => $user_id,
                                        "mon_hoc_id" => $mon_id_hop_le
                                    ]);
                                }
                            }

                            $conn->commit();
                            $_SESSION["thong_bao_dang_ky"] = $vai_tro === "giaovien"
                                ? "Đăng ký giáo viên thành công. Tài khoản đang chờ Admin phê duyệt."
                                : "Đăng ký tài khoản học sinh thành công. Bạn có thể đăng nhập ngay; nhà trường sẽ xếp lớp vào tài khoản của bạn sau.";
                            unset($_SESSION["csrf_token"]);
                            header("Location: dang_nhap.php");
                            exit;
                        }
                    }
                } catch (PDOException $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    if (
                        $e->getCode() === "23000"
                        && isset($e->errorInfo[1])
                        && (int) $e->errorInfo[1] === 1062
                    ) {
                        $thong_bao = "Tên đăng nhập hoặc email đã được sử dụng. Vui lòng kiểm tra lại.";
                    } else {
                        error_log($e->getMessage());
                        $thong_bao = "Không thể hoàn tất đăng ký lúc này. Vui lòng thử lại sau.";
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Đăng ký tài khoản học sinh cho hệ thống thi trắc nghiệm trực tuyến THPT.">
    <title>Đăng ký | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: linear-gradient(180deg, #f1f7ff 0, #fff 72%);
        }

        .register-main {
            display: grid;
            flex: 1;
            place-items: center;
            padding-top: 38px;
            padding-bottom: 48px;
        }

        .register-layout {
            display: grid;
            width: min(100%, 1040px);
            grid-template-columns: .88fr 1.12fr;
            overflow: hidden;
            border: 1px solid #e5edf8;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 18px 50px rgba(26, 70, 132, .12);
        }

        .register-welcome {
            position: relative;
            display: flex;
            min-height: 620px;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
            padding: 42px;
            background: linear-gradient(145deg, rgba(13, 81, 172, .95), rgba(8, 120, 249, .82)),
                url("tai_nguyen/hinh_anh/hoc_sinh.jpg") center / cover;
            color: #fff;
        }

        .register-welcome::after {
            position: absolute;
            right: -72px;
            bottom: -105px;
            width: 260px;
            height: 260px;
            border: 1px solid rgba(255, 255, 255, .2);
            border-radius: 50%;
            content: "";
            box-shadow: 0 0 0 32px rgba(255, 255, 255, .06), 0 0 0 66px rgba(255, 255, 255, .04);
        }

        .register-emblem {
            display: grid;
            width: 62px;
            height: 62px;
            place-items: center;
            border: 1px solid rgba(255, 255, 255, .35);
            border-radius: 18px;
            background: rgba(255, 255, 255, .14);
            font-size: 30px;
        }

        .register-welcome-copy {
            position: relative;
            z-index: 1;
            max-width: 390px;
        }

        .register-welcome-copy .eyebrow {
            display: inline-block;
            color: #d7eaff;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .register-welcome-copy h1 {
            margin: 12px 0;
            font-size: clamp(27px, 3vw, 36px);
            font-weight: 800;
            line-height: 1.25;
        }

        .register-welcome-copy p,
        .register-note {
            color: rgba(255, 255, 255, .86);
            line-height: 1.75;
        }

        .register-note {
            position: relative;
            z-index: 1;
            margin: 32px 0 0;
            font-size: 12px;
        }

        .register-form-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 42px clamp(26px, 4vw, 52px);
        }

        .register-form-panel .form-label {
            color: #23395e;
            font-size: 12px;
            font-weight: 600;
        }

        .register-form-panel .form-control,
        .register-form-panel .form-select {
            min-height: 44px;
            border-color: #dce6f3;
            border-radius: 9px;
            font-size: 12px;
        }

        .register-form-panel .form-control:focus,
        .register-form-panel .form-select:focus {
            border-color: #73afff;
            box-shadow: 0 0 0 .2rem rgba(8, 120, 249, .12);
        }

        .register-role-option {
            display: flex;
            min-height: 54px;
            align-items: center;
            gap: 10px;
            padding: 10px 13px;
            border: 1px solid #dce6f3;
            border-radius: 9px;
            color: #23395e;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: border-color .2s ease, background-color .2s ease;
        }

        .register-role-option:has(input:checked) {
            border-color: #0878f9;
            background: #f1f7ff;
            color: #075bd1;
        }

        .register-role-option input {
            accent-color: #0878f9;
        }

        .register-role-option i {
            font-size: 17px;
        }

        .register-input-icon {
            color: #7a8ca8;
        }

        .register-password-toggle {
            border-color: #dce6f3;
            background: #fff;
            color: #687b9d;
        }

        .register-password-toggle:hover {
            background: #f4f8fd;
            color: #0878f9;
        }

        .register-submit {
            min-height: 47px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 7px 16px rgba(8, 120, 249, .2);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .register-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 20px rgba(8, 120, 249, .25);
        }

        .register-links {
            color: #687b9d;
            font-size: 12px;
        }

        .register-links a {
            color: #0878f9;
            font-weight: 600;
        }

        .register-links a:hover {
            color: #075bd1;
            text-decoration: underline;
        }

        .register-footer {
            padding: 0 24px 22px;
            color: #7585a0;
            font-size: 11px;
            text-align: center;
        }

        @media (max-width: 767.98px) {
            .register-main {
                padding-top: 26px;
                padding-bottom: 34px;
            }

            .register-layout {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .register-welcome {
                min-height: 0;
                gap: 22px;
                padding: 25px;
            }

            .register-emblem {
                width: 52px;
                height: 52px;
                border-radius: 15px;
                font-size: 25px;
            }

            .register-welcome-copy h1 {
                margin: 8px 0;
                font-size: 25px;
            }

            .register-welcome-copy p {
                margin-bottom: 0;
                font-size: 12px;
            }

            .register-note {
                display: none;
            }

            .register-form-panel {
                padding: 30px 25px 34px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="navbar navbar-expand-xl container page-container" aria-label="Điều hướng chính">
            <a class="navbar-brand brand-lockup" href="index.php" aria-label="Trang chủ hệ thống thi trắc nghiệm">
                <svg class="brand-mark" viewBox="0 0 64 64" role="img" aria-label="Logo quyển sách và mũ tốt nghiệp">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small>
                </span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Mở menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavigation">
                <ul class="navbar-nav mx-auto main-nav">
                    <li class="nav-item"><a class="nav-link" href="index.php#trang-chu">Trang chủ</a></li>
                    <li class="nav-item"><a class="nav-link" href="gioi_thieu.php">Giới thiệu</a></li>
                    <li class="nav-item"><a class="nav-link" href="ky_thi.php">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <div class="account-actions">
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_ky.php" aria-current="page"><i class="bi bi-person-plus-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container register-main">
        <div class="register-layout">
            <section class="register-welcome" aria-label="Đăng ký tài khoản">
                <div class="register-emblem" aria-hidden="true"><i class="bi bi-mortarboard-fill"></i></div>
                <div class="register-welcome-copy">
                    <span class="eyebrow">CỔNG THÔNG TIN NHÀ TRƯỜNG</span>
                    <h1>Bắt đầu hành trình học tập!</h1>
                    <p>Tạo tài khoản để tham gia kỳ thi trực tuyến, ôn tập và theo dõi hoạt động học tập.</p>
                </div>
                <p class="register-note"><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Tài khoản giáo viên cần được Admin phê duyệt trước khi sử dụng.</p>
            </section>

            <section class="register-form-panel" aria-labelledby="registerTitle">
                <div class="mb-3">
                    <span class="text-primary small fw-bold text-uppercase">Tham gia hệ thống</span>
                    <h2 id="registerTitle" class="h3 fw-bold mt-2 mb-2">Tạo tài khoản</h2>
                    <p class="text-secondary small mb-0">Chọn vai trò và nhập thông tin của bạn để đăng ký.</p>
                </div>

                <?php if ($thong_bao !== ""): ?>
                    <div class="alert alert-danger d-flex align-items-start gap-2 py-2 small" role="alert">
                        <i class="bi bi-exclamation-circle-fill mt-1" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($thong_bao, ENT_QUOTES, "UTF-8") ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($loi_tai_mon): ?>
                    <div class="alert alert-warning small" role="status">
                        Hiện chưa thể tải danh sách môn học. Vui lòng tải lại trang hoặc thử lại sau.
                    </div>
                <?php elseif (count($mon_hoc) === 0): ?>
                    <div class="alert alert-warning small" role="status">
                        Hiện chưa có môn học. Tài khoản giáo viên chưa thể đăng ký cho đến khi nhà trường thêm môn học.
                    </div>
                <?php endif; ?>

                <?php if (!$co_cot_trang_thai_duyet || !$co_bang_giao_vien_mon_hoc): ?>
                    <div class="alert alert-info small" role="status">
                        Chức năng đăng ký giáo viên đang chờ quản trị viên cập nhật cấu trúc cơ sở dữ liệu.
                    </div>
                <?php endif; ?>

                <form method="POST" action="dang_ky.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>">

                    <div class="row g-3">
                        <fieldset class="col-12">
                            <legend class="form-label mb-2">Đăng ký với vai trò</legend>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="register-role-option">
                                        <input type="radio" name="vai_tro" value="hocsinh" <?= $vai_tro === "hocsinh" ? "checked" : "" ?>>
                                        <i class="bi bi-backpack" aria-hidden="true"></i>
                                        <span>Học sinh</span>
                                    </label>
                                </div>
                                <div class="col-6">
                                    <label class="register-role-option">
                                        <input type="radio" name="vai_tro" value="giaovien" <?= $vai_tro === "giaovien" ? "checked" : "" ?>>
                                        <i class="bi bi-person-workspace" aria-hidden="true"></i>
                                        <span>Giáo viên</span>
                                    </label>
                                </div>
                            </div>
                        </fieldset>

                        <div class="col-12">
                            <label class="form-label mb-1" for="ho_ten">Họ và tên</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-person" aria-hidden="true"></i></span>
                                <input class="form-control border-start-0 ps-0" id="ho_ten" type="text" name="ho_ten" maxlength="100" value="<?= htmlspecialchars($ho_ten, ENT_QUOTES, "UTF-8") ?>" placeholder="Nhập họ và tên" autocomplete="name" required>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label mb-1" for="ten_dang_nhap">Tên đăng nhập</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span>
                                <input class="form-control border-start-0 ps-0" id="ten_dang_nhap" type="text" name="ten_dang_nhap" maxlength="50" value="<?= htmlspecialchars($ten_dang_nhap, ENT_QUOTES, "UTF-8") ?>" placeholder="Tên đăng nhập" autocomplete="username" required>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label mb-1" for="email">Email</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
                                <input class="form-control border-start-0 ps-0" id="email" type="email" name="email" maxlength="100" value="<?= htmlspecialchars($email, ENT_QUOTES, "UTF-8") ?>" placeholder="name@example.com" autocomplete="email" required>
                            </div>
                        </div>

                        <div class="col-12" id="studentFields" <?= $vai_tro === "giaovien" ? "hidden" : "" ?>>
                            <div class="alert alert-info small mb-0" role="status">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Bạn không cần chọn lớp khi đăng ký. Sau khi tạo tài khoản, nhà trường sẽ xếp lớp vào hồ sơ của bạn.
                            </div>
                        </div>

                        <div class="col-12" id="teacherFields" <?= $vai_tro === "hocsinh" ? "hidden" : "" ?>>
                            <label class="form-label mb-1" for="mon_hoc_id">Môn học giảng dạy</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-book" aria-hidden="true"></i></span>
                                <select class="form-select border-start-0 ps-0" id="mon_hoc_id" name="mon_hoc_ids[]" multiple size="4" <?= $vai_tro === "giaovien" ? "required" : "" ?> <?= ($loi_tai_mon || count($mon_hoc) === 0) ? "disabled" : "" ?> aria-describedby="subjectHelp">
                                    <?php foreach ($mon_hoc as $mon): ?>
                                        <option value="<?= (int) $mon["id"] ?>" <?= in_array((string) $mon["id"], $mon_hoc_ids, true) ? "selected" : "" ?>>
                                            <?= htmlspecialchars($mon["ten_mon"], ENT_QUOTES, "UTF-8") ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-text" id="subjectHelp">Có thể chọn nhiều môn. Tài khoản chỉ sử dụng được sau khi Admin phê duyệt.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label mb-1" for="mat_khau">Mật khẩu</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
                                <input class="form-control border-start-0 border-end-0 ps-0" id="mat_khau" type="password" name="mat_khau" minlength="8" maxlength="72" placeholder="Tối thiểu 8 ký tự" autocomplete="new-password" required>
                                <button class="btn register-password-toggle" type="button" data-password-target="mat_khau" aria-label="Hiện mật khẩu" aria-controls="mat_khau">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label mb-1" for="xac_nhan_mat_khau">Xác nhận mật khẩu</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 register-input-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                                <input class="form-control border-start-0 border-end-0 ps-0" id="xac_nhan_mat_khau" type="password" name="xac_nhan_mat_khau" minlength="8" maxlength="72" placeholder="Nhập lại mật khẩu" autocomplete="new-password" required>
                                <button class="btn register-password-toggle" type="button" data-password-target="xac_nhan_mat_khau" aria-label="Hiện mật khẩu" aria-controls="xac_nhan_mat_khau">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <p class="form-text mt-2 mb-3">Mật khẩu cần có chữ hoa, chữ thường và chữ số.</p>

                    <button class="btn btn-primary w-100 register-submit" id="registerSubmit" type="submit" <?= ($vai_tro === "giaovien" && ($loi_tai_mon || count($mon_hoc) === 0 || !$co_cot_trang_thai_duyet || !$co_bang_giao_vien_mon_hoc)) ? "disabled" : "" ?>>
                        Đăng ký tài khoản <i class="bi bi-arrow-right-short ms-1" aria-hidden="true"></i>
                    </button>

                    <p class="text-center mt-3 mb-0 register-links">
                        Đã có tài khoản?
                        <a href="dang_nhap.php">Quay về đăng nhập</a>
                    </p>
                </form>
            </section>
        </div>
    </main>

    <footer class="site-footer">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
            </a>
            <p>Nền tảng ôn tập và kiểm tra trực tuyến dành cho học sinh THPT.</p>
            <div class="footer-links">
                <a href="gioi_thieu.php">Giới thiệu</a>
                <a href="ky_thi.php">Kỳ thi</a>
                <a href="mon_hoc.php">Môn học</a>
                <a href="lien_he.php">Liên hệ</a>
            </div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const studentFields = document.getElementById("studentFields");
        const teacherFields = document.getElementById("teacherFields");
        const subjectSelect = document.getElementById("mon_hoc_id");
        const registerSubmit = document.getElementById("registerSubmit");
        const teacherSchemaReady = <?= $co_cot_trang_thai_duyet && $co_bang_giao_vien_mon_hoc ? "true" : "false" ?>;

        function updateRegistrationRole() {
            const selectedRole = document.querySelector('input[name="vai_tro"]:checked').value;
            const isStudent = selectedRole === "hocsinh";

            studentFields.hidden = !isStudent;
            teacherFields.hidden = isStudent;
            subjectSelect.required = !isStudent;
            registerSubmit.disabled = isStudent
                ? false
                : subjectSelect.disabled || !teacherSchemaReady;
        }

        document.querySelectorAll('input[name="vai_tro"]').forEach(function (radio) {
            radio.addEventListener("change", updateRegistrationRole);
        });
        updateRegistrationRole();

        document.querySelectorAll(".register-password-toggle").forEach(function (button) {
            button.addEventListener("click", function () {
                const passwordInput = document.getElementById(this.dataset.passwordTarget);
                const isPasswordHidden = passwordInput.type === "password";

                passwordInput.type = isPasswordHidden ? "text" : "password";
                this.setAttribute("aria-label", isPasswordHidden ? "Ẩn mật khẩu" : "Hiện mật khẩu");
                this.innerHTML = isPasswordHidden
                    ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
                    : '<i class="bi bi-eye" aria-hidden="true"></i>';
            });
        });
    </script>
</body>
</html>
