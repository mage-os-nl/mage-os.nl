<?php declare(strict_types=1);

namespace MageOsNl {
    function parse_ini_file($filename)
    {
        return ['EVENTBRITE_PRIVATE_TOKEN' => 'test-token'];
    }

    function fopen($url, $mode, $useIncludePath, $context)
    {
        throw new \RuntimeException('The removed export route attempted an API request.');
    }
}

namespace {
    $_SERVER = [
        'HTTP_HOST' => 'nl.mage-os.org',
        'HTTPS' => 'on',
        'REQUEST_URI' => $argv[1] ?? '/eventbrite?id=123&format=json',
        'REQUEST_METHOD' => 'GET',
    ];
    parse_str(parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY) ?? '', $_GET);
    $_REQUEST = $_GET;
    $_COOKIE = [];

    chdir(__DIR__ . '/../pub');
    ob_start();
    try {
        require 'index.php';
        $html = ob_get_clean();
    } catch (\Throwable $error) {
        ob_end_clean();
        fwrite(STDERR, "FAIL: {$error->getMessage()}\n");
        exit(1);
    }

    if (!str_contains($html, '<!DOCTYPE HTML>') || !str_contains($html, 'Mage-OS')) {
        fwrite(STDERR, "FAIL: Former export URLs must render the normal website fallback.\n");
        exit(1);
    }

    echo "Former export URL renders the website without API access\n";
}
