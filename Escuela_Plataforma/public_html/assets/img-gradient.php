<?php
declare(strict_types=1);

$name = $_GET['name'] ?? 'EduNova';
$hash = substr(md5($name), 0, 6);
$colorA = '#' . $hash;
$colorB = '#' . substr(md5(strrev($name)), 0, 6);

header('Content-Type: image/svg+xml');
echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 700">';
echo '<defs><linearGradient id="g" x1="0" x2="1" y1="0" y2="1"><stop stop-color="' . htmlspecialchars($colorA) . '"/><stop offset="1" stop-color="' . htmlspecialchars($colorB) . '"/></linearGradient></defs>';
echo '<rect width="1200" height="700" fill="url(#g)"/>';
echo '<circle cx="930" cy="140" r="190" fill="rgba(255,255,255,.18)"/>';
echo '<circle cx="150" cy="570" r="230" fill="rgba(0,0,0,.16)"/>';
echo '<text x="70" y="380" fill="white" font-family="Arial, sans-serif" font-size="96" font-weight="700">' . htmlspecialchars(substr($name, 0, 18)) . '</text>';
echo '</svg>';
