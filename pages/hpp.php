<?php
// hpp.php — Fitur HPP Produk telah dinonaktifkan
require_once __DIR__ . '/../auth_check.php';

setFlash('info', 'Fitur HPP Produk telah dinonaktifkan.');
header('Location: dashboard.php');
exit;
