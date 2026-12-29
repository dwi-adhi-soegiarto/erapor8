<?php

return [
    'api_url' => env('ERAPOR_API_URL', 'https://sync.erapor-smk.net/api/v8/dapodik/'),
    'dashboard_url' => env('ERAPOR_DASHBOARD_URL', 'https://app.erapor-smk.net/api/'),
    'verify_ssl' => (bool) env('HTTP_VERIFY_SSL', true),
    'rapor_pts' => env('APP_PTS', FALSE),
    'bentuk_pendidikan' => explode(',', env('APP_JENJANG', 15)),
];
