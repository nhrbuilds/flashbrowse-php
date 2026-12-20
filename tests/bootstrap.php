<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

/** The repository root, which holds spec/ and pins/ beside the package. */
$specRoot = dirname(__DIR__);
define('FLASHBROWSE_REPO_ROOT', realpath($specRoot) ?: $specRoot);
define('FLASHBROWSE_PHP_ROOT', dirname(__DIR__));

$fake = __DIR__ . '/Fixtures/fake-flashbrowse.php';
if (is_file($fake)) {
    @chmod($fake, 0755);
}
$server = __DIR__ . '/Fixtures/fake-mcp-server.php';
if (is_file($server)) {
    @chmod($server, 0755);
}
