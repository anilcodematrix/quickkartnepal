<?php
// Shows the user's photo. With no photo, shows the first letters of their name in a circle.
// $class is "avatar" (small, top bar) or "avatar avatar-big" (profile page).
function showAvatar($name, $photo, $class = 'avatar')
{
    if ($photo && file_exists(dirname(__DIR__) . '/' . $photo)) {
        echo '<img src="' . BASE_URL . htmlspecialchars($photo) . '" alt="" class="' . $class . '">';
        return;
    }

    // "Anil Sharma" gives "AS"
    $words = explode(' ', trim($name));
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1] ?? '', 0, 1));

    echo '<span class="' . $class . '">' . htmlspecialchars($initials) . '</span>';
}
