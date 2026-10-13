<?php
// Fallback for web servers that don't honor .htaccess's custom DirectoryIndex
// (view.php index.php). Every link to this page points at view.php directly,
// so this is defense-in-depth, not load-bearing.
require __DIR__ . '/view.php';
