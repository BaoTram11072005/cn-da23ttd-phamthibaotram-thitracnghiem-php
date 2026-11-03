<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Hướng dẫn sử dụng dự kiến cho học sinh, giáo viên và quản trị viên trên hệ thống thi trắc nghiệm THPT.">
    <title>Hướng dẫn | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
    <style>
        main section[aria-labelledby="studentGuideTitle"] .feature-card p {
            font-size: inherit;
            font-weight: 400;
            line-height: 1.5;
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
                    <li class="nav-item"><a class="nav-link active" href="huong_dan.php" aria-current="page">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <div class="account-actions">
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_ky.php"><i class="bi bi-people-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container py-4">
        <nav aria-label="Điều hướng phân cấp">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
                <li class="breadcrumb-item active" aria-current="page">Hướng dẫn</li>
            </ol>
        </nav>

        <section class="content-panel mb-3" aria-labelledby="guideTitle">
            <div class="panel-heading">
                <h1 id="guideTitle" class="h5 mb-0"><i class="bi bi-compass-fill" aria-hidden="true"></i> HƯỚNG DẪN SỬ DỤNG</h1>
                <a href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về trang chủ</a>
            </div>
            <p class="text-secondary mb-0">Trang hướng dẫn cung cấp các bước sử dụng hệ thống thi trắc nghiệm trực tuyến dành cho học sinh và giáo viên, giúp người dùng dễ dàng đăng nhập, tham gia kỳ thi và quản lý hoạt động kiểm tra.</p>
        </section>

        <section class="content-panel mb-3" aria-labelledby="studentGuideTitle">
            <div class="panel-heading">
                <h2 id="studentGuideTitle"><i class="bi bi-backpack-fill" aria-hidden="true"></i> HƯỚNG DẪN DÀNH CHO HỌC SINH</h2>
            </div>
            <ol class="row g-3 list-unstyled mb-0">
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon blue" aria-hidden="true"><span class="fw-bold">1</span></span>
                        <div><h3><i class="bi bi-person-plus me-1 text-primary" aria-hidden="true"></i>Đăng ký tài khoản</h3><p>Tạo tài khoản học sinh, chọn lớp chính xác để hệ thống hiển thị các kỳ thi được phân công. <a href="dang_ky.php">Đăng ký</a>.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon green" aria-hidden="true"><span class="fw-bold">2</span></span>
                        <div><h3><i class="bi bi-box-arrow-in-right me-1 text-primary" aria-hidden="true"></i>Đăng nhập vào hệ thống</h3><p>Dùng tên đăng nhập và mật khẩu đã đăng ký. <a href="dang_nhap.php">Đăng nhập</a>.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon purple" aria-hidden="true"><span class="fw-bold">3</span></span>
                        <div><h3><i class="bi bi-journals me-1 text-primary" aria-hidden="true"></i>Chọn môn học hoặc kỳ thi</h3><p>Chọn kỳ thi đang mở được phân công cho lớp của bạn; có thể xem <a href="mon_hoc.php">môn học</a> và <a href="ky_thi.php">lịch thi công khai</a>.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon orange" aria-hidden="true"><span class="fw-bold">4</span></span>
                        <div><h3><i class="bi bi-card-text me-1 text-primary" aria-hidden="true"></i>Đọc hướng dẫn và quy định</h3><p>Trước khi bắt đầu, kiểm tra thời gian làm bài, thời hạn nộp và các quy định hiển thị cho kỳ thi.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon pink" aria-hidden="true"><span class="fw-bold">5</span></span>
                        <div><h3><i class="bi bi-check2-square me-1 text-primary" aria-hidden="true"></i>Làm bài và kiểm tra đáp án</h3><p>Chọn đáp án từng câu; câu trả lời được lưu trong lượt làm bài. Rà soát các lựa chọn trước khi nộp.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon blue" aria-hidden="true"><span class="fw-bold">6</span></span>
                        <div><h3><i class="bi bi-send me-1 text-primary" aria-hidden="true"></i>Nộp bài thi</h3><p>Khi hoàn tất, xác nhận nộp bài. Bài cũng được kết thúc khi hết thời gian làm bài theo quy định của kỳ thi.</p></div>
                    </article>
                </li>
                <li class="col-12 col-sm-6 col-lg-4">
                    <article class="feature-card h-100">
                        <span class="feature-icon green" aria-hidden="true"><span class="fw-bold">7</span></span>
                        <div><h3><i class="bi bi-graph-up me-1 text-primary" aria-hidden="true"></i>Xem điểm và kết quả</h3><p>Mở mục Kết quả thi sau khi bài đã được chấm và kết quả được phép công bố.</p></div>
                    </article>
                </li>
            </ol>
        </section>

        <section class="content-panel mb-3" aria-labelledby="teacherGuideTitle">
            <div class="panel-heading">
                <h2 id="teacherGuideTitle"><i class="bi bi-person-workspace" aria-hidden="true"></i> HƯỚNG DẪN DÀNH CHO GIÁO VIÊN</h2>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-person-plus text-primary me-2" aria-hidden="true"></i>Đăng ký và chờ phê duyệt</h3><p class="text-secondary mb-0">Đăng ký tài khoản giáo viên, chọn môn được phân công và chờ Admin phê duyệt trước khi sử dụng khu vực giáo viên. <a href="dang_ky.php">Đăng ký giáo viên</a>.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-box-arrow-in-right text-primary me-2" aria-hidden="true"></i>Đăng nhập</h3><p class="text-secondary mb-0">Sau khi được phê duyệt, đăng nhập bằng tài khoản giáo viên. <a href="dang_nhap.php">Đăng nhập</a>.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-collection text-primary me-2" aria-hidden="true"></i>Quản lý ngân hàng câu hỏi</h3><p class="text-secondary mb-0">Tạo và quản lý câu hỏi trong các môn học đã được phân công.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-file-earmark-plus text-primary me-2" aria-hidden="true"></i>Tạo và quản lý đề thi</h3><p class="text-secondary mb-0">Biên soạn đề thi từ ngân hàng câu hỏi thuộc môn được phân công; chỉnh sửa đề theo quyền được cấp.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-calendar2-check text-primary me-2" aria-hidden="true"></i>Tạo và quản lý kỳ thi</h3><p class="text-secondary mb-0">Tạo hoặc quản lý kỳ thi dựa trên đề thi, lớp áp dụng và quyền được hệ thống cấp.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-bar-chart-line text-primary me-2" aria-hidden="true"></i>Theo dõi kết quả thi</h3><p class="text-secondary mb-0">Xem bài làm và kết quả của học sinh trong các kỳ thi thuộc phạm vi được phép.</p></article></div>
                <div class="col-12 col-md-6 col-lg-4"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-person-vcard text-primary me-2" aria-hidden="true"></i>Quản lý thông tin cá nhân</h3><p class="text-secondary mb-0">Xem và cập nhật thông tin hồ sơ trong mục Hồ sơ cá nhân.</p></article></div>
            </div>
        </section>

        <section class="content-panel" aria-labelledby="adminGuideTitle">
            <div class="panel-heading">
                <h2 id="adminGuideTitle"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i> HƯỚNG DẪN DÀNH CHO QUẢN TRỊ VIÊN</h2>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-6"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-people text-primary me-2" aria-hidden="true"></i>Quản lý tài khoản</h3><p class="text-secondary mb-0">Quản lý tài khoản học sinh, giáo viên và quyền truy cập.</p></article></div>
                <div class="col-12 col-md-6"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-book text-primary me-2" aria-hidden="true"></i>Quản lý môn học, lớp học</h3><p class="text-secondary mb-0">Cập nhật danh mục môn học và thông tin lớp học.</p></article></div>
                <div class="col-12 col-md-6"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-person-lock text-primary me-2" aria-hidden="true"></i>Phân quyền người dùng</h3><p class="text-secondary mb-0">Thiết lập quyền phù hợp với vai trò của từng tài khoản.</p></article></div>
                <div class="col-12 col-md-6"><article class="h-100 rounded border p-3"><h3 class="h6 fw-bold"><i class="bi bi-clipboard-data text-primary me-2" aria-hidden="true"></i>Quản lý kỳ thi, thống kê</h3><p class="text-secondary mb-0">Theo dõi kỳ thi và xem số liệu tổng hợp.</p></article></div>
            </div>
        </section>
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
            <div class="footer-links"><a href="gioi_thieu.php">Giới thiệu</a><a href="ky_thi.php">Kỳ thi</a><a href="mon_hoc.php">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
