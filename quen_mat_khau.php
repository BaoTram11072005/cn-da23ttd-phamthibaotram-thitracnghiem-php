<?php
// Trang hướng dẫn "Quên mật khẩu": không truy vấn CSDL và không hỏi thông tin đăng nhập,
// nên không thể dò được sự tồn tại của bất kỳ tài khoản nào qua trang này.
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Hướng dẫn đặt lại mật khẩu có hỗ trợ của quản trị viên cho hệ thống thi trắc nghiệm trực tuyến.">
    <meta name="robots" content="noindex">
    <title>Quên mật khẩu | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .recover-main {
            flex: 1;
            padding-top: 44px;
            padding-bottom: 54px;
        }

        .recover-card {
            width: min(100%, 860px);
            margin: 0 auto;
            border: 1px solid #e5edf8;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 18px 50px rgba(26, 70, 132, .12);
            overflow: hidden;
        }

        .recover-hero {
            padding: 34px clamp(22px, 4vw, 44px);
            background: linear-gradient(145deg, rgba(13, 81, 172, .95), rgba(8, 120, 249, .82));
            color: #fff;
        }

        .recover-hero .eyebrow {
            display: inline-block;
            color: #d7eaff;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .recover-hero h1 {
            margin: 10px 0 8px;
            font-size: clamp(24px, 3vw, 32px);
            font-weight: 800;
            line-height: 1.25;
        }

        .recover-hero p {
            margin: 0;
            max-width: 640px;
            color: rgba(255, 255, 255, .88);
            line-height: 1.7;
        }

        .recover-body {
            padding: 30px clamp(22px, 4vw, 44px) 34px;
        }

        .recover-step {
            display: flex;
            gap: 16px;
            padding: 16px 0;
            border-bottom: 1px dashed #e5edf8;
        }

        .recover-step:last-of-type {
            border-bottom: 0;
        }

        .recover-step-num {
            display: grid;
            flex: 0 0 auto;
            width: 40px;
            height: 40px;
            place-items: center;
            border-radius: 12px;
            background: #eaf3ff;
            color: #0d51ac;
            font-weight: 800;
        }

        .recover-step h2 {
            margin: 2px 0 6px;
            font-size: 16px;
            font-weight: 700;
            color: #23395e;
        }

        .recover-step p {
            margin: 0;
            color: #5a6b88;
            font-size: 14px;
            line-height: 1.7;
        }

        .recover-note {
            margin-top: 22px;
            padding: 14px 16px;
            border: 1px solid #ffe1a8;
            border-radius: 12px;
            background: #fff8e8;
            color: #6b4d10;
            font-size: 13px;
            line-height: 1.7;
        }

        .recover-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 26px;
        }

        .recover-actions .btn {
            min-height: 46px;
            padding-inline: 22px;
            border-radius: 9px;
            font-weight: 700;
            font-size: 14px;
        }

        @media (max-width: 575.98px) {
            .recover-main {
                padding-top: 24px;
                padding-bottom: 32px;
            }

            .recover-step {
                gap: 12px;
            }

            .recover-actions .btn {
                flex: 1 1 100%;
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

    <main class="container page-container recover-main">
        <div class="recover-card">
            <section class="recover-hero">
                <span class="eyebrow">HỖ TRỢ TÀI KHOẢN</span>
                <h1>Quên mật khẩu?</h1>
                <p>Nhà trường không gửi mật khẩu qua email. Quản trị viên sẽ xác minh danh tính của bạn rồi cấp một <strong>mã khôi phục 8 chữ số</strong> dùng một lần. Bạn tự đặt mật khẩu mới trên trang bảo mật — không ai khác biết được mật khẩu đó.</p>
            </section>

            <section class="recover-body" aria-live="polite">
                <div class="recover-step">
                    <div class="recover-step-num" aria-hidden="true">1</div>
                    <div>
                        <h2>Gặp trực tiếp giáo viên chủ nhiệm hoặc quản trị viên</h2>
                        <p>Học sinh mang theo thẻ học sinh hoặc nhờ giáo viên chủ nhiệm xác nhận (họ tên, lớp, ngày sinh). Giáo viên liên hệ văn phòng nhà trường. Đây là bước xác minh danh tính, hệ thống không tự làm thay được.</p>
                    </div>
                </div>

                <div class="recover-step">
                    <div class="recover-step-num" aria-hidden="true">2</div>
                    <div>
                        <h2>Nhận mã khôi phục 8 chữ số</h2>
                        <p>Sau khi xác minh, quản trị viên cấp cho bạn một mã gồm 8 chữ số. Mã chỉ hiện ra một lần trên màn hình của quản trị viên, có hiệu lực <strong>30 phút</strong> và chỉ dùng được <strong>đúng một lần</strong>.</p>
                    </div>
                </div>

                <div class="recover-step">
                    <div class="recover-step-num" aria-hidden="true">3</div>
                    <div>
                        <h2>Tự đặt mật khẩu mới</h2>
                        <p>Bấm nút bên dưới, nhập tên đăng nhập, mã khôi phục và mật khẩu mới. Mật khẩu mới cần từ 8 đến 72 ký tự, có chữ hoa, chữ thường và chữ số. Xong, bạn quay lại đăng nhập bằng mật khẩu vừa đặt.</p>
                    </div>
                </div>

                <div class="recover-note">
                    <i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>
                    Nhà trường <strong>không bao giờ hỏi mật khẩu của bạn</strong> qua email, tin nhắn hay điện thoại. Mã khôi phục chỉ được cấp sau khi bạn được xác minh trực tiếp. Nếu bạn là <strong>quản trị viên</strong> của hệ thống, vui lòng liên hệ bộ phận kỹ thuật để xử lý theo quy trình riêng — trang này không hỗ trợ đặt lại mật khẩu quản trị.
                </div>

                <div class="recover-actions">
                    <a class="btn btn-primary" href="dat_lai_mat_khau.php"><i class="bi bi-key-fill me-1" aria-hidden="true"></i>Tôi đã có mã khôi phục</a>
                    <a class="btn btn-outline-primary" href="dang_nhap.php"><i class="bi bi-arrow-left-short me-1" aria-hidden="true"></i>Quay lại đăng nhập</a>
                    <a class="btn btn-outline-secondary" href="lien_he.php"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>Liên hệ nhà trường</a>
                </div>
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
</body>
</html>
