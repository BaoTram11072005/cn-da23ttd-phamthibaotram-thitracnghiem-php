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

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$dinh_dang_thoi_gian = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

try {
    $stmt = $conn->prepare(
        "SELECT bl.id, bl.diem, bl.thoi_gian_nop,
                k.ten_ky_thi, k.ngay_ket_thuc,
                d.id AS de_thi_id, m.ten_mon,
                hs.ho_ten, hs.anh_dai_dien
         FROM bai_lam AS bl
         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         INNER JOIN nguoi_dung AS hs
             ON hs.id = bl.hoc_sinh_id
            AND hs.vai_tro = 'hocsinh'
         WHERE bl.id = :bai_lam_id
           AND bl.hoc_sinh_id = :hoc_sinh_id
           AND bl.trang_thai = 'da_cham'
           AND bl.diem IS NOT NULL
           AND bl.thoi_gian_nop IS NOT NULL
           AND k.ngay_ket_thuc IS NOT NULL
           AND k.ngay_ket_thuc <= NOW()
         LIMIT 1"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam_id,
        "hoc_sinh_id" => (int) $_SESSION["user_id"]
    ]);
    $bai_lam = $stmt->fetch();
    if (!$bai_lam) {
        http_response_code(404);
        exit("Không tìm thấy bài thi đã chấm, đã nộp, đã kết thúc thuộc tài khoản của bạn.");
    }

    $stmt = $conn->prepare(
        "SELECT q.id, q.noi_dung,
                q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d,
                q.dap_an_dung, cbl.dap_an_chon, cbl.dung_sai,
                ctd.thu_tu
         FROM chi_tiet_de_thi AS ctd
         INNER JOIN cau_hoi AS q ON q.id = ctd.cau_hoi_id
         LEFT JOIN chi_tiet_bai_lam AS cbl
             ON cbl.cau_hoi_id = q.id
            AND cbl.bai_lam_id = :bai_lam_id
         WHERE ctd.de_thi_id = :de_thi_id
         ORDER BY ctd.thu_tu, ctd.id"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam_id,
        "de_thi_id" => $bai_lam["de_thi_id"]
    ]);
    $chi_tiet_cau_hoi = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log("Student exam review load failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải nội dung xem lại bài thi lúc này.");
}

