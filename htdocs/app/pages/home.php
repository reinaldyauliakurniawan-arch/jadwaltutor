<?php
defined('APP') || exit;
redirect(is_admin() ? '/dashboard' : '/absen');
