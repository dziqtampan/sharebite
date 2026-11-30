<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

// Keep old bookmarks working, while centralizing log access for administrators.
require_role('admin');
redirect('dashboard/admin/logs.php?tab=execution');
