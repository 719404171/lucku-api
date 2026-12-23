<?php
/*
 * File: cors.php
 * Created Time: 2023-10-12 3:11:16 pm
 * Author: Wang Yu Qiang (719404171@qq.com)
 * -----
 * Last Modified: 2023-12-28 1:57:35 pm
 * Modified By: Wang Yu Qiang (719404171@qq.com>)
 * -----
 * Copyright 2023 - 2023 Brainstorm Ltd, 成都睿創科技有限公司
 */



return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => [
        // 线上
        'https://www.luckutcg.com',
        'https://txigtohsgukshu.luckutcg.com',
        //测试服务器
        'https://luckuadmin.bscdhk.com',
        'https://lucku.bscdhk.com',
        // 本地管理后台开发调试
        'http://localhost:9528',
        'http://localhost:9529',
        'http://127.0.0.1:9528',
        'http://127.0.0.1:9529',
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Content-Type', 'Authorization', 'TOKEN', 'Language', 'X-Requested-With'],

    'exposed_headers' => ['X-Maintenance-Enabled'],

    'max_age' => 600,

    'supports_credentials' => true,

];
