<?php
/**
 * 图床配置。部署后请立即修改管理员密码和 API Token。
 */
return [
    // 站点名称：用于浏览器标题、页头与页脚。
    'site_title'      => '次元Api',
    'admin_password' => 'admin12345678',
    'api_token'      => 'change-this-to-a-long-random-api-token',

    // 留空时自动使用当前域名，例如：https://img.example.com
    'base_url'       => '',

    // 允许跨域调用管理接口的 Origin（需含协议与端口，如 https://admin.example.com）。
    // 留空时：公开接口允许任意来源，管理接口仅允许同源调用。
    'cors_origins'   => [],

    'upload_dir'     => __DIR__ . '/imgs',
    'data_dir'       => __DIR__ . '/data',

    // 视频目录与视频上传限制（视频不做压缩，仅校验类型和体积）。
    'video_dir'         => __DIR__ . '/videos',
    'max_video_size'    => 200 * 1024 * 1024,
    'video_ffprobe'     => '',

    'max_upload_size' => 20 * 1024 * 1024,
    'max_pixels'      => 40000000,

    // 小于该体积且尺寸未超限的图片直接保存，避免无效压缩。
    'compress_threshold' => 600 * 1024,
    'max_side'           => 2560,
    'jpeg_quality'       => 82,
    'webp_quality'       => 82,
    'png_compression'    => 6,

    // 后台浏览器并发上传数，建议 2~4。
    'upload_parallel' => 3,

    'allowed_mime' => [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        'image/bmp'  => 'bmp',
    ],

    // 允许上传的视频类型，MIME => 扩展名。视频不做二次编码，原样存储。
    'allowed_video_mime' => [
        'video/mp4'       => 'mp4',
        'video/webm'      => 'webm',
        'video/ogg'       => 'ogv',
        'video/quicktime' => 'mov',
        'video/x-msvideo' => 'avi',
        'video/x-matroska' => 'mkv',
        'video/x-flv'     => 'flv',
        'video/mpeg'      => 'mpeg',
    ],
];
