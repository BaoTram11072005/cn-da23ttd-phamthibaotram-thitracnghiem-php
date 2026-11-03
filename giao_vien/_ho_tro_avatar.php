<?php

function hien_thi_avatar_giao_vien(
    ?string $ten_tep,
    string $ho_ten,
    string $lop_avatar = "profile-avatar",
    ?string $thu_muc_avatar_tuy_chon = null
): string
{
    if (
        is_string($ten_tep)
        && preg_match(
            '#\Auploads/avatars/([a-f0-9]{32}\.(?:jpg|png|webp))\z#',
            $ten_tep,
            $matches
        ) === 1
    ) {
        $thu_muc_du_an = realpath(dirname(__DIR__));
        $thu_muc_avatar = realpath(
            $thu_muc_avatar_tuy_chon
                ?? (__DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "avatars")
        );
        $thu_muc_du_an_chuan_hoa = $thu_muc_du_an === false
            ? false
            : rtrim(str_replace("\\", "/", $thu_muc_du_an), "/");
        $thu_muc_avatar_chuan_hoa = $thu_muc_avatar === false
            ? false
            : rtrim(str_replace("\\", "/", $thu_muc_avatar), "/");
        $la_thu_muc_avatar_hop_le = false;
        $duong_dan_tuong_doi = "";

        if (
            $thu_muc_du_an_chuan_hoa !== false
            && $thu_muc_avatar_chuan_hoa !== false
        ) {
            $prefix_du_an = $thu_muc_du_an_chuan_hoa . "/";
            $nam_trong_du_an = DIRECTORY_SEPARATOR === "\\"
                ? stripos($thu_muc_avatar_chuan_hoa, $prefix_du_an) === 0
                : strpos($thu_muc_avatar_chuan_hoa, $prefix_du_an) === 0;

            if ($nam_trong_du_an) {
                $duong_dan_tuong_doi = substr($thu_muc_avatar_chuan_hoa, strlen($prefix_du_an));
                $la_thu_muc_avatar_hop_le = preg_match(
                    '#\A[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\z#',
                    $duong_dan_tuong_doi
                ) === 1;
            }
        }
        $duong_dan_anh = $thu_muc_avatar === false
            ? false
            : realpath($thu_muc_avatar . DIRECTORY_SEPARATOR . $matches[1]);

        if (
            $la_thu_muc_avatar_hop_le
            && $duong_dan_anh !== false
            && is_file($duong_dan_anh)
            && (
                DIRECTORY_SEPARATOR === "\\"
                    ? strcasecmp(dirname($thu_muc_avatar_chuan_hoa), $thu_muc_du_an_chuan_hoa) === 0
                        || stripos($thu_muc_avatar_chuan_hoa, $thu_muc_du_an_chuan_hoa . "/") === 0
                    : dirname($thu_muc_avatar_chuan_hoa) === $thu_muc_du_an_chuan_hoa
                        || strpos($thu_muc_avatar_chuan_hoa, $thu_muc_du_an_chuan_hoa . "/") === 0
            )
            && (
                DIRECTORY_SEPARATOR === "\\"
                    ? strcasecmp(dirname(str_replace("\\", "/", $duong_dan_anh)), $thu_muc_avatar_chuan_hoa) === 0
                    : dirname($duong_dan_anh) === $thu_muc_avatar
            )
        ) {
            $document_root = isset($_SERVER["DOCUMENT_ROOT"]) && is_string($_SERVER["DOCUMENT_ROOT"])
                ? realpath($_SERVER["DOCUMENT_ROOT"])
                : false;
            $project_root = realpath(dirname(__DIR__));
            $project_root_url = "";
            $root_url_resolved = false;

            if ($document_root !== false && $project_root !== false) {
                $document_root = rtrim(str_replace("\\", "/", $document_root), "/");
                $project_root = rtrim(str_replace("\\", "/", $project_root), "/");

                if (
                    DIRECTORY_SEPARATOR === "\\"
                        ? strcasecmp($project_root, $document_root) === 0
                        : $project_root === $document_root
                ) {
                    $project_root_url = "";
                    $root_url_resolved = true;
                } else {
                    $document_root_prefix = $document_root . "/";
                    $is_inside_document_root = DIRECTORY_SEPARATOR === "\\"
                        ? stripos($project_root, $document_root_prefix) === 0
                        : strpos($project_root, $document_root_prefix) === 0;

                    if ($is_inside_document_root) {
                        $project_root_url = substr($project_root, strlen($document_root));
                        $root_url_resolved = true;
                    }
                }
            }

            if (!$root_url_resolved) {
                $script_name = isset($_SERVER["SCRIPT_NAME"]) && is_string($_SERVER["SCRIPT_NAME"])
                    ? str_replace("\\", "/", $_SERVER["SCRIPT_NAME"])
                    : "";
                $project_root_url = dirname(dirname($script_name));
                $project_root_url = $project_root_url === "/" || $project_root_url === "."
                    ? ""
                    : "/" . trim($project_root_url, "/");
            }

            return '<img class="' . htmlspecialchars($lop_avatar . " profile-avatar-image", ENT_QUOTES, "UTF-8") . '" src="'
                . htmlspecialchars(rtrim($project_root_url, "/") . "/" . $duong_dan_tuong_doi . "/", ENT_QUOTES, "UTF-8")
                . htmlspecialchars($matches[1], ENT_QUOTES, "UTF-8")
                . '" alt="" aria-hidden="true">';
        }
    }

    $initial = function_exists("mb_substr")
        ? mb_substr($ho_ten, 0, 1, "UTF-8")
        : substr($ho_ten, 0, 1);

    return '<span class="' . htmlspecialchars($lop_avatar, ENT_QUOTES, "UTF-8") . '" aria-hidden="true">'
        . htmlspecialchars($initial, ENT_QUOTES, "UTF-8")
        . '</span>';
}
