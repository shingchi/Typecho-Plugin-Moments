<?php

namespace TypechoPlugin\Moments\Storage;

/**
 * Moments 图片存储管理器。
 *
 * 第一版固定使用 Typecho 统一上传入口，由已启用的上传插件决定实际存储位置。
 */
final class StorageManager
{
    /**
     * 上传一张图片。
     *
     * @param array $file PHP 上传文件数组
     * @return array
     */
    public static function uploadImage(array $file): array
    {
        $storage = new TypechoUploadStorage();
        return $storage->upload($file);
    }

    /**
     * 删除图片。
     *
     * @param array $media Moments 媒体记录
     * @throws \RuntimeException
     */
    public static function deleteImage(array $media): void
    {
        $storage = new TypechoUploadStorage();

        $storage->delete($media);
    }
}
