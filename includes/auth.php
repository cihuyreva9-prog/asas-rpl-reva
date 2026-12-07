<?php
require_once __DIR__ . '/../config/database.php'; require_once __DIR__ . '/functions.php';
if (!current_user()) redirect('../auth/login.php');
function require_role(array $roles): void { if (!in_array(current_user()['role'] ?? '', $roles, true)) { http_response_code(403); exit('Anda tidak memiliki akses ke halaman ini.'); } }
