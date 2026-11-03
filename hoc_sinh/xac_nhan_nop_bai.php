<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "hocsinh"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

$bai_lam_id = isset($_GET["bai_lam_id"]) && is_string($_GET["bai_lam_id"])
    ? filter_var($_GET["bai_lam_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($bai_lam_id === false) {
    http_response_code(400);
    exit("Bài làm không hợp lệ.");
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";

try {
    $stmt = $conn->prepare(
        "SELECT bl.id, bl.thoi_gian_nop, k.ten_ky_thi, m.ten_mon, l.ten_lop,
                hs.ho_ten, hs.anh_dai_dien
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         INNER JOIN nguoi_dung AS hs
             ON hs.id = bl.hoc_sinh_id
            AND hs.vai_tro = 'hocsinh'
         WHERE bl.id = :bai_lam_id
           AND bl.hoc_sinh_id = :hoc_sinh_id
           AND bl.trang_thai IN ('da_nop', 'da_cham')
           AND bl.thoi_gian_nop IS NOT NULL
         LIMIT 1"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam_id,
        "hoc_sinh_id" => (int) $_SESSION["user_id"]
    ]);
    $bai_lam = $stmt->fetch();
    if (!$bai_lam) {
        http_response_code(404);
        exit("Không tìm thấy bài thi đã hoàn thành thuộc tài khoản của bạn.");
    }
} catch (Throwable $e) {
    error_log("Student submission confirmation lookup failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải thông tin xác nhận bài thi lúc này.");
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$thoi_gian_nop = date("d/m/Y H:i", strtotime((string) $bai_lam["thoi_gian_nop"]));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Xác nhận hoàn thành bài thi của học sinh.">
    <title>Đã hoàn thành bài thi | Hệ thống thi trắc nghiệm trực tuyến</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .confirmation-wrap { display: grid; min-height: 100vh; place-items: center; padding: 24px; }
        .confirmation-card { width: min(100%, 620px); padding: clamp(26px, 5vw, 48px); border: 1px solid #e8eef7; border-radius: 22px; background: #fff; box-shadow: 0 18px 48px rgba(27, 61, 111, .08); text-align: center; }
        .confirmation-icon { display: grid; width: 76px; height: 76px; place-items: center; margin: 0 auto 20px; border-radius: 50%; background: #e8f7ef; color: #16834c; font-size: 36px; }
        .confirmation-card h1 { color: #163b70; font-size: clamp(24px, 4vw, 32px); font-weight: 800; }
        .confirmation-card p { color: #64748b; }
        .submission-details { margin: 24px 0; padding: 18px; border-radius: 14px; background: #f5f8fd; text-align: left; }
        .submission-details div { display: flex; justify-content: space-between; gap: 16px; padding: 8px 0; }
        .submission-details div + div { border-top: 1px solid #e5edf7; }
        .submission-details span { color: #64748b; }
        .submission-details strong { color: #183b6b; text-align: right; }
        .confirmation-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
        .profile-avatar { display: grid; width: 39px; height: 39px; flex: 0 0 39px; place-items: center; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { object-fit: cover; }
        .completion-user { position: absolute; top: 18px; right: 24px; display: flex; align-items: center; gap: 10px; color: #203452; font-size: 12px; font-weight: 700; }
        @media (max-width: 480px) { .completion-user { top: 10px; right: 12px; } .completion-user .completion-name { display: none; } }
        @media (max-width: 480px) { .submission-details div { flex-direction: column; gap: 2px; } .submission-details strong { text-align: left; } }
    </style>
</head>
<body>
    <div class="completion-user">
        <?= hien_thi_avatar_hoc_sinh($bai_lam["anh_dai_dien"] ?? null, (string) $bai_lam["ho_ten"]) ?>
        <span class="completion-name"><?= $escape($bai_lam["ho_ten"]) ?></span>
    </div>
    <main class="confirmation-wrap">
        <section class="confirmation-card" aria-labelledby="confirmationTitle">
            <div class="confirmation-icon" aria-hidden="true"><i class="bi bi-check-lg"></i></div>
            <h1 id="confirmationTitle">Bài thi đã hoàn thành</h1>
            <p>Hệ thống đã ghi nhận bài làm của bạn. Bạn không thể sửa hoặc nộp lại bài thi này.</p>

            <div class="submission-details">
                <div><span>Kỳ thi</span><strong><?= $escape($bai_lam["ten_ky_thi"]) ?></strong></div>
                <div><span>Môn học</span><strong><?= $escape($bai_lam["ten_mon"]) ?></strong></div>
                <div><span>Học sinh</span><strong><?= $escape($bai_lam["ho_ten"]) ?></strong></div>
                <div><span>Lớp</span><strong><?= $escape($bai_lam["ten_lop"]) ?></strong></div>
                <div><span>Thời gian nộp</span><strong><?= $escape($thoi_gian_nop) ?></strong></div>
                <div><span>Kết quả</span><strong>Được lưu trong hệ thống</strong></div>
            </div>

            <p class="small">Điểm và đáp án không hiển thị tại đây khi chưa có quy định công bố kết quả cho học sinh.</p>
            <div class="confirmation-actions">
                <a class="btn btn-primary" href="ky_thi.php"><i class="bi bi-calendar2-event me-1" aria-hidden="true"></i>Kỳ thi của tôi</a>
                <a class="btn btn-outline-primary" href="index.php"><i class="bi bi-grid-1x2 me-1" aria-hidden="true"></i>Tổng quan</a>
            </div>
        </section>
    </main>
</body>
</html>
