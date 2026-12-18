<?php
require __DIR__ . '/includes/common.php';

redirect(current_user() ? 'dashboard.php' : 'login.php');
