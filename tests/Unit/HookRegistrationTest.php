<?php

/**
 * What the plugin registers on WordPress hooks when its file loads.
 *
 * @see uamswp-per-site-wayfinding.php
 */

declare(strict_types=1);

use Tests\Support\PluginHooks;

it('registers exactly these hooks, in this order, with these priorities and argument counts', function (): void {
    PluginHooks::load();

    expect(PluginHooks::summary())->toBe(PluginHooks::EXPECTED);
});

it('registers one activation hook, for the plugin file itself', function (): void {
    $activation = PluginHooks::activation();

    expect($activation)->toHaveCount(1)
        ->and($activation[0]['file'])->toBe(realpath(__DIR__.'/../../uamswp-per-site-wayfinding.php'));
});
