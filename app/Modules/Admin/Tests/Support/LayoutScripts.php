<?php

declare(strict_types=1);

namespace App\Modules\Admin\Tests\Support;

/**
 * Scripts the browser tests run in a page to measure its layout: whether it scrolls sideways and whether some texts
 * are whole on the screen without scrolling.
 */
final class LayoutScripts
{
    /**
     * How many pixels the page scrolls sideways.
     */
    public const string PAGE_OVERFLOW = 'document.documentElement.scrollWidth - window.innerWidth';

    /**
     * How many pixels the page's table scrolls sideways, or null without a table.
     */
    public const string TABLE_OVERFLOW = '(() => { const table = document.querySelector("main .fi-ta-content-ctn"); return table === null ? null : table.scrollWidth - table.clientWidth; })()';

    /**
     * The texts, out of the given ones, that are not whole on the screen without scrolling.
     *
     * @param  list<string>  $texts
     */
    public static function textsOutOfView(array $texts): string
    {
        return '(() => '.json_encode($texts, JSON_THROW_ON_ERROR).'.filter((text) => ! [...document.querySelectorAll("main *")].some((element) => {'
            .' const box = element.getBoundingClientRect();'
            .' return element.textContent.trim() === text && box.height > 0 && box.top >= 0 && box.bottom <= window.innerHeight; })))()';
    }
}
