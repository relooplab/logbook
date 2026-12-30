<?php

namespace App\Support;

/**
 * Registry ikon Lucide (nama kebab-case) → inner markup SVG.
 *
 * Data dihasilkan dari paket lucide-react (versi yang sama dengan sisi React)
 * dan disimpan di resources/icons/lucide.php. Dipakai oleh komponen Blade
 * <x-icon name="..." /> agar ikon server-rendered dan React memakai set yang sama.
 */
class LucideIcons
{
    /** @var array<string, string>|null */
    private static ?array $icons = null;

    /**
     * Inner SVG markup untuk nama ikon Lucide, atau string kosong bila tidak ada.
     */
    public static function body(string $name): string
    {
        return self::all()[$name] ?? '';
    }

    public static function has(string $name): bool
    {
        return isset(self::all()[$name]);
    }

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$icons === null) {
            self::$icons = require resource_path('icons/lucide.php');
        }

        return self::$icons;
    }
}
