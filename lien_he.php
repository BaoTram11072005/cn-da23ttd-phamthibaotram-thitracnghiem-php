<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_post_string = static function (string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : "";
};
$format_datetime = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

if (
    !isset($_SESSION["csrf_lien_he"])
    || !is_string($_SESSION["csrf_lien_he"])
    || preg_match("/\\A[a-f0-9]{64}\\z/", $_SESSION["csrf_lien_he"]) !== 1
) {
    $_SESSION["csrf_lien_he"] = bin2hex(random_bytes(32));
}

$form_data = [
    "name" => "",
    "email" => "",
    "role" => "",
    "subject" => "",
    "message" => "",
];
$form_status = $_SESSION["lien_he_form_status"] ?? "";
$form_message = $_SESSION["lien_he_form_message"] ?? "";
$form_tracking_code = $_SESSION["lien_he_form_tracking_code"] ?? "";
$lookup_notice = $_SESSION["lien_he_lookup_notice"] ?? "";
$lookup_notice_type = $_SESSION["lien_he_lookup_notice_type"] ?? "info";
$lookup_result = $_SESSION["lien_he_lookup_result"] ?? null;
unset(
    $_SESSION["lien_he_form_status"],
    $_SESSION["lien_he_form_message"],
    $_SESSION["lien_he_form_tracking_code"],
    $_SESSION["lien_he_lookup_notice"],
    $_SESSION["lien_he_lookup_notice_type"],
    $_SESSION["lien_he_lookup_result"]
);
if (!is_string($form_tracking_code) || preg_match("/\A[a-f0-9]{32}\z/", $form_tracking_code) !== 1) {
    $form_tracking_code = "";
}
if (!is_string($lookup_notice)) {
    $lookup_notice = "";
}
if (!in_array($lookup_notice_type, ["success", "danger", "warning", "info"], true)) {
    $lookup_notice_type = "info";
}
if (
    !is_array($lookup_result)
    || !isset(
        $lookup_result["tieu_de"],
        $lookup_result["ngay_gui"],
        $lookup_result["trang_thai"]
    )
) {
    $lookup_result = null;
}
if (isset($_SESSION["lien_he_form_data"]) && is_array($_SESSION["lien_he_form_data"])) {
    foreach ($form_data as $key => $_) {
        if (isset($_SESSION["lien_he_form_data"][$key]) && is_string($_SESSION["lien_he_form_data"][$key])) {
            $form_data[$key] = $_SESSION["lien_he_form_data"][$key];
        }
    }
    unset($_SESSION["lien_he_form_data"]);
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $hanh_dong = $read_post_string("hanh_dong");
    $token_gui_len = $_POST["csrf_token"] ?? "";
    if (!is_string($token_gui_len) || !hash_equals($_SESSION["csrf_lien_he"], $token_gui_len)) {
        if ($hanh_dong === "tra_cuu") {
            $_SESSION["lien_he_lookup_notice_type"] = "danger";
            $_SESSION["lien_he_lookup_notice"] = "Phiên tra cứu không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
        } else {
            unset($_SESSION["lien_he_form_tracking_code"]);
            $_SESSION["lien_he_form_status"] = "danger";
            $_SESSION["lien_he_form_message"] = "Phiên gửi biểu mẫu không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.";
        }
        header("Location: lien_he.php");
        exit;
    }

    if ($hanh_dong === "tra_cuu") {
        $client_ip = $_SERVER["REMOTE_ADDR"] ?? "";
        $rate_limit_allowed = false;
        $rate_limit_directory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . "thi_trac_nghiem_contact_lookup";
        $document_root = isset($_SERVER["DOCUMENT_ROOT"])
            ? realpath((string) $_SERVER["DOCUMENT_ROOT"])
            : false;
        $temporary_root = realpath(sys_get_temp_dir());
        $temporary_is_public = false;
        if ($document_root !== false && $temporary_root !== false) {
            $document_root = rtrim($document_root, DIRECTORY_SEPARATOR);
            $temporary_root = rtrim($temporary_root, DIRECTORY_SEPARATOR);
            $temporary_is_public = strncasecmp($temporary_root, $document_root, strlen($document_root)) === 0
                && (
                    strlen($temporary_root) === strlen($document_root)
                    || substr($temporary_root, strlen($document_root), 1) === DIRECTORY_SEPARATOR
                );
        }

        if (
            filter_var($client_ip, FILTER_VALIDATE_IP) === false
            || $temporary_is_public
            || (!is_dir($rate_limit_directory)
                && !@mkdir($rate_limit_directory, 0700, true)
                && !is_dir($rate_limit_directory))
        ) {
            error_log("Contact lookup rate limiter unavailable.");
        } else {
            $rate_file = $rate_limit_directory . DIRECTORY_SEPARATOR
                . hash("sha256", $client_ip) . ".json";
            $rate_handle = @fopen($rate_file, "c+");
            if ($rate_handle === false) {
                error_log("Contact lookup rate limiter unavailable.");
            } elseif (!flock($rate_handle, LOCK_EX)) {
                fclose($rate_handle);
                error_log("Contact lookup rate limiter unavailable.");
            } else {
                rewind($rate_handle);
                $rate_contents = stream_get_contents($rate_handle);
                $rate_data = is_string($rate_contents) && $rate_contents !== ""
                    ? json_decode($rate_contents, true)
                    : [];
                $rate_data_valid = is_array($rate_data) && count($rate_data) <= 100;
                if (!is_string($rate_contents) || ($rate_contents !== "" && !$rate_data_valid)) {
                    error_log("Contact lookup rate limiter state is invalid.");
                } else {
                    $now = time();
                    $attempts = array_values(array_filter(
                        $rate_data_valid ? $rate_data : [],
                        static fn ($timestamp): bool =>
                            is_int($timestamp) && $timestamp > $now - 900 && $timestamp <= $now
                    ));
                    if (count($attempts) < 5) {
                        $attempts[] = $now;
                        $encoded_attempts = json_encode($attempts);
                        rewind($rate_handle);
                        if (
                            is_string($encoded_attempts)
                            && ftruncate($rate_handle, 0)
                            && fwrite($rate_handle, $encoded_attempts) === strlen($encoded_attempts)
                            && fflush($rate_handle)
                        ) {
                            @chmod($rate_file, 0600);
                            $rate_limit_allowed = true;
                        } else {
                            error_log("Contact lookup rate limiter unavailable.");
                        }
                    }
                }
                flock($rate_handle, LOCK_UN);
                fclose($rate_handle);
            }
        }

        if (!$rate_limit_allowed) {
            $_SESSION["lien_he_lookup_notice_type"] = "warning";
            $_SESSION["lien_he_lookup_notice"] = "Bạn đã tra cứu quá nhiều lần hoặc hệ thống tra cứu tạm thời không khả dụng. Vui lòng thử lại sau.";
            unset($_SESSION["lien_he_lookup_result"]);
            header("Location: lien_he.php");
            exit;
        }

        $tracking_code = strtolower($read_post_string("ma_tra_cuu"));
        $lookup_email = strtolower($read_post_string("email_tra_cuu"));
        if (
            preg_match("/\A[a-f0-9]{32}\z/", $tracking_code) !== 1
            || mb_strlen($lookup_email, "UTF-8") > 254
            || filter_var($lookup_email, FILTER_VALIDATE_EMAIL) === false
        ) {
            $_SESSION["lien_he_lookup_notice_type"] = "danger";
            $_SESSION["lien_he_lookup_notice"] = "Không tìm thấy yêu cầu phù hợp với thông tin đã nhập.";
            unset($_SESSION["lien_he_lookup_result"]);
            header("Location: lien_he.php");
            exit;
        }

        try {
            require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";
            $stmt = $conn->prepare(
                "SELECT tieu_de, ngay_gui, trang_thai, noi_dung_phan_hoi, ngay_phan_hoi
                 FROM lien_he
                 WHERE ma_tra_cuu = :ma_tra_cuu
                   AND LOWER(email) = :email
                 LIMIT 1"
            );
            $stmt->execute([
                "ma_tra_cuu" => $tracking_code,
                "email" => $lookup_email,
            ]);
            $lookup_result = $stmt->fetch();
            if ($lookup_result) {
                $_SESSION["lien_he_lookup_notice_type"] = "success";
                $_SESSION["lien_he_lookup_notice"] = "Đã tìm thấy yêu cầu hỗ trợ của bạn.";
                $_SESSION["lien_he_lookup_result"] = $lookup_result;
            } else {
                $_SESSION["lien_he_lookup_notice_type"] = "danger";
                $_SESSION["lien_he_lookup_notice"] = "Không tìm thấy yêu cầu phù hợp với thông tin đã nhập.";
                unset($_SESSION["lien_he_lookup_result"]);
            }
        } catch (PDOException $e) {
            error_log("Contact request lookup failed.");
            $_SESSION["lien_he_lookup_notice_type"] = "danger";
            $_SESSION["lien_he_lookup_notice"] = "Chưa thể tra cứu yêu cầu lúc này. Vui lòng thử lại sau.";
            unset($_SESSION["lien_he_lookup_result"]);
        }
        header("Location: lien_he.php");
        exit;
    }

    if ($hanh_dong !== "gui_yeu_cau") {
        $_SESSION["lien_he_form_status"] = "danger";
        $_SESSION["lien_he_form_message"] = "Thao tác không hợp lệ. Vui lòng thử lại.";
        header("Location: lien_he.php");
        exit;
    }

    $form_data = [
        "name" => $read_post_string("name"),
        "email" => $read_post_string("email"),
        "role" => $read_post_string("role"),
        "subject" => $read_post_string("subject"),
        "message" => $read_post_string("message"),
    ];
    $errors = [];
    $valid_roles = ["student", "teacher", "other"];
    $lengths = [
        "name" => 150,
        "email" => 254,
        "subject" => 255,
        "message" => 10000,
    ];

    foreach (["name", "email", "role", "subject", "message"] as $required_field) {
        if ($form_data[$required_field] === "") {
            $errors[] = "Vui lòng điền đầy đủ các trường bắt buộc.";
            break;
        }
    }
    if ($form_data["email"] !== "" && filter_var($form_data["email"], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = "Địa chỉ email không hợp lệ.";
    }
    if ($form_data["role"] !== "" && !in_array($form_data["role"], $valid_roles, true)) {
        $errors[] = "Vui lòng chọn vai trò hợp lệ.";
    }
    foreach ($lengths as $field => $maximum) {
        if (mb_strlen($form_data[$field], "UTF-8") > $maximum) {
            $field_names = [
                "name" => "Họ và tên",
                "email" => "Email",
                "subject" => "Tiêu đề",
                "message" => "Nội dung",
            ];
            $errors[] = $field_names[$field] . " không được vượt quá " . number_format($maximum, 0, ",", ".") . " ký tự.";
        }
    }

    if ($errors) {
        unset($_SESSION["lien_he_form_tracking_code"]);
        foreach ($lengths as $field => $maximum) {
            if (mb_strlen($form_data[$field], "UTF-8") > $maximum) {
                $form_data[$field] = "";
            }
        }
        if (!in_array($form_data["role"], $valid_roles, true)) {
            $form_data["role"] = "";
        }
        $_SESSION["lien_he_form_data"] = $form_data;
        $_SESSION["lien_he_form_status"] = "danger";
        $_SESSION["lien_he_form_message"] = implode(" ", array_unique($errors));
    } else {
        try {
            require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";
            $stmt = $conn->prepare(
                "INSERT INTO lien_he
                    (ho_ten, email, vai_tro, tieu_de, noi_dung, trang_thai, ma_tra_cuu)
                 VALUES
                    (:ho_ten, :email, :vai_tro, :tieu_de, :noi_dung, 'moi', :ma_tra_cuu)"
            );
            $saved = false;
            $tracking_code = "";
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $tracking_code = bin2hex(random_bytes(16));
                try {
                    $stmt->execute([
                        "ho_ten" => $form_data["name"],
                        "email" => $form_data["email"],
                        "vai_tro" => $form_data["role"],
                        "tieu_de" => $form_data["subject"],
                        "noi_dung" => $form_data["message"],
                        "ma_tra_cuu" => $tracking_code,
                    ]);
                    $saved = true;
                    break;
                } catch (PDOException $e) {
                    $mysql_error_code = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
                    if ($mysql_error_code !== 1062) {
                        throw $e;
                    }
                }
            }

            if (!$saved) {
                unset($_SESSION["lien_he_form_tracking_code"]);
                $_SESSION["lien_he_form_data"] = $form_data;
                $_SESSION["lien_he_form_status"] = "danger";
                $_SESSION["lien_he_form_message"] = "Chưa thể tạo mã tra cứu duy nhất lúc này. Vui lòng thử gửi lại sau.";
            } else {
                $_SESSION["lien_he_form_tracking_code"] = $tracking_code;
                $_SESSION["lien_he_form_status"] = "success";
                $_SESSION["lien_he_form_message"] = "Yêu cầu hỗ trợ đã được gửi thành công.";
            }
        } catch (PDOException $e) {
            error_log("Contact request save failed.");
            unset($_SESSION["lien_he_form_tracking_code"]);
            $_SESSION["lien_he_form_data"] = $form_data;
            $_SESSION["lien_he_form_status"] = "danger";
            $_SESSION["lien_he_form_message"] = "Chưa thể gửi yêu cầu hỗ trợ lúc này. Vui lòng thử lại sau.";
        }
    }

    header("Location: lien_he.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Thông tin liên hệ và hỗ trợ của hệ thống thi trắc nghiệm trực tuyến THPT.">
    <title>Liên hệ &amp; Hỗ trợ | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
                    <li class="nav-item"><a class="nav-link" href="gioi_thieu.php">Giới thiệu</a></li>
                    <li class="nav-item"><a class="nav-link" href="ky_thi.php">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link active" href="lien_he.php" aria-current="page">Liên hệ</a></li>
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
                <li class="breadcrumb-item active" aria-current="page">Liên hệ</li>
            </ol>
        </nav>

        <section class="content-panel mb-3" aria-labelledby="contactPageTitle">
            <div class="panel-heading">
                <h1 id="contactPageTitle" class="h5 mb-0"><i class="bi bi-headset" aria-hidden="true"></i> LIÊN HỆ &amp; HỖ TRỢ</h1>
                <a href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về trang chủ</a>
            </div>
            <p class="text-secondary mb-0">Nếu bạn gặp khó khăn trong quá trình sử dụng hệ thống, hãy liên hệ với bộ phận hỗ trợ để được giải đáp.</p>
        </section>

        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-5">
                <section class="content-panel h-100" aria-labelledby="supportInfoTitle">
                    <div class="panel-heading">
                        <h2 id="supportInfoTitle"><i class="bi bi-info-circle-fill" aria-hidden="true"></i> THÔNG TIN HỖ TRỢ</h2>
                    </div>
                    <ul class="list-unstyled mb-3">
                        <li class="d-flex align-items-start gap-3 border-bottom py-3">
                            <i class="bi bi-envelope-fill text-primary fs-5" aria-hidden="true"></i>
                            <div>
                                <h3 class="h6 fw-bold mb-1">Email hỗ trợ</h3>
                                <p class="text-secondary mb-0">hotro@thitracnghiem.example</p>
                                <small class="text-secondary">Email minh họa – chưa hỗ trợ nhận thư.</small>
                            </div>
                        </li>
                        <li class="d-flex align-items-start gap-3 border-bottom py-3">
                            <i class="bi bi-telephone-fill text-primary fs-5" aria-hidden="true"></i>
                            <div>
                                <h3 class="h6 fw-bold mb-1">Hotline hỗ trợ</h3>
                                <p class="text-secondary mb-0">0000 1111 2222</p>
                                <small class="text-secondary">Số điện thoại minh họa – không hỗ trợ cuộc gọi.</small>
                            </div>
                        </li>
                        <li class="d-flex align-items-start gap-3 border-bottom py-3">
                            <i class="bi bi-geo-alt-fill text-primary fs-5" aria-hidden="true"></i>
                            <div><h3 class="h6 fw-bold mb-1">Đơn vị quản lý</h3><p class="text-secondary mb-0">Ban quản trị hệ thống thi trắc nghiệm trực tuyến</p></div>
                        </li>
                        <li class="d-flex align-items-start gap-3 py-3">
                            <i class="bi bi-clock-fill text-primary fs-5" aria-hidden="true"></i>
                            <div><h3 class="h6 fw-bold mb-1">Hình thức hỗ trợ</h3><p class="text-secondary mb-0">Gửi yêu cầu trực tuyến và tra cứu phản hồi trên website</p></div>
                        </li>
                    </ul>
                    <div class="alert alert-primary mb-0" role="note">
                        <i class="bi bi-info-circle me-2" aria-hidden="true"></i>Gửi yêu cầu qua biểu mẫu hỗ trợ để bộ phận quản trị tiếp nhận. Sau khi gửi, hãy lưu mã tra cứu và dùng mã cùng email đã đăng ký để theo dõi trạng thái, phản hồi. Với vấn đề về tài khoản hoặc kỳ thi, bạn cũng có thể liên hệ giáo viên phụ trách.
                    </div>
                </section>
            </div>

            <div class="col-12 col-lg-7">
                <section class="content-panel h-100" aria-labelledby="contactFormTitle">
                    <div class="panel-heading">
                        <h2 id="contactFormTitle"><i class="bi bi-send-fill" aria-hidden="true"></i> GỬI YÊU CẦU HỖ TRỢ</h2>
                    </div>
                    <p class="text-secondary small">Các trường có dấu <span class="text-danger">*</span> là bắt buộc.</p>
                    <?php if (is_string($form_message) && $form_message !== ""): ?>
                        <div class="alert alert-<?= $form_status === "success" ? "success" : "danger" ?> small" role="<?= $form_status === "success" ? "status" : "alert" ?>">
                            <?= $escape($form_message) ?>
                            <?php if ($form_status === "success" && $form_tracking_code !== ""): ?>
                                <div class="mt-3">
                                    <label class="form-label fw-semibold mb-1" for="contactTrackingCode">Mã tra cứu yêu cầu</label>
                                    <div class="input-group">
                                        <input class="form-control font-monospace fw-bold" id="contactTrackingCode" type="text" value="<?= $escape($form_tracking_code) ?>" readonly>
                                        <button class="btn btn-outline-success" id="copyTrackingCode" type="button"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Sao chép mã</button>
                                    </div>
                                    <p class="small mb-0 mt-2">Hãy lưu mã này để tra cứu trạng thái và phản hồi sau này. Mã chỉ hiển thị một lần; không chia sẻ mã này với người khác.</p>
                                    <span class="visually-hidden" id="copyTrackingStatus" aria-live="polite"></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <form method="post" action="lien_he.php" aria-describedby="contactFormStatus">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_lien_he"]) ?>">
                        <input type="hidden" name="hanh_dong" value="gui_yeu_cau">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="contactName" class="form-label fw-semibold">Họ và tên <span class="text-danger">*</span></label>
                                <input id="contactName" name="name" class="form-control" type="text" autocomplete="name" maxlength="150" value="<?= $escape($form_data["name"]) ?>" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="contactEmail" class="form-label fw-semibold">Địa chỉ email <span class="text-danger">*</span></label>
                                <input id="contactEmail" name="email" class="form-control" type="email" autocomplete="email" maxlength="254" value="<?= $escape($form_data["email"]) ?>" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="contactRole" class="form-label fw-semibold">Vai trò <span class="text-danger">*</span></label>
                                <select id="contactRole" name="role" class="form-select" required>
                                    <option value="" disabled <?= $form_data["role"] === "" ? "selected" : "" ?>>Chọn vai trò</option>
                                    <option value="student" <?= $form_data["role"] === "student" ? "selected" : "" ?>>Học sinh</option>
                                    <option value="teacher" <?= $form_data["role"] === "teacher" ? "selected" : "" ?>>Giáo viên</option>
                                    <option value="other" <?= $form_data["role"] === "other" ? "selected" : "" ?>>Khác</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="contactSubject" class="form-label fw-semibold">Tiêu đề liên hệ <span class="text-danger">*</span></label>
                                <input id="contactSubject" name="subject" class="form-control" type="text" maxlength="255" value="<?= $escape($form_data["subject"]) ?>" required>
                            </div>
                            <div class="col-12">
                                <label for="contactMessage" class="form-label fw-semibold">Nội dung cần hỗ trợ <span class="text-danger">*</span></label>
                                <textarea id="contactMessage" name="message" class="form-control" rows="4" maxlength="10000" required><?= $escape($form_data["message"]) ?></textarea>
                            </div>
                            <div class="col-12 d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Gửi liên hệ</button>
                                <p id="contactFormStatus" class="form-text mb-0">Yêu cầu của bạn sẽ được gửi đến bộ phận quản trị để tiếp nhận.</p>
                            </div>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        <section class="content-panel mb-3" aria-labelledby="lookupTitle">
            <div class="panel-heading">
                <h2 id="lookupTitle"><i class="bi bi-search me-1" aria-hidden="true"></i> TRA CỨU YÊU CẦU HỖ TRỢ</h2>
            </div>
            <p class="text-secondary small">Nhập mã tra cứu đã được cấp và đúng email bạn đã dùng khi gửi yêu cầu.</p>
            <?php if ($lookup_notice !== ""): ?>
                <div class="alert alert-<?= $escape($lookup_notice_type) ?> small" role="<?= $lookup_notice_type === "success" ? "status" : "alert" ?>">
                    <?= $escape($lookup_notice) ?>
                </div>
            <?php endif; ?>
            <form method="post" action="lien_he.php" class="row g-3 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_lien_he"]) ?>">
                <input type="hidden" name="hanh_dong" value="tra_cuu">
                <div class="col-12 col-md-5">
                    <label for="lookupTrackingCode" class="form-label fw-semibold">Mã tra cứu yêu cầu</label>
                    <input id="lookupTrackingCode" name="ma_tra_cuu" class="form-control" type="text" minlength="32" maxlength="32" pattern="[A-Fa-f0-9]{32}" autocomplete="off" required>
                </div>
                <div class="col-12 col-md-5">
                    <label for="lookupEmail" class="form-label fw-semibold">Email đã sử dụng khi gửi yêu cầu</label>
                    <input id="lookupEmail" name="email_tra_cuu" class="form-control" type="email" maxlength="254" autocomplete="email" required>
                </div>
                <div class="col-12 col-md-2">
                    <button class="btn btn-primary w-100" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Tra cứu</button>
                </div>
            </form>

            <?php if ($lookup_result !== null): ?>
                <?php
                $lookup_status_labels = [
                    "moi" => "Mới",
                    "dang_xu_ly" => "Đang xử lý",
                    "da_phan_hoi" => "Đã phản hồi",
                    "da_dong" => "Đã đóng",
                ];
                $has_reply = isset($lookup_result["noi_dung_phan_hoi"])
                    && is_string($lookup_result["noi_dung_phan_hoi"])
                    && trim($lookup_result["noi_dung_phan_hoi"]) !== "";
                ?>
                <div class="border rounded-3 p-3 mt-4" aria-label="Kết quả tra cứu">
                    <h3 class="h6 fw-bold mb-3">Thông tin yêu cầu</h3>
                    <dl class="row mb-0">
                        <dt class="col-sm-3">Tiêu đề yêu cầu</dt>
                        <dd class="col-sm-9"><?= $escape($lookup_result["tieu_de"]) ?></dd>
                        <dt class="col-sm-3">Ngày gửi</dt>
                        <dd class="col-sm-9"><?= $escape($format_datetime($lookup_result["ngay_gui"])) ?></dd>
                        <dt class="col-sm-3">Trạng thái</dt>
                        <dd class="col-sm-9"><?= $escape($lookup_status_labels[$lookup_result["trang_thai"]] ?? $lookup_result["trang_thai"]) ?></dd>
                        <dt class="col-sm-3">Nội dung phản hồi</dt>
                        <dd class="col-sm-9">
                            <?php if ($has_reply): ?>
                                <div class="request-content"><?= nl2br($escape($lookup_result["noi_dung_phan_hoi"])) ?></div>
                            <?php else: ?>
                                <span class="text-secondary">Yêu cầu của bạn đang được tiếp nhận hoặc xử lý. Vui lòng kiểm tra lại sau.</span>
                            <?php endif; ?>
                        </dd>
                        <?php if ($has_reply && !empty($lookup_result["ngay_phan_hoi"])): ?>
                            <dt class="col-sm-3">Thời gian phản hồi</dt>
                            <dd class="col-sm-9"><?= $escape($format_datetime($lookup_result["ngay_phan_hoi"])) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            <?php endif; ?>
        </section>

        <section class="content-panel" aria-labelledby="faqTitle">
            <div class="panel-heading">
                <h2 id="faqTitle"><i class="bi bi-question-circle-fill" aria-hidden="true"></i> CÂU HỎI THƯỜNG GẶP</h2>
            </div>
            <div class="accordion" id="contactFaq">
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingOne">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerOne" aria-expanded="false" aria-controls="faqAnswerOne">Làm thế nào để đăng ký tài khoản?</button>
                    </h3>
                    <div id="faqAnswerOne" class="accordion-collapse collapse" aria-labelledby="faqHeadingOne" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Bạn có thể đăng ký tại trang <a href="dang_ky.php">Đăng ký</a>. Đăng ký học sinh cần có lớp học do nhà trường thiết lập. Đăng ký giáo viên có thể phụ thuộc cấu hình hệ thống và tài khoản cần được quản trị viên duyệt.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingTwo">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerTwo" aria-expanded="false" aria-controls="faqAnswerTwo">Tôi phải làm gì khi quên mật khẩu?</button>
                    </h3>
                    <div id="faqAnswerTwo" class="accordion-collapse collapse" aria-labelledby="faqHeadingTwo" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Hệ thống không tự động gửi lại mật khẩu qua email. Bạn mở trang <a href="quen_mat_khau.php">Quên mật khẩu</a> để xem quy trình: gặp giáo viên chủ nhiệm hoặc quản trị viên để được xác minh danh tính trực tiếp, sau đó quản trị viên cấp cho bạn một mã khôi phục 8 chữ số (hiệu lực 30 phút, chỉ dùng một lần). Bạn nhập mã tại trang <a href="dat_lai_mat_khau.php">Đặt lại mật khẩu</a> và tự đặt mật khẩu mới. Nhà trường không bao giờ hỏi mật khẩu của bạn qua email, tin nhắn hay điện thoại.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingThree">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerThree" aria-expanded="false" aria-controls="faqAnswerThree">Làm thế nào để tham gia kỳ thi?</button>
                    </h3>
                    <div id="faqAnswerThree" class="accordion-collapse collapse" aria-labelledby="faqHeadingThree" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Đăng nhập bằng tài khoản học sinh, mở mục <a href="ky_thi.php">Kỳ thi</a> và chọn vào thi khi kỳ thi đang mở. Bạn chỉ có thể tham gia nếu thuộc lớp được áp dụng cho kỳ thi đó.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingFour">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerFour" aria-expanded="false" aria-controls="faqAnswerFour">Khi nào có thể xem kết quả thi?</button>
                    </h3>
                    <div id="faqAnswerFour" class="accordion-collapse collapse" aria-labelledby="faqHeadingFour" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Sau khi đăng nhập, học sinh có thể xem các lượt thi đã nộp và được chấm, cùng điểm số, tại mục <a href="hoc_sinh/ket_qua.php">Kết quả thi</a>.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingFive">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerFive" aria-expanded="false" aria-controls="faqAnswerFive">Tôi cần liên hệ ai khi gặp lỗi trong quá trình làm bài?</button>
                    </h3>
                    <div id="faqAnswerFive" class="accordion-collapse collapse" aria-labelledby="faqHeadingFive" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Gửi mô tả sự cố bằng biểu mẫu hỗ trợ ở phía trên và lưu mã tra cứu được cấp để theo dõi trạng thái hoặc phản hồi. Bạn cũng có thể báo cho giáo viên phụ trách.</div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeadingSix">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswerSix" aria-expanded="false" aria-controls="faqAnswerSix">Làm thế nào để tra cứu yêu cầu hỗ trợ?</button>
                    </h3>
                    <div id="faqAnswerSix" class="accordion-collapse collapse" aria-labelledby="faqHeadingSix" data-bs-parent="#contactFaq">
                        <div class="accordion-body text-secondary">Tại khu vực “Tra cứu yêu cầu hỗ trợ”, nhập mã tra cứu đã lưu sau khi gửi yêu cầu cùng đúng email đã dùng khi đăng ký yêu cầu. Nếu chưa có phản hồi, trạng thái tiếp nhận hoặc xử lý sẽ được hiển thị; hãy kiểm tra lại sau.</div>
                    </div>
                </div>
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

    <?php if ($form_status === "success" && $form_tracking_code !== ""): ?>
        <script>
            document.getElementById("copyTrackingCode").addEventListener("click", function () {
                const codeInput = document.getElementById("contactTrackingCode");
                const status = document.getElementById("copyTrackingStatus");
                const fallbackCopy = function () {
                    codeInput.focus();
                    codeInput.select();
                    const copied = document.execCommand("copy");
                    status.textContent = copied
                        ? "Đã sao chép mã tra cứu."
                        : "Không thể tự sao chép. Hãy chọn và sao chép mã trong ô.";
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(codeInput.value)
                        .then(function () {
                            status.textContent = "Đã sao chép mã tra cứu.";
                        })
                        .catch(fallbackCopy);
                } else {
                    fallbackCopy();
                }
            });
        </script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
