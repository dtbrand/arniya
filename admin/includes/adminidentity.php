<?php
$admIdentity = $_SESSION['admin_user'] ?? $_SESSION['admin'] ?? [];
$admEscape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$admDisplayName = $admEscape($admIdentity['name'] ?? 'Administrator');
$admDisplayEmail = $admEscape($admIdentity['email'] ?? '');
$admDisplayRole = $admEscape(ucwords(str_replace('_', ' ', $admIdentity['role'] ?? $_SESSION['admin_role'] ?? 'Staff')));
