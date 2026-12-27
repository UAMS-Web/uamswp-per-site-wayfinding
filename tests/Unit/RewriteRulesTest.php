<?php

/**
 * The init rewrite rules and the query variables that route /llms.txt and /llms-full.txt.
 *
 * @see uamswp-per-site-wayfinding.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use Tests\Support\OptionStore;
use Tests\Support\PluginHooks;

use function Brain\Monkey\Functions\when;

it('adds a top-priority rewrite rule for each of the two files on init', function (): void {
    Functions\expect('add_rewrite_rule')->once()->with('^llms\.txt$', 'index.php?llms_txt=1', 'top');
    Functions\expect('add_rewrite_rule')->once()->with('^llms-full\.txt$', 'index.php?llms_full_txt=1', 'top');

    PluginHooks::callback('action', 'init')();
});

it('appends the two query variables after the existing ones', function (): void {
    expect(PluginHooks::callback('filter', 'query_vars')(['p', 'page']))
        ->toBe(['p', 'page', 'llms_txt', 'llms_full_txt']);
});

it('records a new activation, adds the same two rules, then flushes without a hard rewrite, on activation', function (): void {
    Functions\expect('wp_generate_uuid4')->once()->andReturn('second-activation');
    Functions\expect('update_site_option')->once()->with('ptxt_activation_id', 'second-activation');
    Functions\expect('add_rewrite_rule')->once()->with('^llms\.txt$', 'index.php?llms_txt=1', 'top');
    Functions\expect('add_rewrite_rule')->once()->with('^llms-full\.txt$', 'index.php?llms_full_txt=1', 'top');
    Functions\expect('flush_rewrite_rules')->once()->with(false);

    PluginHooks::activation()[0]['callback']();
});

it('flushes a site once, then stores the flag, when its flag is not current', function (?string $stored): void {
    OptionStore::install();
    when('wp_installing')->justReturn(false);
    when('wp_is_recovery_mode')->justReturn(false);

    OptionStore::$siteOptions = ['ptxt_activation_id' => 'second-activation'];
    if ($stored !== null) {
        OptionStore::$options = ['ptxt_rewrite_flag' => $stored];
    }

    Functions\expect('flush_rewrite_rules')->once()->with(false)->andReturnUsing(function (): void {
        // A flush that fails part way must leave the flag as it was, so the next load tries again.
        expect(OptionStore::$updates)->toBe([]);
    });

    PluginHooks::callback('action', 'wp_loaded')();

    expect(OptionStore::$updates)->toBe([['ptxt_rewrite_flag', PTXT_VERSION.' second-activation']]);
})->with([
    'a site that never flushed, such as a new one' => [null],
    'a plugin update' => ['0.0.1 second-activation'],
    'the plugin turned off and on again' => [fn (): string => PTXT_VERSION.' first-activation'],
]);

it('flushes a network updated in place, which has no activation ID yet', function (): void {
    OptionStore::install();
    when('wp_installing')->justReturn(false);
    when('wp_is_recovery_mode')->justReturn(false);
    Functions\expect('flush_rewrite_rules')->once()->with(false);

    PluginHooks::callback('action', 'wp_loaded')();

    expect(OptionStore::$reads)->toBe([['ptxt_rewrite_flag', '']])
        ->and(OptionStore::$updates)->toBe([['ptxt_rewrite_flag', PTXT_VERSION.' ']]);
});

it('neither flushes nor stores the flag while a site may be loaded without its own plugins', function (bool $installing, bool $recovery, bool $cli): void {
    OptionStore::install();
    when('wp_installing')->justReturn($installing);
    when('wp_is_recovery_mode')->justReturn($recovery);
    if ($cli) {
        do_action('cli_init');
    }

    Functions\expect('flush_rewrite_rules')->never();

    PluginHooks::callback('action', 'wp_loaded')();

    expect(OptionStore::$updates)->toBe([]);
})->with([
    'an install or a network upgrade' => [true, false, false],
    'recovery mode' => [false, true, false],
    'WP-CLI' => [false, false, true],
]);

it('leaves the rules alone when the site has flushed for this version and activation', function (): void {
    OptionStore::install();
    OptionStore::$siteOptions = ['ptxt_activation_id' => 'second-activation'];
    OptionStore::$options = ['ptxt_rewrite_flag' => PTXT_VERSION.' second-activation'];
    when('wp_installing')->justReturn(false);
    when('wp_is_recovery_mode')->justReturn(false);

    Functions\expect('flush_rewrite_rules')->never();

    PluginHooks::callback('action', 'wp_loaded')();

    expect(OptionStore::$updates)->toBe([]);
});

it('keeps the version constant the same as the plugin header', function (): void {
    $source = (string) file_get_contents(__DIR__.'/../../uamswp-per-site-wayfinding.php');

    expect(preg_match('/^ \* Version:\s+(\S+)\s*$/m', $source, $header))->toBe(1)
        ->and(PTXT_VERSION)->toBe($header[1] ?? null);
});
