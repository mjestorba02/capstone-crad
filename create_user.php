<?php
// Accounts are now created in User Management (Super Admin / Admin only).
require_once 'db.php';
header('Location: user_management.php');
exit;
