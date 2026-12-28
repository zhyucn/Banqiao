<?php
/**
 * Banqiao 图片上传处理工具类（system/lib/ImageUpload.php）。
 *
 * 职责：统一后台背景图片、网站 Logo 与编辑器图片的上传校验、安全类型检测、随机命名与保存逻辑，
 * 避免三个入口重复维护相同的 getimagesize()、大小限制、目录权限与随机文件名代码。
 *
 * @package Banqiao
 */

declare(strict_types=1);

namespace Banqiao;

use Throwable;

// 防止绕过入口直接请求类文件：必须由已定义根目录的入口脚本加载。
if (!defined('BANQIAO_ROOT')) {
    http_response_code(404);
    exit;
}

/**
 * 图片上传处理器。
 */
final class ImageUpload
{
    /** 单张图片允许的最大体积：5 MB。 */
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * 允许的图片类型与保存扩展名映射（拒绝 SVG，避免脚本型矢量图进入上传目录）。
     *
     * @var array<int,string>
     */
    private const EXT_MAP = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];

    /**
     * 禁止实例化工具类。
     */
    private function __construct()
    {
    }

    /**
     * 处理一个上传文件并保存到 users/uploads/{子目录}/。
     *
     * @param string $field POST 文件字段名
     * @param string $subdir 保存子目录（仅允许小写字母、数字与短横线）
     * @param string $prefix 随机文件名前缀（仅允许字母与数字）
     * @param string $label 面向用户的名称（例如“背景图片”“网站 Logo”“图片”）
     * @return array{ok:bool,error:string,status:int,filename:string,url:string,width:int,height:int}
     *         处理结果：ok 成功标记、error 失败提示、status 建议 HTTP 状态码、filename 保存文件名、url 访问地址、width/height 图片尺寸
     */
    public static function store(string $field, string $subdir, string $prefix, string $label): array
    {
        // 失败结果统一由本方法构造，避免调用方重复拼装字段。
        $fail = static function (string $error, int $status = 422): array {
            return [
                'ok' => false,
                'error' => $error,
                'status' => $status,
                'filename' => '',
                'url' => '',
                'width' => 0,
                'height' => 0,
            ];
        };

        // 子目录与文件名前缀必须为安全字符，防止路径穿越或异常文件名。
        if (preg_match('/^[a-z0-9\-]+$/', $subdir) !== 1 || preg_match('/^[a-z0-9]+$/i', $prefix) !== 1) {
            return $fail('上传目录参数不合法。', 500);
        }
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
            return $fail('请先选择要上传的' . $label . '。');
        }
        $file = $_FILES[$field];
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            // 将 PHP 上传错误码翻译为可读中文提示。
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => $label . '超过服务器允许的上传大小限制。',
                UPLOAD_ERR_FORM_SIZE => $label . '超过表单允许的上传大小限制。',
                UPLOAD_ERR_NO_FILE => '请先选择要上传的' . $label . '。',
                UPLOAD_ERR_PARTIAL => $label . '仅上传了一部分，请重试。',
            ];
            return $fail($uploadErrors[$err] ?? $label . '上传失败（错误码 ' . $err . '）。');
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES || $tmp === '' || !is_uploaded_file($tmp)) {
            return $fail($label . '需为不超过 5 MB 的有效上传文件。');
        }

        // 使用 getimagesize() 检测真实图片类型，拒绝伪造扩展名、SVG 与无法解析的内容。
        $info = is_file($tmp) ? @getimagesize($tmp) : false;
        if (!is_array($info) || !isset(self::EXT_MAP[(int) ($info[2] ?? 0)])) {
            return $fail('仅支持 JPG、PNG、WebP、GIF 格式的' . $label . '。');
        }
        $ext = self::EXT_MAP[(int) $info[2]];

        // 保证目标目录存在且可写，权限不足时返回明确提示。
        $dir = BANQIAO_ROOT . '/users/uploads/' . $subdir;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return $fail('无法创建上传目录，请检查 users/uploads 目录写入权限。', 500);
        }
        if (!is_writable($dir)) {
            return $fail('上传目录不可写，请检查 users/uploads 目录写入权限。', 500);
        }

        // 使用随机文件名避免覆盖已有图片，并防止通过原文件名注入路径或特殊字符。
        try {
            $newFile = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        } catch (Throwable $e) {
            return $fail('生成图片文件名失败，请稍后重试。', 500);
        }
        $target = $dir . '/' . $newFile;
        if (!@move_uploaded_file($tmp, $target)) {
            return $fail('保存' . $label . '失败，请检查 users/uploads 目录写入权限。', 500);
        }
        @chmod($target, 0644);

        return [
            'ok' => true,
            'error' => '',
            'status' => 200,
            'filename' => $newFile,
            'url' => site_base() . '/users/uploads/' . rawurlencode($subdir) . '/' . rawurlencode($newFile),
            'width' => (int) ($info[0] ?? 0),
            'height' => (int) ($info[1] ?? 0),
        ];
    }
}