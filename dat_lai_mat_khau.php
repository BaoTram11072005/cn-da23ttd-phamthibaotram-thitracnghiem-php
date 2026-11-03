<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/include/ho_tro_dat_lai_mat_khau.php";

// Trang này không hiện mã nào của Admin; vẫn đặt no-store vì form có ô nhập mã khôi phục.
header("Cache-Control: private, no-store, max-age=0, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

$escape = static function ($gia_tri): string {
    return htmlspecialchars((string) $gia_tri, ENT_QUOTES, "UTF-8");
};

if (
    !isset($_SESSION["dmk_csrf_token"])
    || !is_string($_SESSION["dmk_csrf_token"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["dmk_csrf_token"]) !== 1
) {
    $_SESSION["dmk_csrf_token"] = bin2hex(random_bytes(32));
}

$thong_bao = "";
$thanh_cong = isset($_SESSION["dmk_dat_lai_thanh_cong"]) && $_SESSION["dmk_dat_lai_thanh_cong"] === true;
unset($_SESSION["dmk_dat_lai_thanh_cong"]);

$ten_dang_nhap = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token_gui_len = isset($_POST["csrf_token"]) && is_string($_POST["csrf_token"]) ? $_POST["csrf_token"] : "";

    if (!hash_equals($_SESSION["dmk_csrf_token"], $token_gui_len)) {
        $thong_bao = "Phiên gửi biểu mẫu không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
    } else {
        $kiem_so_chan = dmk_gioi_han_theo_phien(
            isset($_SESSION["dmk_lan_thu"]) && is_array($_SESSION["dmk_lan_thu"])
                ? $_SESSION["dmk_lan_thu"]
                : []
        );
        $_SESSION["dmk_lan_thu"] = $kiem_so_chan["moc"];

        if ($kiem_so_chan["chan"]) {
            $thong_bao = "Bạn đã thử quá nhiều lần trong thời gian ngắn. Vui lòng chờ vài phút rồi thử lại.";
        } else {
            $ten_dang_nhap = isset($_POST["ten_dang_nhap"]) && is_string($_POST["ten_dang_nhap"])
                ? trim($_POST["ten_dang_nhap"])
                : "";
            $ma = isset($_POST["ma_khoi_phuc"]) && is_string($_POST["ma_khoi_phuc"])
                ? trim($_POST["ma_khoi_phuc"])
                : "";
            $mat_khau_moi = isset($_POST["mat_khau_moi"]) && is_string($_POST["mat_khau_moi"])
                ? $_POST["mat_khau_moi"]
                : "";
            $xac_nhan = isset($_POST["xac_nhan_mat_khau"]) && is_string($_POST["xac_nhan_mat_khau"])
                ? $_POST["xac_nhan_mat_khau"]
                : "";

            if ($ten_dang_nhap === "" || $ma === "" || $mat_khau_moi === "" || $xac_nhan === "") {
                $thong_bao = "Vui lòng nhập đầy đủ tên đăng nhập, mã khôi phục và mật khẩu mới.";
            } elseif ($mat_khau_moi !== $xac_nhan) {
                $thong_bao = "Mật khẩu xác nhận không khớp.";
            } elseif (strlen($ten_dang_nhap) > 50) {
                $thong_bao = "Tên đăng nhập không hợp lệ.";
            } else {
                try {
                    $ket_qua = dmk_xac_minh_va_dat_lai($conn, $ten_dang_nhap, $ma, $mat_khau_moi);

                    if ($ket_qua["thanh_cong"]) {
                        // Không lưu phiên đăng nhập: người dùng phải chủ động đăng nhập bằng mật khẩu mới.
                        unset($_SESSION["dmk_lan_thu"]);
                        unset($_SESSION["dmk_csrf_token"]);
                        $_SESSION["dmk_dat_lai_thanh_cong"] = true;
                        header("Location: dat_lai_mat_khau.php");
                        exit;
                    }

                    $thong_bao = $ket_qua["thong_bao"];
                } catch (Throwable $e) {
                    error_log($e->getMessage());
                    $thong_bao = "Hiện hệ thống đang gián đoạn. Vui lòng thử lại sau hoặc liên hệ quản trị viên.";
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
    <meta name="description" content="Đặt lại mật khẩu bằng mã khôi phục do quản trị viên cấp.">
    <meta name="robots" content="noindex">
    <title>Đặt lại mật khẩu | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .reset-main {
            flex: 1;
            padding-top: 44px;
            padding-bottom: 54px;
        }

        .reset-card {
            width: min(100%, 560px);
            margin: 0 auto;
            border: 1px solid #e5edf8;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 18px 50px rgba(26, 70, 132, .12);
            overflow: hidden;
        }

        .reset-head {
            padding: 28px clamp(20px, 4vw, 36px) 22px;
            background: linear-gradient(145deg, rgba(13, 81, 172, .95), rgba(8, 120, 249, .82));
            color: #fff;
        }

        .reset-head .eyebrow {
            display: inline-block;
            color: #d7eaff;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .reset-head h1 {
            margin: 8px 0 0;
            font-size: clamp(21px, 3vw, 27px);
            font-weight: 800;
            line-height: 1.25;
        }

        .reset-body {
            padding: 26px clamp(20px, 4vw, 36px) 30px;
        }

        .reset-body label.form-label {
            margin-bottom: 6px;
            color: #23395e;
            font-size: 13px;
            font-weight: 700;
        }

        .reset-body .form-control {
            min-height: 46px;
            border-radius: 10px;
            border-color: #dbe6f6;
            font-size: 15px;
        }

        .reset-body .form-control:focus {
            border-color: #7fb0ff;
            box-shadow: 0 0 0 4px rgba(13, 81, 172, .1);
        }

        .reset-code {
            letter-spacing: 6px;
            font-weight: 700;
            text-align: center;
        }

        .reset-hint {
            margin-top: 5px;
            color: #7c8aa5;
            font-size: 12px;
            line-height: 1.6;
        }

        .reset-alert {
            border-radius: 12px;
            font-size: 14px;
            line-height: 1.65;
        }

        .reset-done {
            padding: 26px clamp(20px, 4vw, 36px) 30px;
            text-align: center;
        }

        .reset-done-icon {
            display: grid;
            width: 62px;
            height: 62px;
            margin: 0 auto 14px;
            place-items: center;
            border-radius: 50%;
            background: #e7f7ee;
            color: #14713d;
            font-size: 27px;
        }

        .reset-done h2 {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 800;
            color: #23395e;
        }

        .reset-done p {
            margin: 0 0 20px;
            color: #5a6b88;
            font-size: 14px;
            line-height: 1.7;
        }

        .btn-reset-submit {
            width: 100%;
            min-height: 48px;
            border-radius: 10px;
            font-weight: 700;
        }

        .reset-links {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: center;
            margin-top: 18px;
        }

        .reset-links a {
            color: #0d51ac;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }

        .reset-links a:hover {
            text-decoration: underline;
        }

        @media (max-width: 575.98px) {
            .reset-main {
                padding-top: 24px;
                padding-bottom: 32px;
            }

            .reset-code {
                letter-spacing: 4px;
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
                    <a class="btn btn-primary btn-sm" href="dang_ky.php"><i class="bi bi-person-plus-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container reset-main">
        <div class="reset-card">
            <section class="reset-head">
                <span class="eyebrow">ĐẶT LẠI MẬT KHẨU</span>
                <h1>Nhập mã khôi phục do quản trị viên cấp</h1>
            </section>

<?php if ($thanh_cong): ?>
            <section class="reset-done" aria-live="polite">
                <div class="reset-done-icon" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
                <h2>Đặt lại mật khẩu thành công</h2>
                <p>Mật khẩu mới đã có hiệu lực ngay. Mã khôi phục vừa dùng không còn giá trị sử dụng.</p>
                <a class="btn btn-primary btn-reset-submit" href="dang_nhap.php"><i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>Đăng nhập ngay</a>
                <div class="reset-links">
                    <a href="quen_mat_khau.php">Xem lại hướng dẫn</a>
                    <a href="lien_he.php">Liên hệ nhà trường</a>
                </div>
            </section>
<?php else: ?>
            <section class="reset-body" aria-live="polite">
                <?php if ($thong_bao !== ""): ?>
                    <div class="alert alert-danger reset-alert" role="alert">
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i><?= $escape($thong_bao) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="dat_lai_mat_khau.php" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["dmk_csrf_token"]) ?>">

                    <div class="mb-3">
                        <label class="form-label" for="tenDangNhap">Tên đăng nhập</label>
                        <input class="form-control" type="text" id="tenDangNhap" name="ten_dang_nhap"
                               value="<?= $escape($ten_dang_nhap) ?>" maxlength="50" required
                               autocapitalize="none" spellcheck="false" autocomplete="off"
                               placeholder="Ví dụ: hs.nguyenvanan">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="maKhoiPhuc">Mã khôi phục (8 chữ số)</label>
                        <input class="form-control reset-code" type="text" id="maKhoiPhuc" name="ma_khoi_phuc"
                               inputmode="numeric" pattern="[0-9]{8}" maxlength="8"
                               required autocomplete="off" placeholder="00000000">
                        <p class="reset-hint">Mã chỉ dùng một lần, hết hạn sau 30 phút và chỉ được thử tối đa <?= (int) DMK_SO_LAN_THU_TOI_DA ?> lần. Không chia sẻ mã này cho bất kỳ ai.</p>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="matKhauMoi">Mật khẩu mới</label>
                        <input class="form-control" type="password" id="matKhauMoi" name="mat_khau_moi"
                               required autocomplete="new-password" maxlength="72">
                        <p class="reset-hint">Từ 8 đến 72 ký tự, có chữ hoa, chữ thường và chữ số.</p>
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="xacNhanMatKhau">Nhập lại mật khẩu mới</label>
                        <input class="form-control" type="password" id="xacNhanMatKhau" name="xac_nhan_mat_khau"
                               required autocomplete="new-password" maxlength="72">
                    </div>

                    <button class="btn btn-primary btn-reset-submit" type="submit">
                        <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Đặt lại mật khẩu
                    </button>
                </form>

                <div class="reset-links">
                    <a href="quen_mat_khau.php">Chưa có mã? Xem hướng dẫn</a>
                    <a href="dang_nhap.php">Quay lại đăng nhập</a>
                    <a href="lien_he.php">Liên hệ nhà trường</a>
                </div>
            </section>
<?php endif; ?>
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
        (function () {
            var o = document.getElementById("maKhoiPhuc");
            if (!o) return;
            o.addEventListener("input", function () {
                this.value = this.value.replace(/\D+/g, "").slice(0, 8);
            });
        })();
    </script>
</body>
</html>
