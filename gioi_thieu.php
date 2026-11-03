<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Tìm hiểu về hệ thống thi trắc nghiệm trực tuyến dành cho học sinh THPT.">
    <title>Giới thiệu | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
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
                    <li class="nav-item"><a class="nav-link active" href="gioi_thieu.php" aria-current="page">Giới thiệu</a></li>
                    <li class="nav-item"><a class="nav-link" href="ky_thi.php">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <div class="account-actions">
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_nhap.php"><i class="bi bi-people-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container py-4">
        <nav aria-label="Điều hướng phân cấp">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
                <li class="breadcrumb-item active" aria-current="page">Giới thiệu</li>
            </ol>
        </nav>

        <section class="content-panel mb-3 p-4 p-md-5" aria-labelledby="aboutPageTitle">
            <div class="row align-items-center g-4">
                <div class="col-12 col-lg-8">
                    <span class="eyebrow d-block">NỀN TẢNG HỌC TẬP TRỰC TUYẾN</span>
                    <h1 id="aboutPageTitle" class="h3 fw-bold mb-3">GIỚI THIỆU HỆ THỐNG</h1>
                    <p class="text-secondary mb-0">
                        Hệ thống thi trắc nghiệm trực tuyến được định hướng xây dựng để hỗ trợ nhà trường tổ chức
                        hoạt động ôn tập và kiểm tra trên môi trường số. Website hướng tới trải nghiệm thuận tiện,
                        rõ ràng cho học sinh, giáo viên và cán bộ quản lý.
                    </p>
                </div>
                <div class="col-12 col-lg-4">
                    <figure class="mb-0 text-center">
                        <img
                            class="img-fluid rounded-3 shadow-sm"
                            src="tai_nguyen/hinh_anh/truong-thpt-cau-ngang-a.png"
                            alt="Trường THPT Cầu Ngang A"
                            style="display: block; width: 100%; height: auto;"
                        >
                        <figcaption class="small text-secondary mt-2">Trường THPT Cầu Ngang A</figcaption>
                    </figure>
                </div>
            </div>
        </section>

        <section class="content-panel mb-3" aria-labelledby="purposeTitle">
            <div class="panel-heading">
                <h2 id="purposeTitle"><i class="bi bi-bullseye" aria-hidden="true"></i> MỤC TIÊU XÂY DỰNG</h2>
            </div>
            <p class="text-secondary mb-0">
                Từng bước xây dựng một không gian thi và ôn tập trực tuyến phù hợp với môi trường trường học Việt Nam;
                hỗ trợ quản lý kỳ thi, tiếp cận bài kiểm tra thuận tiện và theo dõi kết quả học tập minh bạch.
            </p>
        </section>

        <section class="content-panel mb-3" aria-labelledby="featuresTitle">
            <div class="panel-heading">
                <h2 id="featuresTitle"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i> CÁC CHỨC NĂNG CHÍNH</h2>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-6 col-lg-3">
                    <article class="feature-card h-100">
                        <span class="feature-icon blue"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
                        <div><h3>Kỳ thi trực tuyến</h3><p>Tổ chức và tham gia các kỳ thi theo môn học, khối lớp.</p></div>
                    </article>
                </div>
                <div class="col-12 col-md-6 col-lg-3">
                    <article class="feature-card h-100">
                        <span class="feature-icon green"><i class="bi bi-question-circle-fill" aria-hidden="true"></i></span>
                        <div><h3>Ngân hàng câu hỏi</h3><p>Hỗ trợ quản lý câu hỏi phục vụ ôn tập và kiểm tra.</p></div>
                    </article>
                </div>
                <div class="col-12 col-md-6 col-lg-3">
                    <article class="feature-card h-100">
                        <span class="feature-icon purple"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>
                        <div><h3>Kết quả học tập</h3><p>Định hướng cung cấp thông tin kết quả và tiến độ làm bài.</p></div>
                    </article>
                </div>
                <div class="col-12 col-md-6 col-lg-3">
                    <article class="feature-card h-100">
                        <span class="feature-icon orange"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                        <div><h3>Quản lý người dùng</h3><p>Phân chia khu vực sử dụng theo vai trò trong nhà trường.</p></div>
                    </article>
                </div>
            </div>
        </section>

        <section class="content-panel mb-3" aria-labelledby="usersTitle">
            <div class="panel-heading">
                <h2 id="usersTitle"><i class="bi bi-person-badge-fill" aria-hidden="true"></i> ĐỐI TƯỢNG SỬ DỤNG</h2>
            </div>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <article class="h-100 rounded border p-3">
                        <h3 class="h6 fw-bold"><i class="bi bi-shield-lock-fill text-primary me-2" aria-hidden="true"></i>Quản trị viên</h3>
                        <p class="text-secondary mb-0">Định hướng quản lý tài khoản, môn học, kỳ thi và hoạt động chung của hệ thống.</p>
                    </article>
                </div>
                <div class="col-12 col-md-4">
                    <article class="h-100 rounded border p-3">
                        <h3 class="h6 fw-bold"><i class="bi bi-person-workspace text-primary me-2" aria-hidden="true"></i>Giáo viên</h3>
                        <p class="text-secondary mb-0">Hỗ trợ chuẩn bị nội dung kiểm tra và theo dõi tình hình học tập của học sinh.</p>
                    </article>
                </div>
                <div class="col-12 col-md-4">
                    <article class="h-100 rounded border p-3">
                        <h3 class="h6 fw-bold"><i class="bi bi-backpack-fill text-primary me-2" aria-hidden="true"></i>Học sinh</h3>
                        <p class="text-secondary mb-0">Tiếp cận kỳ thi, làm bài và xem kết quả học tập khi các chức năng được triển khai.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="content-panel" aria-labelledby="benefitsTitle">
            <div class="panel-heading">
                <h2 id="benefitsTitle"><i class="bi bi-stars" aria-hidden="true"></i> LỢI ÍCH TRONG HỌC TẬP VÀ KIỂM TRA</h2>
            </div>
            <ul class="list-unstyled text-secondary mb-0">
                <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Tạo thêm cơ hội ôn tập và tiếp cận bài kiểm tra thuận tiện.</li>
                <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Hỗ trợ giáo viên và nhà trường tổ chức, quản lý hoạt động đánh giá.</li>
                <li><i class="bi bi-check-circle-fill text-success me-2" aria-hidden="true"></i>Góp phần giúp học sinh chủ động theo dõi quá trình học tập.</li>
            </ul>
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
            <div class="footer-links"><a href="index.php#gioi-thieu">Giới thiệu</a><a href="ky_thi.php">Kỳ thi</a><a href="mon_hoc.php">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
