<?php
// Router for the PHP built-in server. Start with:
//   php -S 127.0.0.1:8080 router.php
// It blocks direct URL access to internal folders (keys and uploaded PDFs);
// everything else is served as usual.
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (preg_match('#^/(config|includes|scripts|sql|storage)(/|$)#i', $path)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}
return false;
