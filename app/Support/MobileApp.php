<?php

namespace App\Support;

/**
 * The offline Android collection app (public/mobile).
 * Bump VERSION together with CACHE_VERSION in public/mobile/sw.js after changing its files,
 * so phones download the new version.
 */
final class MobileApp
{
    public const VERSION = '1.2.10';
}
