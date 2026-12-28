<?php

namespace App\Support;

class AppAgent
{
    public static function userAgent(): string
    {
        $buildDate = trim((string) config('app.build_date', ''));

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $buildDate, $matches)
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return 'CertDrawer/' . $matches[1] . '-' . $matches[2] . '-' . $matches[3];
        }

        return 'CertDrawer/dev';
    }
}
