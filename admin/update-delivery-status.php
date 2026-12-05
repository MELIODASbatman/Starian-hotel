<?php
require_once __DIR__ . "/includes/auth.php";

http_response_code(403);
header("Content-Type: text/plain; charset=UTF-8");
exit("Delivery status can only be updated by the chef.");
