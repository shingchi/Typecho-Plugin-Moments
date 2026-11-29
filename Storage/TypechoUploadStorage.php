<?php

namespace TypechoPlugin\Moments\Storage;

use RuntimeException;
use Typecho\Common;
use Widget\Options;
use Widget\Upload;

/**
 * 通过 Typecho 1.3.0 的统一上传入口保存图片。
 *
 * ImageKitUploader 等图床插件通过 Widget_Upload::uploadHandle 钩子接管上传；
 * 没有插件接管时，则由 Typecho 原生逻辑保存到本地。
 */
final class TypechoUploadStorage implements ImageStorageInterface
{
    /** Moments 单张图片最大体积：10 MiB。 */
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * {@inheritdoc}
     */
    public function upload(array $file): array
    {
        $this->validateUpload($file);

        $temporaryPath = $file['tmp_name'];
        $actualSize = filesize($temporaryPath);
        $imageInfo = @getimagesize($temporaryPath);

        // 这是 Moments 的图片业务限制，不重复 Typecho 的扩展名白名单校验。
        // getimagesize 会解析实际图像数据；仅凭客户端提供的 MIME/扩展名不可信。
        if ($imageInfo === false || empty($imageInfo['mime'])
            || strpos($imageInfo['mime'], 'image/') !== 0) {
            throw new RuntimeException('上传的文件不是有效的图片');
        }

        $mime = $imageInfo['mime'];

        // 统一走 Typecho 1.3.0 Upload；不要直接调用 ImageKitUploader 的内部方法。
        // Typecho 会先触发 Widget_Upload::uploadHandle 钩子，再决定是否执行本地上传。
        $result = Upload::uploadHandle($file);

        if ($result === false || !is_array($result)) {
            throw new RuntimeException('图片上传失败，请检查 Typecho 附件类型设置及存储配置');
        }

        $size = isset($result['size']) ? (int) $result['size'] : (int) $actualSize;

        // ImageKitUploader 的实际返回字段为 fileid / url / path。
        // 本地 Typecho 返回 path / mime，不会返回 fileid。
        if (!empty($result['fileid'])) {
            if (empty($result['url'])) {
                throw new RuntimeException('云端上传成功，但未能取得图片访问地址');
            }

            return [
                'type' => 'image',
                'provider' => 'imagekit',
                'name' => (string) $result['name'],
                'file_id' => (string) $result['fileid'],
                'url' => (string) $result['url'],
                'path' => null,
                'mime' => $mime,
                'size' => $size,
            ];
        }

        if (empty($result['path'])) {
            throw new RuntimeException('Typecho 上传成功，但未能取得图片存储路径');
        }

        $options = Options::alloc();
        $baseUrl = defined('__TYPECHO_UPLOAD_URL__')
            ? __TYPECHO_UPLOAD_URL__
            : $options->siteUrl;

        return [
            'type' => 'image',
            'provider' => 'local',
            'name' => (string) $result['name'],
            'file_id' => null,
            'url' => Common::url($result['path'], $baseUrl),
            'path' => (string) $result['path'],
            'mime' => $mime,
            'size' => $size,
        ];
    }

    /**
     * 删除图片。
     *
     * 统一调用 Typecho 原生附件删除接口，
     * 由 Typecho 和存储插件决定实际删除方式。
     *
     * @param array $media Moments 媒体记录
     * @throws \RuntimeException
     */
    public function delete(array $media): void
    {
        $path = (string) ($media['path'] ?? '');

        // ImageKitUploader 使用 fileid 接收远程文件 ID。
        // Moments 数据库字段名为 file_id，需要转换。
        $fileId = $media['file_id'] ?? $media['fileid'] ?? null;

        if ($path === '' && empty($fileId)) {
            throw new \RuntimeException('附件缺少有效的存储信息');
        }

        // 构造 Typecho 原生附件对象。
        $attachment = new \Typecho\Config([
            'name' => (string) ($media['name'] ?? ''),
            'path' => $path,
            'size' => (int) ($media['size'] ?? 0),
            'type' => (string) ($media['type'] ?? ''),
            'mime' => (string) ($media['mime'] ?? ''),
            'url' => (string) ($media['url'] ?? ''),
            'fileid' => $fileId
        ]);

        // 统一调用 Typecho 1.3.0 原生删除接口。
        $result = \Widget\Upload::deleteHandle([
            'attachment' => $attachment
        ]);

        if ($result !== true) {
            throw new \RuntimeException('Typecho 附件删除失败');
        }
    }

    /**
     * 校验 HTTP 上传请求及 Moments 自身的大小限制。
     *
     * 文件扩展名是否允许上传由 Typecho::checkFileType 负责；
     * ImageKitUploader 接管时也会执行同一项 Typecho 校验。
     *
     * @param array $file
     * @return void
     */
    private function validateUpload(array $file): void
    {
        if (empty($file['name']) || !isset($file['tmp_name'], $file['error'])) {
            throw new RuntimeException('上传文件参数不完整');
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('文件上传过程中发生错误，错误代码：' . (int) $file['error']);
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('无效的上传文件');
        }

        if (!is_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
            throw new RuntimeException('上传临时文件不存在或不可读取');
        }

        $actualSize = filesize($file['tmp_name']);
        if ($actualSize === false || $actualSize <= 0) {
            throw new RuntimeException('不能上传空文件');
        }

        if ($actualSize > self::MAX_FILE_SIZE) {
            throw new RuntimeException('单张图片不能超过 10 MB');
        }
    }
}
