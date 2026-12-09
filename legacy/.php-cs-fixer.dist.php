<?php

/**
 * Code style for every PHP file of ATIERA: PSR-12, the standard style of modern PHP.
 *
 *   composer lint      check the style (CI runs this; it changes nothing)
 *   composer lint:fix  fix the style in place
 *
 * The fixer is installed on its own in tools/php-cs-fixer (composer install --working-dir=tools/php-cs-fixer),
 * so its packages never change the ones the app runs on.
 *
 * Only rules that change layout are used (spaces, indentation, braces, blank lines, keyword case), never the
 * meaning of the code, so a fix can never change what a page does or prints.
 */
$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__)
    ->name('*.php')
    ->exclude([
        'vendor',
        'node_modules',
        'storage',
        'lib',          // third-party code (PHPGangsta Google Authenticator), kept as its authors wrote it
        'tools/php-cs-fixer',
        'python',
    ])
    ->ignoreDotFiles(false)
    ->ignoreVCSIgnored(true);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/storage/cache/.php-cs-fixer.cache');
