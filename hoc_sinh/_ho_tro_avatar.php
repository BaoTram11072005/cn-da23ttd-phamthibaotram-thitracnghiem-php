<?php

function hien_thi_avatar_hoc_sinh(?string $ten_tep, string $ho_ten): string
{
    if (
        is_string($ten_tep)
        && preg_match(
            '#\Auploads/avatars/([a-f0-9]{32}\.(?:jpg|png|webp))\z#',
            $ten_tep,
            $matches
        ) === 1
    ) {
        return '<img class="profile-avatar profile-avatar-image" src="uploads/avatars/'
            . htmlspecialchars($matches[1], ENT_QUOTES, "UTF-8")
            . '" alt="" aria-hidden="true">';
    }

    $initial = function_exists("mb_substr")
        ? mb_substr($ho_ten, 0, 1, "UTF-8")
        : substr($ho_ten, 0, 1);

    return '<span class="profile-avatar" aria-hidden="true">'
        . htmlspecialchars($initial, ENT_QUOTES, "UTF-8")
        . '</span>';
}
