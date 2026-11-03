
<?php
session_start();

require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

$thong_bao = "";
$thong_bao_thanh_cong = $_SESSION["thong_bao_dang_ky"] ?? "";
unset($_SESSION["thong_bao_dang_ky"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $thong_bao_thanh_cong = "";

    $ten_dang_nhap = trim($_POST["ten_dang_nhap"] ?? "");
    $mat_khau = $_POST["mat_khau"] ?? "";

    if ($ten_dang_nhap === "" || $mat_khau === "") {
        $thong_bao = "Vui lòng nhập đầy đủ thông tin.";
    } else {

        $stmt = $conn->query(
            "SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'nguoi_dung'
               AND COLUMN_NAME = 'trang_thai_duyet'"
        );
        $co_cot_trang_thai_duyet = (int) $stmt->fetchColumn() === 1;

        $trang_thai_sql = $co_cot_trang_thai_duyet ? ", trang_thai_duyet" : "";
        $sql = "SELECT id, ho_ten, ten_dang_nhap, mat_khau, vai_tro" . $trang_thai_sql . "
                FROM nguoi_dung
                WHERE ten_dang_nhap = :ten_dang_nhap
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        $stmt->execute([
            "ten_dang_nhap" => $ten_dang_nhap
        ]);

        $user = $stmt->fetch();
        if ($user && !$co_cot_trang_thai_duyet) {
            $user["trang_thai_duyet"] = "da_duyet";
        }

        if ($user && password_verify($mat_khau, $user["mat_khau"])) {
            if ($user["vai_tro"] === "giaovien" && $user["trang_thai_duyet"] !== "da_duyet") {
                $thong_bao = $user["trang_thai_duyet"] === "tu_choi"
                    ? "Tài khoản giáo viên chưa được phê duyệt. Vui lòng liên hệ quản trị viên."
                    : "Tài khoản giáo viên đang chờ Admin phê duyệt.";
            } else {
                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["ho_ten"] = $user["ho_ten"];
                $_SESSION["vai_tro"] = $user["vai_tro"];

                switch ($user["vai_tro"]) {
                    case "admin":
                        header("Location: admin/index.php");
                        break;

                    case "giaovien":
                        header("Location: giao_vien/index.php");
                        break;

                    case "hocsinh":
                        header("Location: hoc_sinh/index.php");
                        break;

                    default:
                        $thong_bao = "Vai trò không hợp lệ.";
                        break;
                }

                if ($thong_bao === "") {
                    exit;
                }
            }

        } else {
            $thong_bao = "Tên đăng nhập hoặc mật khẩu không đúng.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Đăng nhập hệ thống thi trắc nghiệm trực tuyến dành cho học sinh THPT.">
    <title>Đăng nhập | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .login-main {
            display: grid;
            flex: 1;
            place-items: center;
            padding-top: 44px;
            padding-bottom: 54px;
        }

        .login-layout {
            display: grid;
            width: min(100%, 960px);
            grid-template-columns: 1fr 1fr;
            overflow: hidden;
            border: 1px solid #e5edf8;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 18px 50px rgba(26, 70, 132, .12);
        }

        .login-welcome {
            position: relative;
            display: flex;
            min-height: 520px;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
            padding: 42px;
            background: linear-gradient(145deg, rgba(13, 81, 172, .94), rgba(8, 120, 249, .82)),
                url("tai_nguyen/hinh_anh/hoc_sinh.jpg") center / cover;
            color: #fff;
        }

        .login-welcome::after {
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

        .welcome-emblem {
            display: grid;
            width: 62px;
            height: 62px;
            place-items: center;
            border: 1px solid rgba(255, 255, 255, .35);
            border-radius: 18px;
            background: rgba(255, 255, 255, .14);
            font-size: 30px;
        }

        .welcome-copy {
            position: relative;
            z-index: 1;
            max-width: 380px;
        }

        .welcome-copy .eyebrow {
            display: inline-block;
            color: #d7eaff;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .welcome-copy h1 {
            margin: 12px 0;
            font-size: clamp(27px, 3vw, 36px);
            font-weight: 800;
            line-height: 1.25;
        }

        .welcome-copy p,
        .welcome-note {
            color: rgba(255, 255, 255, .86);
            line-height: 1.75;
        }

        .welcome-note {
            position: relative;
            z-index: 1;
            margin: 32px 0 0;
            font-size: 12px;
        }

        .login-form-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 48px clamp(26px, 5vw, 58px);
        }

        .login-form-panel .form-label {
            color: #23395e;
            font-size: 12px;
            font-weight: 600;
        }

        .login-form-panel .form-control {
            min-height: 47px;
            border-color: #dce6f3;
            border-radius: 9px;
            font-size: 13px;
        }

        .login-form-panel .form-control:focus {
            border-color: #73afff;
            box-shadow: 0 0 0 .2rem rgba(8, 120, 249, .12);
        }

        .login-input-icon {
            color: #7a8ca8;
        }

        .password-toggle {
            border-color: #dce6f3;
            background: #fff;
            color: #687b9d;
        }

        .password-toggle:hover {
            background: #f4f8fd;
            color: #0878f9;
        }

        .login-submit {
            min-height: 48px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 7px 16px rgba(8, 120, 249, .2);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .login-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 20px rgba(8, 120, 249, .25);
        }

        .login-links {
            color: #687b9d;
            font-size: 12px;
        }

        .login-links a {
            color: #0878f9;
            font-weight: 600;
        }

        .login-links a:hover {
            color: #075bd1;
            text-decoration: underline;
        }

        .login-footer {
            padding: 0 24px 22px;
            color: #7585a0;
            font-size: 11px;
            text-align: center;
        }

        @media (max-width: 767.98px) {
            .login-main {
                padding-top: 28px;
                padding-bottom: 36px;
            }

            .login-layout {
                max-width: 480px;
                grid-template-columns: 1fr;
            }

            .login-welcome {
                min-height: 0;
                gap: 24px;
                padding: 26px;
            }

            .welcome-emblem {
                width: 52px;
                height: 52px;
                border-radius: 15px;
                font-size: 25px;
            }

            .welcome-copy h1 {
                margin: 8px 0;
                font-size: 25px;
            }

            .welcome-copy p {
                margin-bottom: 0;
                font-size: 12px;
            }

            .welcome-note {
                display: none;
            }

            .login-form-panel {
                padding: 30px 26px 34px;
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
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php" aria-current="page"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_ky.php"><i class="bi bi-person-plus-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container login-main">
        <div class="login-layout">
            <section class="login-welcome" aria-label="Chào mừng">
                <div class="welcome-emblem" aria-hidden="true"><i class="bi bi-mortarboard-fill"></i></div>
                <div class="welcome-copy">
                    <span class="eyebrow">CỔNG THÔNG TIN NHÀ TRƯỜNG</span>
                    <h1>Chào mừng bạn trở lại!</h1>
                    <p>Đăng nhập để tham gia kỳ thi, ôn tập và theo dõi kết quả học tập của bạn.</p>
                </div>
                <p class="welcome-note"><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Không gian học tập trực tuyến an toàn, tiện lợi.</p>
            </section>

            <section class="login-form-panel" aria-labelledby="loginTitle">
                <div class="mb-4">
                    <span class="text-primary small fw-bold text-uppercase">Tài khoản của bạn</span>
                    <h2 id="loginTitle" class="h3 fw-bold mt-2 mb-2">Đăng nhập hệ thống</h2>
                    <p class="text-secondary small mb-0">Vui lòng nhập thông tin tài khoản để tiếp tục.</p>
                </div>

                <?php if ($thong_bao_thanh_cong !== ""): ?>
                    <div class="alert alert-success d-flex align-items-start gap-2 py-2 small" role="status">
                        <i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($thong_bao_thanh_cong, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($thong_bao !== ""): ?>
                    <div class="alert alert-danger d-flex align-items-start gap-2 py-2 small" role="alert">
                        <i class="bi bi-exclamation-circle-fill mt-1" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($thong_bao, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="dang_nhap.php">
                    <div class="mb-3">
                        <label class="form-label" for="ten_dang_nhap">Tên đăng nhập</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 login-input-icon"><i class="bi bi-person" aria-hidden="true"></i></span>
                            <input class="form-control border-start-0 ps-0" id="ten_dang_nhap" type="text" name="ten_dang_nhap" placeholder="Nhập tên đăng nhập" autocomplete="username" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="mat_khau">Mật khẩu</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 login-input-icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
                            <input class="form-control border-start-0 border-end-0 ps-0" id="mat_khau" type="password" name="mat_khau" placeholder="Nhập mật khẩu" autocomplete="current-password" required>
                            <button class="btn password-toggle" type="button" id="togglePassword" aria-label="Hiện mật khẩu" aria-controls="mat_khau">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mb-4 login-links">
                        <a href="quen_mat_khau.php">Quên mật khẩu?</a>
                    </div>

                    <button class="btn btn-primary w-100 login-submit" type="submit">
                        Đăng nhập <i class="bi bi-arrow-right-short ms-1" aria-hidden="true"></i>
                    </button>

                    <p class="text-center mt-4 mb-0 login-links">
                        Chưa có tài khoản?
                        <a href="dang_ky.php">Đăng ký ngay</a>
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
        document.getElementById("togglePassword").addEventListener("click", function () {
            const passwordInput = document.getElementById("mat_khau");
            const isPasswordHidden = passwordInput.type === "password";

            passwordInput.type = isPasswordHidden ? "text" : "password";
            this.setAttribute("aria-label", isPasswordHidden ? "Ẩn mật khẩu" : "Hiện mật khẩu");
            this.innerHTML = isPasswordHidden
                ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
                : '<i class="bi bi-eye" aria-hidden="true"></i>';
        });
    </script>
</body>
</html>
