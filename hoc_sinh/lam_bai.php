<?php
$la_ajax = ($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST"
    && isset($_SERVER["HTTP_X_REQUESTED_WITH"])
    && strtolower((string) $_SERVER["HTTP_X_REQUESTED_WITH"]) === "xmlhttprequest";

if ($la_ajax) {
    ini_set("display_errors", "0");
    ob_start();
}

$json_response_sent = false;
$phan_hoi_json = static function (int $status, array $data): void {
    global $json_response_sent;
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $json_response_sent = true;
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    header("X-Content-Type-Options: nosniff");
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if ($la_ajax) {
    register_shutdown_function(static function () use (&$json_response_sent): void {
        if ($json_response_sent) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        error_log("Student answer endpoint terminated before returning JSON.");
        http_response_code(500);
        header("Content-Type: application/json; charset=utf-8");
        header("Cache-Control: no-store");
        header("X-Content-Type-Options: nosniff");
        echo json_encode(
            ["error" => "Không thể xử lý yêu cầu lưu đáp án lúc này."],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    });
}

session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "hocsinh"
) {
    if ($la_ajax) {
        $phan_hoi_json(401, ["error" => "Phiên đăng nhập đã hết hạn. Đăng nhập lại để tiếp tục."]);
    }
    header("Location: ../dang_nhap.php");
    exit;
}

ob_start();
require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";
ob_end_clean();

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$id_ky_thi = isset($_GET["ky_thi_id"]) && is_string($_GET["ky_thi_id"])
    ? filter_var($_GET["ky_thi_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;

if ($id_ky_thi === false) {
    if ($la_ajax) {
        $phan_hoi_json(400, ["error" => "Kỳ thi không hợp lệ."]);
    }
    http_response_code(400);
    exit("Kỳ thi không hợp lệ.");
}

if (
    !isset($_SESSION["csrf_lam_bai"])
    || !is_string($_SESSION["csrf_lam_bai"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_lam_bai"]) !== 1
) {
    $_SESSION["csrf_lam_bai"] = bin2hex(random_bytes(32));
}

$id_hoc_sinh = (int) $_SESSION["user_id"];
$csrf_token = $_SESSION["csrf_lam_bai"];
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
$xac_nhan_nop_bai = static function (array $bai_lam) use ($conn): array {
    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM ky_thi AS k
         INNER JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = k.de_thi_id
         WHERE k.id = :ky_thi_id"
    );
    $stmt->execute(["ky_thi_id" => $bai_lam["ky_thi_id"]]);
    $tong_cau = (int) $stmt->fetchColumn();
    if ($tong_cau < 1) {
        throw new RuntimeException("Cannot grade an exam with no questions.");
    }

    $stmt = $conn->prepare(
        "INSERT IGNORE INTO chi_tiet_bai_lam (bai_lam_id, cau_hoi_id, dap_an_chon, dung_sai)
         SELECT :bai_lam_id, ctd.cau_hoi_id, NULL, NULL
         FROM ky_thi AS k
         INNER JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = k.de_thi_id
         WHERE k.id = :ky_thi_id"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam["id"],
        "ky_thi_id" => $bai_lam["ky_thi_id"]
    ]);

    $stmt = $conn->prepare(
        "UPDATE chi_tiet_bai_lam AS cbl
         INNER JOIN cau_hoi AS q ON q.id = cbl.cau_hoi_id
         INNER JOIN chi_tiet_de_thi AS ctd
             ON ctd.cau_hoi_id = q.id
            AND ctd.de_thi_id = :de_thi_id
         SET cbl.dung_sai = CASE
             WHEN cbl.dap_an_chon IS NULL THEN NULL
             WHEN cbl.dap_an_chon = q.dap_an_dung THEN 1
             ELSE 0
         END
         WHERE cbl.bai_lam_id = :bai_lam_id"
    );
    $stmt->execute([
        "de_thi_id" => $bai_lam["de_thi_id"],
        "bai_lam_id" => $bai_lam["id"]
    ]);

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS tong_cau,
                SUM(CASE WHEN cbl.dap_an_chon = q.dap_an_dung THEN 1 ELSE 0 END) AS so_cau_dung
         FROM ky_thi AS k
         INNER JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = k.de_thi_id
         INNER JOIN cau_hoi AS q ON q.id = ctd.cau_hoi_id
         LEFT JOIN chi_tiet_bai_lam AS cbl
             ON cbl.bai_lam_id = :bai_lam_id
            AND cbl.cau_hoi_id = q.id
         WHERE k.id = :ky_thi_id"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam["id"],
        "ky_thi_id" => $bai_lam["ky_thi_id"]
    ]);
    $ket_qua = $stmt->fetch();
    $tong_cau = (int) $ket_qua["tong_cau"];
    $so_cau_dung = (int) $ket_qua["so_cau_dung"];
    $diem = round(($so_cau_dung / $tong_cau) * 10, 2);

    $stmt = $conn->prepare(
        "UPDATE bai_lam
         SET trang_thai = 'da_cham',
             thoi_gian_nop = NOW(),
             diem = :diem
         WHERE id = :bai_lam_id
           AND hoc_sinh_id = :hoc_sinh_id
           AND trang_thai = 'dang_lam'
           AND thoi_gian_nop IS NULL"
    );
    $stmt->execute([
        "diem" => number_format($diem, 2, ".", ""),
        "bai_lam_id" => $bai_lam["id"],
        "hoc_sinh_id" => $bai_lam["hoc_sinh_id"]
    ]);
    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException("Attempt changed before finalization.");
    }

    return [
        "bai_lam_id" => (int) $bai_lam["id"],
        "so_cau_dung" => $so_cau_dung,
        "tong_cau" => $tong_cau,
        "diem" => $diem
    ];
};

if ($method === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";
    $cau_hoi_raw = $_POST["cau_hoi_id"] ?? "";
    $dap_an = $_POST["dap_an"] ?? "";
    $id_cau_hoi = is_string($cau_hoi_raw)
        ? filter_var($cau_hoi_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        if ($la_ajax) {
            $phan_hoi_json(403, ["error" => "Phiên làm việc không hợp lệ. Tải lại trang và thử lại."]);
        }
        http_response_code(403);
        exit("Phiên làm việc không hợp lệ. Tải lại trang và thử lại.");
    }

    if ($hanh_dong === "dong_bo_thoi_gian") {
        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare(
                "SELECT bl.id, bl.ky_thi_id, bl.hoc_sinh_id, bl.trang_thai, bl.thoi_gian_nop,
                        d.id AS de_thi_id, d.thoi_gian,
                        UNIX_TIMESTAMP(NOW()) AS server_now,
                        UNIX_TIMESTAMP(k.ngay_bat_dau) AS bat_dau_unix,
                        UNIX_TIMESTAMP(k.ngay_ket_thuc) AS ket_thuc_unix,
                        UNIX_TIMESTAMP(bl.thoi_gian_bat_dau) AS bai_lam_bat_dau_unix
                 FROM bai_lam AS bl
                 INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                 INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
                 INNER JOIN nguoi_dung AS u
                     ON u.id = bl.hoc_sinh_id
                    AND u.lop_hoc_id = l.id
                    AND u.vai_tro = 'hocsinh'
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE bl.ky_thi_id = :ky_thi_id
                   AND bl.hoc_sinh_id = :hoc_sinh_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "ky_thi_id" => $id_ky_thi,
                "hoc_sinh_id" => $id_hoc_sinh
            ]);
            $bai_lam_dong_bo = $stmt->fetch();
            if (!$bai_lam_dong_bo) {
                $conn->rollBack();
                $phan_hoi_json(403, ["error" => "Không tìm thấy lượt làm bài thuộc tài khoản của bạn."]);
            }
            if (
                $bai_lam_dong_bo["trang_thai"] !== "dang_lam"
                || $bai_lam_dong_bo["thoi_gian_nop"] !== null
            ) {
                $conn->rollBack();
                if (in_array($bai_lam_dong_bo["trang_thai"], ["da_nop", "da_cham"], true)) {
                    $phan_hoi_json(200, [
                        "submitted" => true,
                        "redirect" => "xac_nhan_nop_bai.php?bai_lam_id=" . (int) $bai_lam_dong_bo["id"]
                    ]);
                }
                $phan_hoi_json(409, ["error" => "Bài thi không ở trạng thái đang làm."]);
            }

            $server_now = (int) $conn->query("SELECT UNIX_TIMESTAMP(NOW())")->fetchColumn();
            $deadline = min(
                (int) $bai_lam_dong_bo["ket_thuc_unix"],
                (int) $bai_lam_dong_bo["bai_lam_bat_dau_unix"]
                    + ((int) $bai_lam_dong_bo["thoi_gian"] * 60)
            );
            if ($server_now < (int) $bai_lam_dong_bo["bat_dau_unix"]) {
                $conn->rollBack();
                $phan_hoi_json(409, ["error" => "Bài thi chưa đến thời gian bắt đầu."]);
            }
            if ($server_now >= $deadline) {
                $ket_qua_nop = $xac_nhan_nop_bai($bai_lam_dong_bo);
                $conn->commit();
                $phan_hoi_json(200, [
                    "submitted" => true,
                    "redirect" => "xac_nhan_nop_bai.php?bai_lam_id=" . $ket_qua_nop["bai_lam_id"]
                ]);
            }

            $conn->commit();
            $phan_hoi_json(200, [
                "deadline_unix" => $deadline,
                "server_now_unix" => $server_now
            ]);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log("Student exam timer synchronization failed: " . $e->getMessage());
            $phan_hoi_json(500, ["error" => "Không thể đồng bộ thời gian thi lúc này."]);
        }
    }

    if (in_array($hanh_dong, ["nop_bai", "het_gio"], true)) {
        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare(
                "SELECT bl.id, bl.ky_thi_id, bl.hoc_sinh_id, bl.trang_thai, bl.thoi_gian_nop,
                        d.id AS de_thi_id, d.thoi_gian,
                        UNIX_TIMESTAMP(NOW()) AS thoi_gian_may_chu,
                        UNIX_TIMESTAMP(k.ngay_bat_dau) AS bat_dau_unix,
                        UNIX_TIMESTAMP(k.ngay_ket_thuc) AS ket_thuc_unix,
                        UNIX_TIMESTAMP(bl.thoi_gian_bat_dau) AS bai_lam_bat_dau_unix
                 FROM bai_lam AS bl
                 INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                 INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
                 INNER JOIN nguoi_dung AS u
                     ON u.id = bl.hoc_sinh_id
                    AND u.lop_hoc_id = l.id
                    AND u.vai_tro = 'hocsinh'
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE bl.ky_thi_id = :ky_thi_id
                   AND bl.hoc_sinh_id = :hoc_sinh_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "ky_thi_id" => $id_ky_thi,
                "hoc_sinh_id" => $id_hoc_sinh
            ]);
            $bai_lam_nop = $stmt->fetch();

            if (!$bai_lam_nop) {
                $conn->rollBack();
                $phan_hoi_json(403, ["error" => "Không tìm thấy bài làm của bạn cho kỳ thi này."]);
            }
            if (
                $bai_lam_nop["trang_thai"] !== "dang_lam"
                || $bai_lam_nop["thoi_gian_nop"] !== null
            ) {
                $conn->rollBack();
                if (in_array($bai_lam_nop["trang_thai"], ["da_nop", "da_cham"], true)) {
                    $phan_hoi_json(200, [
                        "submitted" => true,
                        "already_completed" => true,
                        "redirect" => "xac_nhan_nop_bai.php?bai_lam_id=" . (int) $bai_lam_nop["id"]
                    ]);
                }
                $phan_hoi_json(409, ["error" => "Bài thi không ở trạng thái được phép nộp."]);
            }

            $now = (int) $conn->query("SELECT UNIX_TIMESTAMP(NOW())")->fetchColumn();
            $bat_dau = (int) $bai_lam_nop["bat_dau_unix"];
            $thoi_gian_het_han = min(
                (int) $bai_lam_nop["ket_thuc_unix"],
                (int) $bai_lam_nop["bai_lam_bat_dau_unix"] + ((int) $bai_lam_nop["thoi_gian"] * 60)
            );
            $het_gio = $now >= $thoi_gian_het_han;
            if ($now < $bat_dau) {
                $conn->rollBack();
                $phan_hoi_json(409, ["error" => "Bài thi chưa đến thời gian bắt đầu."]);
            }
            if ($hanh_dong === "het_gio" && !$het_gio) {
                $conn->rollBack();
                $phan_hoi_json(409, [
                    "error" => "Thời gian làm bài chưa hết.",
                    "seconds_remaining" => $thoi_gian_het_han - $now
                ]);
            }

            $ket_qua_nop = $xac_nhan_nop_bai($bai_lam_nop);
            $conn->commit();
            $phan_hoi_json(200, [
                "submitted" => true,
                "automatic" => $het_gio || $hanh_dong === "het_gio",
                "redirect" => "xac_nhan_nop_bai.php?bai_lam_id=" . $ket_qua_nop["bai_lam_id"]
            ]);
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log("Student exam submission/grading failed: " . $e->getMessage());
            $phan_hoi_json(500, ["error" => "Không thể hoàn tất bài thi lúc này. Vui lòng thử lại."]);
        }
    }

    if ($hanh_dong === "bat_dau") {
        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare(
                "SELECT k.id, k.ky_thi_goc_id, k.ngay_bat_dau, k.ngay_ket_thuc, d.thoi_gian,
                        UNIX_TIMESTAMP(NOW()) AS thoi_gian_may_chu,
                        UNIX_TIMESTAMP(k.ngay_bat_dau) AS bat_dau_unix,
                        UNIX_TIMESTAMP(k.ngay_ket_thuc) AS ket_thuc_unix
                 FROM ky_thi AS k
                 INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
                 INNER JOIN nguoi_dung AS u
                     ON u.lop_hoc_id = l.id
                    AND u.id = :hoc_sinh_id
                    AND u.vai_tro = 'hocsinh'
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE k.id = :ky_thi_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "hoc_sinh_id" => $id_hoc_sinh,
                "ky_thi_id" => $id_ky_thi
            ]);
            $ky_thi_bat_dau = $stmt->fetch();

            if (!$ky_thi_bat_dau) {
                $conn->rollBack();
                http_response_code(403);
                exit("Kỳ thi không được phân công cho lớp của bạn.");
            }

            $now = (int) $ky_thi_bat_dau["thoi_gian_may_chu"];
            if ($now < (int) $ky_thi_bat_dau["bat_dau_unix"]) {
                $conn->rollBack();
                http_response_code(403);
                exit("Kỳ thi chưa đến thời gian bắt đầu.");
            }

            $stmt = $conn->prepare(
                "SELECT id, trang_thai, thoi_gian_bat_dau, thoi_gian_nop,
                        UNIX_TIMESTAMP(thoi_gian_bat_dau) AS bat_dau_unix
                 FROM bai_lam
                 WHERE ky_thi_id = :ky_thi_id
                   AND hoc_sinh_id = :hoc_sinh_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "ky_thi_id" => $id_ky_thi,
                "hoc_sinh_id" => $id_hoc_sinh
            ]);
            $bai_lam_hien_tai = $stmt->fetch();

            if ($bai_lam_hien_tai) {
                if (
                    $bai_lam_hien_tai["trang_thai"] !== "dang_lam"
                    || $bai_lam_hien_tai["thoi_gian_nop"] !== null
                ) {
                    $conn->rollBack();
                    http_response_code(403);
                    exit("Bài thi này đã hoàn thành và không thể làm lại.");
                }
                $thoi_gian_het_han = min(
                    (int) $ky_thi_bat_dau["ket_thuc_unix"],
                    (int) $bai_lam_hien_tai["bat_dau_unix"] + ((int) $ky_thi_bat_dau["thoi_gian"] * 60)
                );
                if ($now >= $thoi_gian_het_han) {
                    $stmt = $conn->prepare(
                        "SELECT bl.id, bl.ky_thi_id, bl.hoc_sinh_id, bl.trang_thai, bl.thoi_gian_nop,
                                d.id AS de_thi_id
                         FROM bai_lam AS bl
                         INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                         WHERE bl.id = :bai_lam_id
                           AND bl.hoc_sinh_id = :hoc_sinh_id
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "bai_lam_id" => $bai_lam_hien_tai["id"],
                        "hoc_sinh_id" => $id_hoc_sinh
                    ]);
                    $bai_lam_can_nop = $stmt->fetch();
                    if (!$bai_lam_can_nop) {
                        throw new RuntimeException("Attempt disappeared before automatic submission.");
                    }
                    $xac_nhan_nop_bai($bai_lam_can_nop);
                    $conn->commit();
                    header("Location: xac_nhan_nop_bai.php?bai_lam_id=" . (int) $bai_lam_hien_tai["id"]);
                    exit;
                }
            } else {
                if ($now >= (int) $ky_thi_bat_dau["ket_thuc_unix"]) {
                    $conn->rollBack();
                    http_response_code(403);
                    exit("Kỳ thi đã kết thúc, không thể bắt đầu bài thi mới.");
                }
                if ($ky_thi_bat_dau["ky_thi_goc_id"] !== null) {
                    $stmt = $conn->prepare(
                        "SELECT ky_thi_goc.id
                         FROM ky_thi AS ky_thi_lai
                         INNER JOIN ky_thi AS ky_thi_goc
                             ON ky_thi_goc.id = ky_thi_lai.ky_thi_goc_id
                         INNER JOIN nguoi_dung AS hs
                             ON hs.id = :hoc_sinh_id_eligibility
                            AND hs.vai_tro = 'hocsinh'
                            AND hs.lop_hoc_id = ky_thi_goc.lop_hoc_id
                         LEFT JOIN bai_lam AS bl_goc
                             ON bl_goc.ky_thi_id = ky_thi_goc.id
                            AND bl_goc.hoc_sinh_id = hs.id
                         WHERE ky_thi_lai.id = :ky_thi_lai_id_eligibility
                           AND ky_thi_lai.ky_thi_goc_id IS NOT NULL
                           AND ky_thi_lai.lop_hoc_id = ky_thi_goc.lop_hoc_id
                           AND ky_thi_goc.ky_thi_goc_id IS NULL
                           AND ky_thi_goc.ngay_ket_thuc <= NOW()
                           AND (
                               bl_goc.id IS NULL
                               OR (
                                   bl_goc.trang_thai IN ('da_nop', 'da_cham')
                                   AND bl_goc.thoi_gian_nop IS NOT NULL
                                   AND bl_goc.diem IS NOT NULL
                                   AND bl_goc.diem >= 0
                                   AND bl_goc.diem < 5
                               )
                           )
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "hoc_sinh_id_eligibility" => $id_hoc_sinh,
                        "ky_thi_lai_id_eligibility" => $id_ky_thi
                    ]);
                    if (!$stmt->fetchColumn()) {
                        $conn->rollBack();
                        http_response_code(403);
                        exit("Bạn không đủ điều kiện tham gia kỳ thi lại theo kết quả kỳ thi gốc.");
                    }
                }
                $stmt = $conn->prepare(
                    "SELECT COUNT(*)
                     FROM chi_tiet_de_thi
                     WHERE de_thi_id = (
                         SELECT de_thi_id FROM ky_thi WHERE id = :ky_thi_id
                     )"
                );
                $stmt->execute(["ky_thi_id" => $id_ky_thi]);
                if ((int) $stmt->fetchColumn() < 1) {
                    $conn->rollBack();
                    http_response_code(409);
                    exit("Đề thi chưa có câu hỏi nên chưa thể bắt đầu.");
                }

                $stmt = $conn->prepare(
                    "INSERT INTO bai_lam (ky_thi_id, hoc_sinh_id, trang_thai)
                     SELECT k.id, :hoc_sinh_id, 'dang_lam'
                     FROM ky_thi AS k
                     WHERE k.id = :ky_thi_id
                       AND NOW() >= k.ngay_bat_dau
                       AND NOW() < k.ngay_ket_thuc"
                );
                $stmt->execute([
                    "hoc_sinh_id" => $id_hoc_sinh,
                    "ky_thi_id" => $id_ky_thi
                ]);
                if ($stmt->rowCount() !== 1) {
                    $conn->rollBack();
                    http_response_code(403);
                    exit("Kỳ thi đã ra khỏi thời gian cho phép bắt đầu.");
                }
            }

            $conn->commit();
            header("Location: lam_bai.php?ky_thi_id=" . (int) $id_ky_thi);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            error_log($e->getMessage());
            http_response_code(500);
            exit("Không thể bắt đầu bài thi lúc này.");
        }
    }

    if (
        $hanh_dong !== "luu_dap_an"
        || $id_cau_hoi === false
        || !is_string($dap_an)
        || !in_array($dap_an, ["A", "B", "C", "D"], true)
    ) {
        if ($la_ajax) {
            $phan_hoi_json(400, ["error" => "Lựa chọn đáp án không hợp lệ."]);
        }
        http_response_code(400);
        exit("Lựa chọn đáp án không hợp lệ.");
    }

    try {
        $conn->beginTransaction();
        $stmt = $conn->prepare(
            "SELECT k.id, k.ngay_bat_dau, k.ngay_ket_thuc, d.thoi_gian,
                    bl.id AS bai_lam_id, bl.trang_thai, bl.thoi_gian_bat_dau,
                    bl.thoi_gian_nop, UNIX_TIMESTAMP(NOW()) AS thoi_gian_may_chu,
                    UNIX_TIMESTAMP(k.ngay_bat_dau) AS bat_dau_unix,
                    UNIX_TIMESTAMP(k.ngay_ket_thuc) AS ket_thuc_unix,
                    UNIX_TIMESTAMP(bl.thoi_gian_bat_dau) AS bai_lam_bat_dau_unix
             FROM ky_thi AS k
             INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
             INNER JOIN nguoi_dung AS u
                 ON u.lop_hoc_id = l.id
                AND u.id = :hoc_sinh_id
                AND u.vai_tro = 'hocsinh'
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN bai_lam AS bl
                 ON bl.ky_thi_id = k.id
                AND bl.hoc_sinh_id = u.id
             WHERE k.id = :ky_thi_id
             FOR UPDATE"
        );
        $stmt->execute([
            "hoc_sinh_id" => $id_hoc_sinh,
            "ky_thi_id" => $id_ky_thi
        ]);
        $bai_lam = $stmt->fetch();

        if (!$bai_lam) {
            $conn->rollBack();
            if ($la_ajax) {
                $phan_hoi_json(403, ["error" => "Không tìm thấy lượt làm bài thuộc tài khoản của bạn."]);
            }
            http_response_code(403);
            exit("Không tìm thấy lượt làm bài thuộc tài khoản của bạn.");
        }

        $now = (int) $conn->query("SELECT UNIX_TIMESTAMP(NOW())")->fetchColumn();
        $exam_start = (int) $bai_lam["bat_dau_unix"];
        $exam_end = (int) $bai_lam["ket_thuc_unix"];
        $attempt_start = (int) $bai_lam["bai_lam_bat_dau_unix"];
        $deadline = min(
            $exam_end,
            $attempt_start + ((int) $bai_lam["thoi_gian"] * 60)
        );

        if (
            $bai_lam["trang_thai"] !== "dang_lam"
            || $bai_lam["thoi_gian_nop"] !== null
            || $now < $exam_start
        ) {
            $conn->rollBack();
            if ($la_ajax) {
                $phan_hoi_json(409, ["error" => "Bài thi không còn ở trạng thái được phép lưu đáp án."]);
            }
            http_response_code(409);
            exit("Bài thi không còn ở trạng thái được phép lưu đáp án.");
        }
        if ($now >= $deadline) {
            $stmt = $conn->prepare(
                "SELECT bl.id, bl.ky_thi_id, bl.hoc_sinh_id, bl.trang_thai, bl.thoi_gian_nop,
                        d.id AS de_thi_id
                 FROM bai_lam AS bl
                 INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE bl.id = :bai_lam_id
                   AND bl.hoc_sinh_id = :hoc_sinh_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "bai_lam_id" => $bai_lam["bai_lam_id"],
                "hoc_sinh_id" => $id_hoc_sinh
            ]);
            $bai_lam_can_nop = $stmt->fetch();
            if (!$bai_lam_can_nop) {
                throw new RuntimeException("Attempt disappeared before automatic submission.");
            }
            $ket_qua_nop = $xac_nhan_nop_bai($bai_lam_can_nop);
            $conn->commit();
            if ($la_ajax) {
                $phan_hoi_json(409, [
                    "error" => "Đã hết thời gian. Bài thi đã được tự động hoàn tất.",
                    "redirect" => "xac_nhan_nop_bai.php?bai_lam_id=" . $ket_qua_nop["bai_lam_id"]
                ]);
            }
            header("Location: xac_nhan_nop_bai.php?bai_lam_id=" . $ket_qua_nop["bai_lam_id"]);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT 1
             FROM ky_thi AS k
             INNER JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = k.de_thi_id
             WHERE k.id = :ky_thi_id
               AND ctd.cau_hoi_id = :cau_hoi_id
             LIMIT 1"
        );
        $stmt->execute([
            "ky_thi_id" => $id_ky_thi,
            "cau_hoi_id" => $id_cau_hoi
        ]);
        if (!$stmt->fetchColumn()) {
            $conn->rollBack();
            if ($la_ajax) {
                $phan_hoi_json(403, ["error" => "Câu hỏi không thuộc đề thi này."]);
            }
            http_response_code(403);
            exit("Câu hỏi không thuộc đề thi này.");
        }

        $stmt = $conn->prepare(
            "INSERT INTO chi_tiet_bai_lam (bai_lam_id, cau_hoi_id, dap_an_chon, dung_sai)
             VALUES (:bai_lam_id, :cau_hoi_id, :dap_an_chon, NULL)
             ON DUPLICATE KEY UPDATE
                 dap_an_chon = VALUES(dap_an_chon),
                 dung_sai = NULL"
        );
        $stmt->execute([
            "bai_lam_id" => $bai_lam["bai_lam_id"],
            "cau_hoi_id" => $id_cau_hoi,
            "dap_an_chon" => $dap_an
        ]);
        $conn->commit();

        if ($la_ajax) {
            $phan_hoi_json(200, ["saved" => true]);
        }

        header("Location: lam_bai.php?ky_thi_id=" . (int) $id_ky_thi . "&cau=" . (int) $id_cau_hoi);
        exit;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Student answer save failed: " . $e->getMessage());
        if ($la_ajax) {
            $phan_hoi_json(500, ["error" => "Không thể lưu đáp án lúc này."]);
        }
        http_response_code(500);
        exit("Không thể lưu đáp án lúc này.");
    }
}

