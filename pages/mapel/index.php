<?php
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
$queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
redirect(base_url('/pages/jabatan/index.php' . $queryString));
