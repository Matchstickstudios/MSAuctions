<?php
/** Error page for addresses that do not exist (404) or may not be opened (403). Apache sends visitors here, see .htaccess. */
require __DIR__ . '/includes/bootstrap.php';
$code = (int)($_SERVER['REDIRECT_STATUS'] ?? 404);
$home = ['Go to the home page' => url('index.php')];
if ($code === 403) stop_page(403, 'No ball', 'You cannot open this', 'This address is not for visitors.', $home);
if ($code >= 500) stop_page($code, 'Rain stopped play', 'Something went wrong', 'Please try again in a few minutes.', $home);
stop_page(404, 'Clean bowled', 'This page does not exist', 'The link may be old or typed wrongly.', $home);
