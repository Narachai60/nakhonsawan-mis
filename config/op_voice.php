<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OP VOICE Source API
    |--------------------------------------------------------------------------
    |
    | API Key จะถูกเรียกใช้เฉพาะจาก Laravel Server เท่านั้น
    | ห้ามนำค่า OP_VOICE_API_KEY ไปใส่ JavaScript / Blade / Browser
    |
    */

    'enabled' => env('OP_VOICE_API_ENABLED', true),

    'api_url' => env(
        'OP_VOICE_API_URL',
        'https://mwg.moph.go.th/op_voice/api_dashboard.php'
    ),

    'api_key' => env('OP_VOICE_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Timeout / Cache
    |--------------------------------------------------------------------------
    */

    'connect_timeout_seconds' => (int) env('OP_VOICE_CONNECT_TIMEOUT', 8),

    'timeout_seconds' => (int) env('OP_VOICE_TIMEOUT', 20),

    /*
     * Cache ที่ Laravel Server เพื่อลดการเรียก API ซ้ำ
     */
    'cache_ttl_seconds' => (int) env('OP_VOICE_CACHE_TTL', 120),

    /*
     * เมื่อ Server ต้นทางล่ม ให้แสดงข้อมูลสำเร็จล่าสุดได้สูงสุดตามวินาทีนี้
     */
    'fallback_ttl_seconds' => (int) env('OP_VOICE_FALLBACK_TTL', 86400),
];
