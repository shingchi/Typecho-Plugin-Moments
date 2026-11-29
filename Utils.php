<?php

namespace TypechoPlugin\Moments;

class Utils
{
    // 话题标签正则表达式
    // 使用 Unicode 属性匹配
    const HASHTAG_PATTERN = '/#([\p{L}\p{N}_]+)/u';

    /**
     * 解析内容中的话题标签（Twitter风格，带长度限制）
     * 
     * @param string $content 输入文本
     * @param bool $strict 是否严格模式（过滤无效标签）
     * @return array 话题标签数组
     */
    public static function parseHashtags($content, $strict = true)
    {
        preg_match_all(self::HASHTAG_PATTERN, $content, $matches);

        $hashtags = $matches[1] ?? [];

        if ($strict && !empty($hashtags)) {
            // 去重并过滤无效标签
            $hashtags = array_unique(array_filter($hashtags, function($tag) {
                return self::isValidHashtag($tag);
            }));
        }

        $hashtags = array_values($hashtags);

        if (empty($hashtags)) {
            return '';
        }

        $hashtags = ',' . implode(',', $hashtags) . ',';

        return $hashtags;
    }

    /**
     * 将话题标签转换为HTML链接（带验证）
     * /moments/topic/
     * /moments?topic=
     */
    public static function convertToLinks($content, $baseUrl = '/moments?topic=')
    {
        return preg_replace_callback(self::HASHTAG_PATTERN, function($matches) use ($baseUrl) {
            $tag = $matches[1];

            // 验证标签
            if (!self::isValidHashtag($tag)) {
                // 返回原始文本（不转换）
                return $matches[0];
            }

            $url = $baseUrl . urlencode($tag);
            // return '<a href="' . htmlspecialchars($url) . '" class="hashtag" data-tag="' . htmlspecialchars($tag) . '">#' . htmlspecialchars($tag) . '</a>';
            return sprintf(
                '<a href="%s" class="hashtag" data-tag="%s">#%s</a>',
                htmlspecialchars($url),
                htmlspecialchars($tag),
                htmlspecialchars($tag)
            );
        }, $content);
    }

    /**
     * 验证话题标签（2-30字符限制）
     */
    public static function isValidHashtag($tag)
    {
        if (empty($tag)) {
            return false;
        }

        // 1. 检查长度
        $length = mb_strlen($tag);
        if ($length < 2 || $length > 30) {
            return false;
        }

        // 2. Twitter规则：只能包含字母、数字、下划线
        $pattern = '/^[\p{L}\p{N}_]+$/u';

        return preg_match($pattern, $tag) === 1;
    }
}