$cac_dap_an = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d"
];
$so_cau_dung = count(array_filter(
    $chi_tiet_cau_hoi,
    static function (array $cau_hoi): bool {
        return (int) ($cau_hoi["dung_sai"] ?? 0) === 1;
    }
));
$tong_cau_hoi = count($chi_tiet_cau_hoi);
$ho_ten = (string) $bai_lam["ho_ten"];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Xem lại bài thi đã được chấm của học sinh.">
    <title>Xem lại bài thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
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
        .profile-avatar { display: grid; width: 39px; height: 39px; place-items: center; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { object-fit: cover; }
        .profile-name { display: block; color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { display: block; margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 34px clamp(20px, 4vw, 54px) 48px; }
        .page-heading { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 20px; }
        .page-heading h2 { margin: 0; color: var(--navy); font-size: 20px; font-weight: 700; }
        .page-heading p { margin: 5px 0 0; color: var(--muted); font-size: 12px; }
        .summary-card, .question-card { border: 1px solid #e9eef6; border-radius: 14px; background: #fff; box-shadow: 0 5px 18px rgba(28, 59, 102, .035); }
        .summary-card { margin-bottom: 24px; padding: 20px; }
        .summary-title { margin: 0 0 14px; color: #203452; font-size: 16px; font-weight: 700; }
        .summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
        .summary-item span { display: block; margin-bottom: 5px; color: #71819a; font-size: 11px; }
        .summary-item strong { color: #203452; font-size: 13px; overflow-wrap: anywhere; }
        .question-list { display: grid; gap: 14px; }
        .question-card { padding: clamp(16px, 3vw, 24px); }
        .question-card.is-correct { border-left: 4px solid #20a477; }
        .question-card.is-incorrect { border-left: 4px solid #dc5a63; }
        .question-card.is-unanswered { border-left: 4px solid #df9220; }
        .question-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; margin-bottom: 15px; }
        .question-heading h3 { margin: 0; color: #203452; font-size: 14px; font-weight: 700; line-height: 1.65; white-space: pre-line; }
        .result-badge { flex: 0 0 auto; padding: 5px 9px; border-radius: 20px; font-size: 10px; font-weight: 700; white-space: nowrap; }
        .result-badge.is-correct { background: #eaf8f1; color: #178657; }
        .result-badge.is-incorrect { background: #fff0f0; color: #c8424b; }
        .result-badge.is-unanswered { background: #fff6e8; color: #b87910; }
        .answer-options { display: grid; gap: 8px; }
        .answer-option { display: flex; align-items: flex-start; gap: 8px; padding: 10px 12px; border: 1px solid #e9eef6; border-radius: 9px; color: #425571; font-size: 12px; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
        .answer-option.is-correct { border-color: #b7e5cd; background: #eef9f3; color: #176942; }
        .answer-option.is-selected:not(.is-correct) { border-color: #f0c2c5; background: #fff3f3; color: #9c343c; }
        .answer-key { flex: 0 0 auto; color: #203452; font-weight: 700; }
        .option-label { margin-left: auto; color: #61758f; font-size: 10px; font-weight: 700; white-space: nowrap; }
        .answer-result { display: flex; flex-wrap: wrap; gap: 8px 20px; margin-top: 14px; color: #596b87; font-size: 11px; }
        .answer-result strong { color: #203452; }
        .empty-questions { padding: 28px; border: 1px solid #e9eef6; border-radius: 14px; background: #fff; color: #8391a7; text-align: center; }
        .mobile-menu-button, .sidebar-backdrop { display: none; }
        @media (max-width: 900px) { .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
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
            .page-heading { align-items: flex-start; flex-direction: column; }
        }
        @media (max-width: 480px) {
            .summary-grid { gap: 12px; }
            .summary-card { padding: 16px; }
            .summary-item strong { font-size: 12px; }
            .question-heading { flex-direction: column; gap: 8px; }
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
            <a class="student-nav-link active" href="ket_qua.php" aria-current="page"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
            <a class="student-nav-link" href="lop_hoc.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách lớp học</span></a>
            <a class="student-nav-link" href="ban_cung_lop.php"><i class="bi bi-person-badge" aria-hidden="true"></i><span>Bạn cùng lớp</span></a>
            <a class="student-nav-link" href="ho_so.php"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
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
                <div><h1 class="topbar-title">Xem lại bài thi</h1><p class="topbar-subtitle">Đáp án và kết quả chi tiết bài làm</p></div>
            </div>
            <div class="student-profile">
                <?= hien_thi_avatar_hoc_sinh($bai_lam["anh_dai_dien"] ?? null, $ho_ten) ?>
                <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Học sinh</span></span>
            </div>
        </header>

        <main class="dashboard-main">
            <div class="page-heading">
                <div><h2>Chi tiết bài thi</h2><p>Đây là bản xem lại chỉ đọc; bạn không thể thay đổi đáp án.</p></div>
                <a class="btn btn-outline-primary btn-sm" href="ket_qua.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại kết quả</a>
            </div>

            <section class="summary-card" aria-label="Thông tin kết quả bài thi">
                <h2 class="summary-title"><?= $escape($bai_lam["ten_ky_thi"]) ?></h2>
                <div class="summary-grid">
                    <div class="summary-item"><span>Môn học</span><strong><?= $escape($bai_lam["ten_mon"]) ?></strong></div>
                    <div class="summary-item"><span>Điểm</span><strong><?= $escape(number_format((float) $bai_lam["diem"], 2, ".", "")) ?> / 10</strong></div>
                    <div class="summary-item"><span>Số câu đúng</span><strong><?= $so_cau_dung ?> / <?= $tong_cau_hoi ?></strong></div>
                    <div class="summary-item"><span>Thời gian nộp</span><strong><?= $escape($dinh_dang_thoi_gian($bai_lam["thoi_gian_nop"])) ?></strong></div>
                </div>
            </section>

            <section class="question-list" aria-label="Các câu hỏi và đáp án">
                <?php if (!$chi_tiet_cau_hoi): ?>
                    <div class="empty-questions">Đề thi này hiện không có câu hỏi để hiển thị.</div>
                <?php else: ?>
                    <?php foreach ($chi_tiet_cau_hoi as $index => $cau_hoi): ?>
                        <?php
                        $dap_an_chon = $cau_hoi["dap_an_chon"];
                        $la_cau_dung = $dap_an_chon !== null && $cau_hoi["dap_an_dung"] === $dap_an_chon;
                        $chua_tra_loi = $dap_an_chon === null;
                        $trang_thai_cau = $chua_tra_loi
                            ? "is-unanswered"
                            : ($la_cau_dung ? "is-correct" : "is-incorrect");
                        $nhan_trang_thai = $chua_tra_loi
                            ? "Chưa trả lời"
                            : ($la_cau_dung ? "Trả lời đúng" : "Trả lời sai");
                        ?>
                        <article class="question-card <?= $trang_thai_cau ?>">
                            <div class="question-heading">
                                <h3>Câu <?= $index + 1 ?>. <?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                <span class="result-badge <?= $trang_thai_cau ?>"><?= $nhan_trang_thai ?></span>
                            </div>
                            <div class="answer-options">
                                <?php foreach ($cac_dap_an as $chu_cai => $cot): ?>
                                    <?php
                                    $la_dap_an_dung = $cau_hoi["dap_an_dung"] === $chu_cai;
                                    $da_chon = $dap_an_chon === $chu_cai;
                                    ?>
                                    <div class="answer-option <?= $la_dap_an_dung ? "is-correct" : "" ?> <?= $da_chon ? "is-selected" : "" ?>">
                                        <span class="answer-key"><?= $chu_cai ?>.</span>
                                        <span><?= $escape($cau_hoi[$cot]) ?></span>
                                        <?php if ($la_dap_an_dung): ?><span class="option-label">Đáp án đúng</span><?php endif; ?>
                                        <?php if ($da_chon): ?><span class="option-label">Bạn đã chọn</span><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="answer-result">
                                <span>Đáp án của bạn: <strong><?= $chua_tra_loi ? "Chưa trả lời" : $escape($dap_an_chon) ?></strong></span>
                                <span>Đáp án đúng: <strong><?= $escape($cau_hoi["dap_an_dung"]) ?></strong></span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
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
