<?php
require_once 'config.php';
$target = (($_GET['section'] ?? '') === 'privacy') ? 'privacy.php' : 'terms.php';
header('Location: ' . $target, true, 302);
exit;