if ($method !== "GET") {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Phương thức không được hỗ trợ.");
}

$thong_bao_loi = "";
$ky_thi = null;
$cau_hoi = [];
$bai_lam_id = null;
$thoi_gian_con_lai = 0;
$so_cau_da_tra_loi = 0;

try {
    $conn->beginTransaction();
    $stmt = $conn->prepare(
        "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                d.thoi_gian, m.ten_mon, u.ho_ten, u.anh_dai_dien,
                UNIX_TIMESTAMP(NOW()) AS thoi_gian_may_chu,
                UNIX_TIMESTAMP(k.ngay_bat_dau) AS bat_dau_unix,
                UNIX_TIMESTAMP(k.ngay_ket_thuc) AS ket_thuc_unix
         FROM ky_thi AS k
         INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         INNER JOIN nguoi_dung AS u
             ON u.lop_hoc_id = l.id
            AND u.id = :hoc_sinh_id
            AND u.vai_tro = 'hocsinh'
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         WHERE k.id = :ky_thi_id
         FOR UPDATE"
    );
    $stmt->execute([
        "hoc_sinh_id" => $id_hoc_sinh,
        "ky_thi_id" => $id_ky_thi
    ]);
    $ky_thi = $stmt->fetch();

    if (!$ky_thi) {
        $conn->rollBack();
        http_response_code(404);
        exit("Không tìm thấy kỳ thi được phân công cho lớp của bạn.");
    }

    $now = (int) $ky_thi["thoi_gian_may_chu"];
    if ($now < (int) $ky_thi["bat_dau_unix"]) {
        $conn->rollBack();
        http_response_code(403);
        exit("Kỳ thi chưa đến thời gian bắt đầu.");
    }

    $stmt = $conn->prepare(
        "SELECT id, trang_thai, thoi_gian_bat_dau, thoi_gian_nop,
                UNIX_TIMESTAMP(thoi_gian_bat_dau) AS bat_dau_unix,
                UNIX_TIMESTAMP(NOW()) AS thoi_gian_may_chu
         FROM bai_lam
         WHERE ky_thi_id = :ky_thi_id
           AND hoc_sinh_id = :hoc_sinh_id
         FOR UPDATE"
    );
    $stmt->execute([
        "ky_thi_id" => $id_ky_thi,
        "hoc_sinh_id" => $id_hoc_sinh
    ]);
    $bai_lam = $stmt->fetch();

    if ($bai_lam && ($bai_lam["trang_thai"] !== "dang_lam" || $bai_lam["thoi_gian_nop"] !== null)) {
        $conn->rollBack();
        header("Location: xac_nhan_nop_bai.php?bai_lam_id=" . (int) $bai_lam["id"]);
        exit;
    }

    if ($bai_lam) {
        $now = (int) $bai_lam["thoi_gian_may_chu"];
        $bai_lam_id = (int) $bai_lam["id"];
        $thoi_gian_het_han = min(
            (int) $ky_thi["ket_thuc_unix"],
            (int) $bai_lam["bat_dau_unix"] + ((int) $ky_thi["thoi_gian"] * 60)
        );
        if ($now >= $thoi_gian_het_han) {
            $stmt = $conn->prepare(
                "SELECT bl.id, bl.ky_thi_id, bl.hoc_sinh_id, bl.trang_thai, bl.thoi_gian_nop,
                        d.id AS de_thi_id
                 FROM bai_lam AS bl
                 INNER JOIN ky_thi AS k ON k.id = bl.ky_thi_id
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE bl.id = :bai_lam_id
                   AND bl.hoc_sinh_id = :hoc_sinh_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "bai_lam_id" => $bai_lam_id,
                "hoc_sinh_id" => $id_hoc_sinh
            ]);
            $bai_lam_can_nop = $stmt->fetch();
            if (!$bai_lam_can_nop) {
                throw new RuntimeException("Attempt disappeared before automatic submission.");
            }
            $xac_nhan_nop_bai($bai_lam_can_nop);
            $conn->commit();
            header("Location: xac_nhan_nop_bai.php?bai_lam_id=" . $bai_lam_id);
            exit;
        }
    } else {
        if ($now >= (int) $ky_thi["ket_thuc_unix"]) {
            $conn->rollBack();
            http_response_code(403);
            exit("Kỳ thi đã kết thúc, không thể bắt đầu bài thi mới.");
        }
        $conn->rollBack();
        http_response_code(403);
        exit("Chưa có lượt làm bài. Hãy bắt đầu bằng nút Vào thi trên danh sách kỳ thi.");
    }

    $conn->commit();

    $stmt = $conn->prepare(
        "SELECT q.id, q.noi_dung, q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d,
                ctd.thu_tu, cbl.dap_an_chon
         FROM chi_tiet_de_thi AS ctd
         INNER JOIN ky_thi AS k ON k.de_thi_id = ctd.de_thi_id
         INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         INNER JOIN nguoi_dung AS u
             ON u.lop_hoc_id = l.id
            AND u.id = :hoc_sinh_id
            AND u.vai_tro = 'hocsinh'
         INNER JOIN cau_hoi AS q ON q.id = ctd.cau_hoi_id
         LEFT JOIN chi_tiet_bai_lam AS cbl
             ON cbl.bai_lam_id = :bai_lam_id
            AND cbl.cau_hoi_id = q.id
         WHERE k.id = :ky_thi_id
         ORDER BY ctd.thu_tu, ctd.id"
    );
    $stmt->execute([
        "bai_lam_id" => $bai_lam_id,
        "hoc_sinh_id" => $id_hoc_sinh,
        "ky_thi_id" => $id_ky_thi
    ]);
    $cau_hoi = $stmt->fetchAll();

    if (!$cau_hoi) {
        http_response_code(409);
        exit("Đề thi hiện không có câu hỏi.");
    }

    foreach ($cau_hoi as $item) {
        if ($item["dap_an_chon"] !== null) {
            $so_cau_da_tra_loi++;
        }
    }
    $thoi_gian_con_lai = max(0, $thoi_gian_het_han - $now);
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Student exam page load/finalization failed: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể tải bài thi lúc này.");
}

