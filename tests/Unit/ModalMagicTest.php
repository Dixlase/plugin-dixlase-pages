<?php

/**
 * This file is part of the Dixlase Pages plugin.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 */
namespace Plugins\DixlasePages\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The strict (CSP) Alpine build evaluates expressions against Alpine's
 * scope only, so a bare openModal() / closeModal() on window is an
 * "Undefined variable" there and the button does nothing. The views call
 * core's $openModal / $closeModal magics instead (#185).
 *
 * Pure file reads: no framework boot, no database.
 */
class ModalMagicTest extends TestCase
{
    public function test_no_view_calls_the_modal_helpers_on_window(): void
    {
        $offenders = [];
        $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views'));

        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/(?<![$\w.])(openModal|closeModal)\(/', $line)) {
                    $offenders[] = substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1).':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'Use $openModal() / $closeModal() so the strict Alpine build can evaluate it');
    }
}
