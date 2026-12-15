<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/** Web app manifest — ให้พนักงาน "เพิ่มไปหน้าจอหลัก" แล้วเปิดตรงไปหน้าลงเวลาเหมือนแอป */
class ManifestController
{
    public function __invoke(): JsonResponse
    {
        $icon = file_exists(public_path('images/acme-mark.png'))
            ? ['src' => asset('images/acme-mark.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any']
            : ['src' => asset('images/acme-mark-fallback.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];

        return response()->json([
            'name' => 'ACME HR — ลงเวลา',
            'short_name' => 'ACME HR',
            'lang' => 'th',
            'start_url' => '/admin/check-in',
            'scope' => '/admin',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#F6F9FA',
            'theme_color' => '#0878A4',
            'icons' => [$icon],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