$so_cau_hoi = count($cau_hoi);
$cau_hien_tai = isset($_GET["cau"]) && is_string($_GET["cau"])
    ? filter_var($_GET["cau"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : 1;
if ($cau_hien_tai === false || $cau_hien_tai > $so_cau_hoi) {
    $cau_hien_tai = 1;
}
$cac_dap_an = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d"
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Làm bài thi trắc nghiệm trực tuyến.">
    <title><?= $escape($ky_thi["ten_ky_thi"]) ?> | Làm bài thi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body {
            min-height: 100vh;
            background: #f4f7fc;
        }

        .student-sidebar {
            position: fixed;
            z-index: 20;
            inset: 0 auto 0 0;
            display: flex;
            width: 264px;
            flex-direction: column;
            padding: 23px 16px 18px;
            border-right: 1px solid #e8eef7;
            background: #fff;
        }

        .student-brand {
            display: flex;
            min-height: 54px;
            align-items: center;
            gap: 10px;
            margin: 0 9px 32px;
            color: var(--navy);
        }

        .student-brand .brand-mark {
            width: 48px;
            height: 48px;
        }

        .student-brand .brand-copy strong {
            font-size: 10px;
        }

        .student-brand .brand-copy small {
            color: var(--muted);
            font-size: 8px;
        }

        .sidebar-caption {
            margin: 0 12px 10px;
            color: #91a0b8;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .8px;
            text-transform: uppercase;
        }

        .student-nav {
            display: grid;
            gap: 5px;
        }

        .student-nav-link {
            display: flex;
            min-height: 43px;
            align-items: center;
            gap: 12px;
            padding: 0 12px;
            border-radius: 9px;
            color: #596b87;
            font-size: 12px;
            font-weight: 600;
            transition: background .15s ease, color .15s ease;
        }

        .student-nav-link i {
            width: 18px;
            color: #8091aa;
            font-size: 16px;
            text-align: center;
        }

        .student-nav-link:hover,
        .student-nav-link.active {
            background: #edf5ff;
            color: #0878f9;
        }

        .student-nav-link.active i {
            color: #0878f9;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 14px;
            border-top: 1px solid #edf1f7;
        }

        .student-nav-link.logout,
        .student-nav-link.logout i {
            color: #d04d58;
        }

        .student-content {
            min-height: 100vh;
            margin-left: 264px;
        }

        .exam-topbar {
            position: sticky;
            z-index: 10;
            top: 0;
            display: flex;
            min-height: 76px;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 12px clamp(20px, 4vw, 48px);
            border-bottom: 1px solid #e9eef6;
            background: rgba(255, 255, 255, .96);
            backdrop-filter: blur(12px);
        }

        .exam-heading h1 {
            margin: 0;
            color: var(--navy);
            font-size: 16px;
            font-weight: 700;
        }

        .exam-heading p {
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 10px;
        }

        .exam-topbar-right {
            display: flex;
            align-items: center;
            gap: 18px;
        }

        .exam-timer {
            min-width: 116px;
            padding: 9px 13px;
            border: 1px solid #d9e8fb;
            border-radius: 10px;
            background: #f2f7ff;
            color: #075bd1;
            text-align: center;
        }

        .exam-timer span {
            display: block;
            color: #7186a3;
            font-size: 9px;
        }

        .exam-timer strong {
            display: block;
            margin-top: 2px;
            font-size: 17px;
            font-variant-numeric: tabular-nums;
        }

        .exam-timer.is-low {
            border-color: #f2c7c7;
            background: #fff4f4;
            color: #bd3434;
        }

        .student-profile {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .profile-avatar {
            display: grid;
            width: 37px;
            height: 37px;
            place-items: center;
            border-radius: 50%;
            background: #e8f2ff;
            color: #0878f9;
            font-size: 14px;
            font-weight: 700;
        }
        .profile-avatar-image { object-fit: cover; }

        .profile-name {
            display: block;
            color: #203452;
            font-size: 10px;
            font-weight: 700;
        }

        .profile-class {
            display: block;
            margin-top: 2px;
            color: #8391a7;
            font-size: 9px;
        }

        .exam-main {
            width: min(100%, 1320px);
            margin: 0 auto;
            padding: 25px clamp(16px, 3vw, 40px) 44px;
        }

        .exam-overview {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
            padding: 16px 20px;
            border: 1px solid #e7edf6;
            border-radius: 12px;
            background: #fff;
        }

        .exam-overview strong {
            display: block;
            color: #203452;
            font-size: 12px;
        }

        .exam-overview span {
            display: block;
            margin-top: 5px;
            color: #8391a7;
            font-size: 10px;
        }

        .progress-copy {
            flex: 0 0 auto;
            color: #446180;
            font-size: 10px;
        }

        .exam-workspace {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 250px;
            align-items: start;
            gap: 16px;
        }

        .question-card,
        .question-nav-card {
            border: 1px solid #e7edf6;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 5px 18px rgba(28, 59, 102, .035);
        }

        .question-card {
            min-height: 410px;
            padding: clamp(19px, 3vw, 30px);
        }

        .question-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 15px;
            border-bottom: 1px solid #edf1f7;
        }

        .question-number-label {
            color: #0878f9;
            font-size: 11px;
            font-weight: 700;
        }

        .save-indicator {
            color: #71819a;
            font-size: 10px;
        }

        .save-indicator.is-saved {
            color: #178657;
        }

        .save-indicator.is-error {
            color: #c4333b;
        }

        .question-content {
            margin: 23px 0;
            color: #203452;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .answer-list {
            display: grid;
            gap: 10px;
        }

        .answer-option {
            display: flex;
            align-items: flex-start;
            gap: 11px;
            padding: 12px 14px;
            border: 1px solid #e5ebf4;
            border-radius: 10px;
            color: #425571;
            cursor: pointer;
            font-size: 12px;
            line-height: 1.65;
            transition: background .15s ease, border-color .15s ease;
        }

        .answer-option:hover,
        .answer-option.is-selected {
            border-color: #8abaff;
            background: #f3f8ff;
        }

        .answer-option input {
            flex: 0 0 auto;
            margin-top: 3px;
            accent-color: #0878f9;
        }

        .noscript-save {
            margin-top: 12px;
        }

        .answer-letter {
            flex: 0 0 21px;
            color: #2863a5;
            font-weight: 700;
        }

        .question-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 23px;
            padding-top: 16px;
            border-top: 1px solid #edf1f7;
        }

        .question-controls .btn {
            font-size: 11px;
        }

        .question-nav-card {
            padding: 18px;
        }

        .question-nav-card h2 {
            margin: 0;
            color: #203452;
            font-size: 12px;
            font-weight: 700;
        }

        .question-nav-card p {
            margin: 5px 0 14px;
            color: #8391a7;
            font-size: 9px;
        }

        .question-number-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 7px;
        }

        .question-number {
            display: grid;
            aspect-ratio: 1;
            place-items: center;
            border: 1px solid #dfe7f1;
            border-radius: 8px;
            background: #fff;
            color: #61738d;
            font-size: 10px;
            font-weight: 600;
        }

        .question-number.is-answered {
            border-color: #bce5d0;
            background: #edf9f2;
            color: #178657;
        }

        .question-number.is-current {
            border-color: #0878f9;
            background: #0878f9;
            color: #fff;
        }

        .question-number.is-current.is-answered {
            border-color: #0878f9;
            background: #0878f9;
            color: #fff;
        }

        .question-legend {
            display: grid;
            gap: 8px;
            margin-top: 15px;
            padding-top: 13px;
            border-top: 1px solid #edf1f7;
            color: #75849a;
            font-size: 9px;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .legend-dot {
            width: 10px;
            height: 10px;
            border: 1px solid #dfe7f1;
            border-radius: 3px;
            background: #fff;
        }

        .legend-dot.is-answered {
            border-color: #bce5d0;
            background: #edf9f2;
        }

        .autosave-note {
            margin: 15px 0 0;
            color: #8794a7;
            font-size: 9px;
            line-height: 1.6;
        }

        .mobile-menu-button,
        .sidebar-backdrop {
            display: none;
        }

        @media (max-width: 1000px) {
            .exam-workspace {
                grid-template-columns: minmax(0, 1fr) 220px;
            }
        }

        @media (max-width: 800px) {
            .exam-workspace {
                grid-template-columns: 1fr;
            }

            .question-nav-card {
                order: -1;
            }

            .question-number-grid {
                grid-template-columns: repeat(10, minmax(0, 1fr));
            }

            .question-nav-card p,
            .question-legend,
            .autosave-note {
                display: none;
            }
        }

        @media (max-width: 767.98px) {
            .student-sidebar {
                transform: translateX(-100%);
                transition: transform .2s ease;
            }

            .student-sidebar.is-open {
                transform: translateX(0);
            }

            .sidebar-backdrop.is-open {
                position: fixed;
                z-index: 15;
                inset: 0;
                display: block;
                border: 0;
                background: rgba(16, 40, 88, .42);
            }

            .student-content {
                margin-left: 0;
            }

            .exam-topbar {
                min-height: 68px;
                padding: 9px 14px;
            }

            .exam-heading h1 {
                font-size: 13px;
            }

            .exam-heading p,
            .profile-copy {
                display: none;
            }

            .exam-topbar-right {
                gap: 9px;
            }

            .exam-timer {
                min-width: 89px;
                padding: 6px 9px;
            }

            .exam-timer strong {
                font-size: 15px;
            }

            .mobile-menu-button {
                display: inline-grid;
                width: 34px;
                height: 34px;
                flex: 0 0 34px;
                place-items: center;
                border: 1px solid #e5edf8;
                border-radius: 8px;
                background: #fff;
                color: #31567f;
                font-size: 18px;
            }

            .exam-topbar-left {
                display: flex;
                align-items: center;
                gap: 9px;
                min-width: 0;
            }

            .exam-heading {
                min-width: 0;
            }

            .exam-heading h1 {
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .exam-main {
                padding: 16px 12px 28px;
            }

            .exam-overview {
                padding: 13px 14px;
            }
        }

        @media (max-width: 480px) {
            .student-profile {
                display: none;
            }

            .exam-overview {
                align-items: flex-start;
                flex-direction: column;
                gap: 6px;
            }

            .question-number-grid {
                grid-template-columns: repeat(8, minmax(0, 1fr));
            }

            .question-card {
                min-height: 0;
                padding: 17px;
            }

            .question-content {
                font-size: 13px;
            }

            .answer-option {
                padding: 10px;
                font-size: 11px;
            }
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
            <span class="brand-copy">
                <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong>
                <small>KHU VỰC HỌC SINH</small>
            </span>
        </a>

        <p class="sidebar-caption">Không gian học tập</p>
        <nav class="student-nav" aria-label="Điều hướng Dashboard">
            <a class="student-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
            <a class="student-nav-link active" href="ky_thi.php" aria-current="page"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Kỳ thi của tôi</span></a>
            <a class="student-nav-link" href="lich_su.php"><i class="bi bi-clock-history" aria-hidden="true"></i><span>Lịch sử làm bài</span></a>
            <a class="student-nav-link" href="ket_qua.php"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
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
        <header class="exam-topbar">
            <div class="exam-topbar-left">
                <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="studentSidebar" aria-expanded="false">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <div class="exam-heading">
                    <h1><?= $escape($ky_thi["ten_ky_thi"]) ?></h1>
                    <p><?= $escape($ky_thi["ten_mon"]) ?> · <?= (int) $ky_thi["thoi_gian"] ?> phút</p>
                </div>
            </div>
            <div class="exam-topbar-right">
                <div class="exam-timer" id="examTimer" role="timer" aria-live="off">
                    <span>Thời gian còn lại</span>
                    <strong id="timerValue">--:--</strong>
                </div>
                <div class="student-profile">
                    <?= hien_thi_avatar_hoc_sinh($ky_thi["anh_dai_dien"] ?? null, (string) $ky_thi["ho_ten"]) ?>
                    <span class="profile-copy">
                        <span class="profile-name"><?= $escape($ky_thi["ho_ten"]) ?></span>
                        <span class="profile-class">Đang làm bài</span>
                    </span>
                </div>
            </div>
        </header>

        <main class="exam-main">
            <section class="exam-overview" aria-label="Tiến độ làm bài">
                <div>
                    <strong><?= $escape($ky_thi["ten_ky_thi"]) ?> · <?= $escape($ky_thi["ten_mon"]) ?></strong>
                    <span><?= $escape($ky_thi["ho_ten"]) ?> · Bài làm của bạn</span>
                </div>
                <span class="progress-copy"><strong id="answeredCount"><?= $so_cau_da_tra_loi ?></strong>/<?= $so_cau_hoi ?> câu đã trả lời</span>
            </section>

            <div class="exam-workspace">
                <section class="question-card" aria-label="Nội dung câu hỏi">
                    <?php foreach ($cau_hoi as $index => $item): ?>
                        <?php $so_thu_tu = $index + 1; ?>
                        <article class="question-panel" id="questionPanel<?= $so_thu_tu ?>" data-question="<?= $so_thu_tu ?>" <?= $so_thu_tu === (int) $cau_hien_tai ? "" : "hidden" ?>>
                            <div class="question-card-header">
                                <span class="question-number-label">Câu <?= $so_thu_tu ?> / <?= $so_cau_hoi ?></span>
                                <span class="save-indicator<?= $item["dap_an_chon"] !== null ? " is-saved" : "" ?>" id="saveStatus<?= $item["id"] ?>" aria-live="polite">
                                    <?= $item["dap_an_chon"] !== null ? "Đã lưu" : "Chưa trả lời" ?>
                                </span>
                            </div>
                            <h2 class="question-content"><?= nl2br($escape($item["noi_dung"])) ?></h2>

                            <form class="answer-form" method="post" action="lam_bai.php?ky_thi_id=<?= (int) $id_ky_thi ?>&cau=<?= $so_thu_tu ?>">
                                <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                                <input type="hidden" name="hanh_dong" value="luu_dap_an">
                                <input type="hidden" name="cau_hoi_id" value="<?= (int) $item["id"] ?>">
                                <div class="answer-list">
                                    <?php foreach ($cac_dap_an as $chu_cai => $cot_dap_an): ?>
                                        <?php $da_chon = $item["dap_an_chon"] === $chu_cai; ?>
                                        <label class="answer-option<?= $da_chon ? " is-selected" : "" ?>">
                                            <input type="radio" name="dap_an" value="<?= $chu_cai ?>" <?= $da_chon ? "checked" : "" ?>>
                                            <span class="answer-letter"><?= $chu_cai ?>.</span>
                                            <span><?= nl2br($escape($item[$cot_dap_an])) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <noscript><button class="btn btn-outline-primary btn-sm noscript-save" type="submit">Lưu đáp án</button></noscript>
                            </form>

                            <div class="question-controls">
                                <?php if ($so_thu_tu > 1): ?>
                                    <button class="btn btn-outline-primary btn-sm question-prev" type="button" data-target="<?= $so_thu_tu - 1 ?>">
                                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Câu trước
                                    </button>
                                <?php else: ?>
                                    <span></span>
                                <?php endif; ?>
                                <?php if ($so_thu_tu < $so_cau_hoi): ?>
                                    <button class="btn btn-primary btn-sm question-next" type="button" data-target="<?= $so_thu_tu + 1 ?>">
                                        Câu tiếp theo<i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="small text-secondary">Đã đến câu cuối</span>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <aside class="question-nav-card" aria-label="Danh sách câu hỏi">
                    <h2>Danh sách câu hỏi</h2>
                    <p>Chọn số câu để chuyển nhanh.</p>
                    <div class="question-number-grid">
                        <?php foreach ($cau_hoi as $index => $item): ?>
                            <?php
                            $so_thu_tu = $index + 1;
                            $class_number = "question-number";
                            if ($item["dap_an_chon"] !== null) {
                                $class_number .= " is-answered";
                            }
                            if ($so_thu_tu === (int) $cau_hien_tai) {
                                $class_number .= " is-current";
                            }
                            ?>
                            <button class="<?= $class_number ?>" type="button" data-target="<?= $so_thu_tu ?>" aria-label="Câu <?= $so_thu_tu ?><?= $item["dap_an_chon"] !== null ? ", đã trả lời" : ", chưa trả lời" ?>"><?= $so_thu_tu ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="question-legend">
                        <span class="legend-item"><span class="legend-dot is-answered"></span>Đã trả lời</span>
                        <span class="legend-item"><span class="legend-dot"></span>Chưa trả lời</span>
                    </div>
                    <button class="btn btn-danger w-100 mt-3" id="submitExam" type="button">
                        <i class="bi bi-send-check me-1" aria-hidden="true"></i>Nộp bài
                    </button>
                    <p class="autosave-note">Lựa chọn được lưu tự động. Bài thi chưa được nộp hoặc chấm điểm.</p>
                </aside>
            </div>
        </main>
    </div>

    <script>
        let deadlineUnix = <?= (int) $thoi_gian_het_han ?>;
        let serverNowUnix = <?= (int) $now ?>;
        let serverSyncAt = performance.now();
        const examTimer = document.getElementById("examTimer");
        const timerValue = document.getElementById("timerValue");
        const answeredCount = document.getElementById("answeredCount");
        let secondsRemaining = Math.max(0, deadlineUnix - serverNowUnix);
        let expired = false;
        let saveQueue = Promise.resolve();
        const saveFailures = new Set();
        let submitting = false;
        const submitButton = document.getElementById("submitExam");

        function formatTime(seconds) {
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            const remainder = seconds % 60;
            const pad = function (value) { return String(value).padStart(2, "0"); };
            return hours > 0
                ? pad(hours) + ":" + pad(minutes) + ":" + pad(remainder)
                : pad(minutes) + ":" + pad(remainder);
        }

        function updateTimer() {
            secondsRemaining = Math.max(
                0,
                Math.ceil(deadlineUnix - (serverNowUnix + (performance.now() - serverSyncAt) / 1000))
            );
            timerValue.textContent = formatTime(secondsRemaining);
            if (secondsRemaining <= 60) {
                examTimer.classList.add("is-low");
            }
            if (secondsRemaining <= 0 && !expired) {
                expired = true;
                document.querySelectorAll(".answer-form input, .answer-form button").forEach(function (input) {
                    input.disabled = true;
                });
                document.querySelectorAll(".question-prev, .question-next, .question-number").forEach(function (button) {
                    button.disabled = true;
                });
                document.querySelectorAll(".save-indicator").forEach(function (status) {
                    status.textContent = "Đã hết giờ";
                    status.classList.add("is-error");
                });
                submitExam(true);
            }
        }

        updateTimer();
        window.setInterval(function () {
            updateTimer();
        }, 1000);

        async function synchronizeTimer() {
            if (submitting || document.visibilityState === "hidden") return;
            const requestStartedAt = performance.now();
            try {
                const payload = new URLSearchParams({
                    csrf_token: <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    hanh_dong: "dong_bo_thoi_gian"
                });
                const response = await fetch(window.location.href, {
                    method: "POST",
                    body: payload,
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    credentials: "same-origin",
                    cache: "no-store"
                });
                const result = await response.json();
                if (result.redirect) {
                    window.location.assign(result.redirect);
                    return;
                }
                if (!response.ok || !Number.isFinite(Number(result.deadline_unix)) ||
                    !Number.isFinite(Number(result.server_now_unix))) {
                    throw new Error(result.error || "Không thể đồng bộ thời gian thi.");
                }

                const responseReceivedAt = performance.now();
                deadlineUnix = Number(result.deadline_unix);
                serverNowUnix = Number(result.server_now_unix)
                    + (responseReceivedAt - requestStartedAt) / 1000;
                serverSyncAt = responseReceivedAt;
                updateTimer();
            } catch (error) {
                if (!expired) {
                    window.setTimeout(synchronizeTimer, 3000);
                }
            }
        }

        synchronizeTimer();
        document.addEventListener("visibilitychange", function () {
            if (document.visibilityState === "visible") {
                synchronizeTimer();
                updateTimer();
            }
        });

        function showQuestion(number) {
            const selected = document.getElementById("questionPanel" + number);
            if (!selected || expired) return;
            document.querySelectorAll(".question-panel").forEach(function (panel) {
                panel.hidden = panel !== selected;
            });
            document.querySelectorAll(".question-number").forEach(function (button) {
                button.classList.toggle("is-current", Number(button.dataset.target) === number);
            });
            const url = new URL(window.location.href);
            url.searchParams.set("cau", String(number));
            window.history.replaceState(null, "", url);
            selected.scrollIntoView({ block: "nearest", behavior: "smooth" });
        }

        document.querySelectorAll(".question-number, .question-prev, .question-next").forEach(function (button) {
            button.addEventListener("click", function () {
                showQuestion(Number(button.dataset.target));
            });
        });

        document.querySelectorAll(".answer-form").forEach(function (form) {
            const radioButtons = form.querySelectorAll('input[type="radio"]');
            const questionId = form.elements.cau_hoi_id.value;
            const status = document.getElementById("saveStatus" + questionId);
            const numberButton = document.querySelector('.question-number[data-target="' + form.closest(".question-panel").dataset.question + '"]');

            form.addEventListener("change", function (event) {
                if (event.target.name !== "dap_an" || expired) return;
                const selected = event.target;
                form.querySelectorAll(".answer-option").forEach(function (label) {
                    label.classList.toggle("is-selected", label.contains(selected));
                });
                numberButton.classList.add("is-answered");
                numberButton.setAttribute("aria-label", "Câu " + numberButton.dataset.target + ", đã trả lời");
                status.textContent = "Đang lưu...";
                status.classList.remove("is-saved", "is-error");
                const payload = new FormData(form);
                saveQueue = saveQueue.then(async function () {
                    const response = await fetch(form.action, {
                        method: "POST",
                        body: payload,
                        headers: { "X-Requested-With": "XMLHttpRequest" },
                        credentials: "same-origin"
                    });
                    const result = await response.json();
                    if (result.redirect) {
                        window.location.assign(result.redirect);
                        return;
                    }
                    if (!response.ok || !result.saved) {
                        throw new Error(result.error || "Không thể lưu đáp án.");
                    }
                    saveFailures.delete(questionId);
                    status.textContent = "Đã lưu";
                    status.classList.add("is-saved");
                    updateAnsweredCount();
                }).catch(function (error) {
                    saveFailures.add(questionId);
                    status.textContent = error.message;
                    status.classList.add("is-error");
                });
            });

            form.addEventListener("submit", function (event) {
                if (!window.fetch) return;
                event.preventDefault();
                const checked = form.querySelector('input[name="dap_an"]:checked');
                if (checked) checked.dispatchEvent(new Event("change", { bubbles: true }));
            });
        });

        function updateAnsweredCount() {
            answeredCount.textContent = String(document.querySelectorAll(".question-number.is-answered").length);
        }

        async function submitExam(automatic) {
            if (submitting) return;
            const answered = document.querySelectorAll(".question-number.is-answered").length;
            const unanswered = <?= $so_cau_hoi ?> - answered;
            if (!automatic && !window.confirm(
                "Bạn đã trả lời " + answered + " câu, còn " + unanswered +
                " câu chưa trả lời. Bạn có chắc muốn nộp bài không?"
            )) {
                return;
            }

            submitting = true;
            submitButton.disabled = true;
            document.querySelectorAll(".answer-form input, .answer-form button, .question-prev, .question-next, .question-number").forEach(function (control) {
                control.disabled = true;
            });
            try {
                await saveQueue;
                if (!automatic && saveFailures.size > 0) {
                    throw new Error("Một số đáp án chưa lưu được. Hãy chọn lại các câu đang báo lỗi rồi thử nộp lại.");
                }

                const payload = new URLSearchParams({
                    csrf_token: <?= json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    hanh_dong: automatic ? "het_gio" : "nop_bai"
                });
                const response = await fetch(window.location.href, {
                    method: "POST",
                    body: payload,
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    credentials: "same-origin"
                });
                const result = await response.json();
                if (result.redirect) {
                    window.location.assign(result.redirect);
                    return;
                }
                if (response.status === 409 && Number(result.seconds_remaining) > 0 && automatic) {
                    secondsRemaining = Number(result.seconds_remaining);
                    expired = false;
                    document.querySelectorAll(".answer-form input, .answer-form button, .question-prev, .question-next, .question-number").forEach(function (control) {
                        control.disabled = false;
                    });
                    submitButton.disabled = false;
                    submitting = false;
                    updateTimer();
                    window.setTimeout(function () { submitExam(true); }, (secondsRemaining + 1) * 1000);
                    return;
                }
                if (!response.ok || !result.submitted) {
                    throw new Error(result.error || "Không thể nộp bài lúc này.");
                }
            } catch (error) {
                if (!automatic && !expired) {
                    window.alert(error.message);
                }
                if (automatic || expired) {
                    window.setTimeout(function () { submitExam(true); }, 3000);
                } else {
                    document.querySelectorAll(".answer-form input, .answer-form button, .question-prev, .question-next, .question-number").forEach(function (control) {
                        control.disabled = false;
                    });
                }
                submitButton.disabled = expired;
                submitting = false;
            }
        }

        submitButton.addEventListener("click", function () {
            submitExam(false);
        });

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
