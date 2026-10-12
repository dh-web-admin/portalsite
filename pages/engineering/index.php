<?php
// Fallback for web servers that don't honor .htaccess's custom DirectoryIndex
// (view.php index.php). Railway's Apache config may not grant AllowOverride
// for the Indexes directive, in which case only index.php is ever found.
require __DIR__ . '/view.php';
