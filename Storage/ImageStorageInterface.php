<?php

namespace TypechoPlugin\Moments\Storage;

/**
 * Moments 图片存储接口。
 *
 * 上传由 Typecho 统一处理，具体存储后端通过 Typecho Upload 插件钩子决定。
 */
interface ImageStorageInterface
{
    /**
     * 上传图片并返回 Moments 媒体记录所需的信息。
     *
     * @param array $file PHP 上传文件数组
     * @return array
     */
    public function upload(array $file): array;

    /**
     * 删除已上传的图片。
     *
     * @param array $media 媒体记录
     * @throws \RuntimeException 删除失败时抛出异常
     */
    /**
     * 删除图片。
     *
     * @param array $media Moments 媒体记录
     * @throws \RuntimeException 删除失败时抛出异常
     */
    public function delete(array $media): void;
}
