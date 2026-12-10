<?php declare(strict_types=1);

require __DIR__ . '/../app.php';

$malicious = ($argv[1] ?? '') === 'malicious';
$_SERVER = [
    'HTTPS' => 'on',
    'HTTP_HOST' => $malicious ? 'nl.mage-os.org" data-audit="host' : 'nl.mage-os.org',
    'REQUEST_URI' => $malicious
        ? '/audit" data-audit="path?x=1&y=2'
        : '/directory?search=alpha&sort=name_desc',
];
$_GET = ['language' => $argv[2] ?? 'nl'];
$_ENV['image_folder'] = dirname(__DIR__) . '/pub/images/';

ob_start();
require __DIR__ . '/../templates/html.php';
$html = ob_get_clean();

if ($malicious) {
    if (preg_match('/<[^>]*\sdata-audit="/', $html)) {
        fwrite(STDERR, "FAIL: Request values injected an HTML attribute.\n");
        exit(1);
    }

    if (!str_contains($html, '&quot; data-audit=&quot;path?x=1&amp;y=2')) {
        fwrite(STDERR, "FAIL: The language link must preserve escaped request data.\n");
        exit(1);
    }
} else {
    $language = $_GET['language'];
    $alternateLanguage = $language === 'en' ? 'nl' : 'en';
    $expectedLinks = [
        '<link rel="canonical" href="https://nl.mage-os.org/' . $language . '/directory" />',
        'href="/' . $alternateLanguage . '/directory?search=alpha&amp;sort=name_desc"',
        'content="https://nl.mage-os.org/images/mage-os-nl-logo.png"',
    ];
    foreach ($expectedLinks as $link) {
        if (!str_contains($html, $link)) {
            fwrite(STDERR, "FAIL: A normal URL was not preserved and escaped correctly.\n");
            exit(1);
        }
    }
}

echo "URL attribute escaping checks passed\n";
