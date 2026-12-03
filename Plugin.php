<?php

namespace TypechoPlugin\Moments;

use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Db;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 动态、说说
 *
 * @package Moments
 * @author shingchi
 * @version 2.1.0
 * @link https://github.com/shingchi/Typecho-Plugin-Moments
 */
class Plugin implements PluginInterface
{
    /**
     * 激活插件方法,如果激活失败,直接抛出异常
     */
    public static function activate()
    {
        // 创建数据表
        self::createTable();

        // 添加路由
        Helper::addRoute('moments', '/api/moments', Widget::class, 'dispatch');
        Helper::addRoute('moment', '/api/moments/[mid]', Widget::class, 'dispatch');

        // 开放媒体 API（具体路由放在动态 ID 路由之前）
        Helper::addRoute(
            'moments-media-upload',
            '/api/moments/media',
            Widget::class,
            'dispatchMediaUpload'
        );
        Helper::addRoute(
            'moments-media-get',
            '/api/moments/[mid]/media',
            Widget::class,
            'dispatchMomentMedia'
        );
        Helper::addRoute(
            'moments-media-delete',
            '/api/moments/media/[media_id]',
            Widget::class,
            'dispatchMediaDelete'
        );

        // 添加动作处理器
        Helper::addAction('moments-edit', Widget::class);

        // 添加管理面板
        Helper::addPanel(3, 'Moments/manage.php', '动态', '管理你的动态', 'administrator');

        // 插件设置页面的js功能
        \Typecho\Plugin::factory('admin/footer.php')->begin = __CLASS__ . '::footer';
    }

    /**
     * 禁用插件方法,如果禁用失败,直接抛出异常
     */
    public static function deactivate()
    {
        // 删除管理面板
        Helper::removePanel(3, 'Moments/manage.php');

        // 删除动作
        Helper::removeAction('moments-edit');

        // 删除路由
        Helper::removeRoute('moments');
        Helper::removeRoute('moment');
        Helper::removeRoute('moments-media-upload');
        Helper::removeRoute('moments-media-get');
        Helper::removeRoute('moments-media-delete');

        // 删除数据表
        self::dropTable();
    }

    /**
     * 获取插件配置面板
     *
     * @param Form $form 配置面板
     */
    public static function config(Form $form)
    {
        /** API 远程提交 */
        $isOpenApi = new Radio(
            'isOpenApi',
            ['1' => _t('打开'), '0' => _t('关闭')],
            0,
            _t('API 远程提交'),
            _t('默认关闭, 如果只想后台提交动态, 请关闭此选项')
        );
        $form->addInput($isOpenApi);

        // API 访问令牌
        $token = new Text(
            'token',
            null,
            '',
            _t('API 访问令牌'),
            _t('用于API接口认证的令牌, 建议使用 32 位以上的随机字符串, <span style="color:red">API 远程提交打开后，必须设置访问令牌.</span><br />
            <button type="button" id="btn-generate" class="btn primary">生成 Token</button>
            <button type="button" id="btn-copy" class="btn">复制</button>')
        );
        // $token->addRule('required', _t('API访问令牌不能为空'));
        $form->addInput($token);

        /** 每页动态数目 */
        $pageSize = new Text(
            'pageSize',
            null,
            '10',
            _t('每页动态数目'),
            _t('每页显示的动态数量, 默认 10')
        );
        $form->addInput($pageSize);

        /** 缩略图大小 */
        $thumbnailSize = new Text(
            'thumbnailSize',
            null,
            '500',
            _t('缩略图宽度'),
            _t('缩略图宽度, 默认 500 px')
        );
        $form->addInput($thumbnailSize);

        /** 豆瓣图片代理地址 */
        $doubanProxy = new Text(
            'doubanProxy',
            null,
            'https://douban-proxy.deno.dev/?url=',
            _t('豆瓣图片代理地址'),
            _t('用于加载豆瓣图书、音乐和电影封面图片。如：https://douban-proxy.deno.dev/?url=')
        );
        $form->addInput($doubanProxy);

        // 数据选项
        $isDrop = new Radio(
            'isDrop',
            ['1' => _t('是'), '0' => _t('否')],
            0,
            _t('清空数据'),
            _t('禁用插件时, 是否删除插件产生的所有数据. <br /><strong class="warning">操作不可逆，请谨慎选择!</strong>')
        );
        $form->addInput($isDrop);
    }

    /**
     * 个人用户的配置面板
     *
     * @param Form $form
     */
    public static function personalConfig(Form $form)
    {
    }

    /**
     * 创建插件数据库表
     *
     * @return void
     * @throws Db\Exception
     */
    private static function createTable()
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $adapter = $db->getAdapterName();

        // 根据数据库类型建表
        try {
            if (stripos($adapter, 'Sqlite') !== false) {
                $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments` (
                    `mid`     INTEGER      NOT NULL PRIMARY KEY AUTOINCREMENT,
                    `content` TEXT         NOT NULL,
                    `created` INTEGER      NOT NULL DEFAULT 0,
                    `uid`     INTEGER      NOT NULL DEFAULT 1,
                    `topics`  VARCHAR(500) NOT NULL DEFAULT '',
                    `status`  INTEGER      NOT NULL DEFAULT 1,
                    `ip`      VARCHAR(45)  DEFAULT NULL,
                )", Db::WRITE);
                $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_created ON {$prefix}moments (created)", Db::WRITE);
                $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_uid     ON {$prefix}moments (uid)",     Db::WRITE);
            } else if (stripos($adapter, 'Pgsql') !== false) {
                $db->query("CREATE TABLE IF NOT EXISTS {$prefix}moments (
                    mid     SERIAL       NOT NULL,
                    content TEXT         NOT NULL,
                    created INTEGER      NOT NULL DEFAULT 0,
                    uid     INTEGER      NOT NULL DEFAULT 1,
                    topics  VARCHAR(500) NOT NULL DEFAULT '',
                    status  SMALLINT     NOT NULL DEFAULT 1,
                    ip      VARCHAR(45)  DEFAULT NULL,
                    PRIMARY KEY (mid)
                )", Db::WRITE);
                $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_created ON {$prefix}moments (created)", Db::WRITE);
                $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_uid     ON {$prefix}moments (uid)",     Db::WRITE);
            } else {
                // MySQL / MariaDB（默认）
                $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments` (
                    `mid`     INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                    `content` TEXT             NOT NULL,
                    `created` INT(10) UNSIGNED NOT NULL DEFAULT '0',
                    `uid`     INT(10) UNSIGNED NOT NULL DEFAULT '1',
                    `topics`  VARCHAR(500)     NOT NULL DEFAULT '',
                    `status`  TINYINT(1)       NOT NULL DEFAULT 1,
                    `ip`      VARCHAR(45)      DEFAULT NULL,
                    PRIMARY KEY (`mid`),
                    KEY `idx_created` (`created`),
                    KEY `idx_uid`     (`uid`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", Db::WRITE);
            }

            // 创建图片媒体表及动态关联表
            self::createMediaTables($db, $prefix, $adapter);
        } catch (Db\Exception $e) {
            throw new Db\Exception('数据表创建失败：' . $e->getMessage());
        }
    }

    /**
     * 创建动态图片媒体表及关联表
     *
     * 图片文件由本地存储或 ImageKitUploader 管理；本表只记录媒体元数据。
     * 不建立外键，避免影响 Typecho 现有数据表和跨数据库兼容性。
     *
     * @param Db\Adapter $db
     * @param string $prefix
     * @param string $adapter
     * @return void
     */
    private static function createMediaTables($db, $prefix, $adapter)
    {
        if (stripos($adapter, 'Sqlite') !== false) {
            $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments_media` (
                `id`        INTEGER       NOT NULL PRIMARY KEY AUTOINCREMENT,
                `type`      VARCHAR(20)   NOT NULL DEFAULT 'image',
                `name`      VARCHAR(150)  NOT NULL,
                `file_id`   VARCHAR(128)  DEFAULT NULL,
                `url`       VARCHAR(1024) NOT NULL,
                `path`      VARCHAR(512)  DEFAULT NULL,
                `mime`      VARCHAR(100)  NOT NULL,
                `size`      BIGINT        NOT NULL DEFAULT 0,
                `created`   INTEGER       NOT NULL DEFAULT 0
            )", Db::WRITE);
            $db->query("CREATE INDEX IF NOT EXISTS `{$prefix}moments_media_created` ON `{$prefix}moments_media` (`created`)", Db::WRITE);
            $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments_media_rel` (
                `mid`       INTEGER NOT NULL,
                `media_id`  INTEGER NOT NULL,
                PRIMARY KEY (`mid`, `media_id`)
            )", Db::WRITE);
            $db->query("CREATE INDEX IF NOT EXISTS `{$prefix}moments_media_rel_media` ON `{$prefix}moments_media_rel` (`media_id`)", Db::WRITE);
            return;
        }

        if (stripos($adapter, 'Pgsql') !== false) {
            $db->query("CREATE TABLE IF NOT EXISTS {$prefix}moments_media (
                id        BIGSERIAL    NOT NULL,
                type      VARCHAR(20)  NOT NULL DEFAULT 'image',
                name      VARCHAR(150) NOT NULL,
                file_id   VARCHAR(128) DEFAULT NULL,
                url       VARCHAR(1024) NOT NULL,
                path      VARCHAR(512) DEFAULT NULL,
                mime      VARCHAR(100) NOT NULL,
                size      BIGINT       NOT NULL DEFAULT 0,
                created   INTEGER      NOT NULL DEFAULT 0,
                PRIMARY KEY (id)
            )", Db::WRITE);
            $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_media_created ON {$prefix}moments_media (created)", Db::WRITE);
            $db->query("CREATE TABLE IF NOT EXISTS {$prefix}moments_media_rel (
                mid       INTEGER NOT NULL,
                media_id  BIGINT  NOT NULL,
                PRIMARY KEY (mid, media_id)
            )", Db::WRITE);
            $db->query("CREATE INDEX IF NOT EXISTS {$prefix}moments_media_rel_media ON {$prefix}moments_media_rel (media_id)", Db::WRITE);
            return;
        }

        // MySQL / MariaDB
        $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments_media` (
            `id`        BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `type`      VARCHAR(20)          NOT NULL DEFAULT 'image',
            `name`      VARCHAR(150)         NOT NULL,
            `file_id`   VARCHAR(128)         DEFAULT NULL,
            `url`       VARCHAR(1024)        NOT NULL,
            `path`      VARCHAR(512)         DEFAULT NULL,
            `mime`      VARCHAR(100)         NOT NULL,
            `size`      BIGINT(20)           NOT NULL DEFAULT 0,
            `created`   INT(10) UNSIGNED     NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `idx_created` (`created`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", Db::WRITE);
        $db->query("CREATE TABLE IF NOT EXISTS `{$prefix}moments_media_rel` (
            `mid`       INT(10) UNSIGNED    NOT NULL,
            `media_id`  BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (`mid`, `media_id`),
            KEY `idx_media_id` (`media_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", Db::WRITE);
    }

    /**
     * 删除插件数据库表
     *
     * @return void
     * @throws Db\Exception
     */
    private static function dropTable()
    {
        $options = Helper::options()->plugin('Moments');

        // 如果配置为不删除数据表，则直接返回
        if (!$options->isDrop) {
            return;
        }

        $db = Db::get();
        $prefix = $db->getPrefix();

        try {
            // 先删除关联表，再删除媒体表，最后删除动态主表
            $db->query("DROP TABLE IF EXISTS {$prefix}moments_media_rel;", Db::WRITE);
            $db->query("DROP TABLE IF EXISTS {$prefix}moments_media;", Db::WRITE);
            $db->query("DROP TABLE IF EXISTS {$prefix}moments;", Db::WRITE);
        } catch (Db\Exception $e) {
            throw new Db\Exception('数据表删除失败：' . $e->getMessage());
        }
    }

    /**
     * 后台插件配置页脚本
     *
     * @access public
     * @return void
     */
    public static function footer()
    {
        $pathInfo = \Typecho\Request::getInstance()->getRequestUri();

        if (strpos($pathInfo, 'options-plugin.php?config=Moments') !== false) {
            echo <<<MOMENTS
            <style>
              .toast {
                position: fixed;
                top: 80px; left : 50%;
                padding: 12px 20px;
                background: #4CAF50;
                color: white;
                border-radius: 4px;
                box-shadow: 0 3px 10px rgba(0,0,0,0.2);
                opacity: 0;
                transform: translate(-50%, -30px);
                transition: all 0.4s ease;
                z-index: 1000;
              }
              .toast.show { opacity: 1; transform: translate(-50%, 0); }
              .toast.error { background: #f44336; }
            </style>
            <script>
              // 安全生成token
              function safeGenerateToken(tokenEl) {
                try {
                  if (isSecureContext() && crypto.randomUUID) {
                    const token = crypto.randomUUID().replace(/-/g, '').substring(0, 32);
                    tokenEl.value = token;
                    showToast('✓ 成功生成 API 令牌');
                    return;
                  }
                } catch (error) {
                  console.error('生成UUID Token失败:', error);
                }

                try {
                  const array = new Uint8Array(16); // 16字节 = 128位
                  crypto.getRandomValues(array);
                  const token = Array.from(array, byte =>
                    byte.toString(16).padStart(2, '0')
                  ).join('');
                  tokenEl.value = token;
                  showToast('✓ 成功生成 API 令牌');
                  return;
                } catch (error) {
                  console.error('生成CryptoRandom Token失败:', error);
                  showToast('❌ 生成 Token 失败，请手动填写', true);
                }
              }

              // 生成token
              document.getElementById('btn-generate').addEventListener('click', function() {
                // 因为自定义id都导致label失效，所以不自定义id改用name来获取
                const tokenEl = document.getElementsByName('token')[0];
                safeGenerateToken(tokenEl);
              });

              // 复制token
              document.getElementById('btn-copy').addEventListener('click', async () => {
                const tokenEl = document.getElementsByName('token')[0];
                await safeCopy(tokenEl);
              });

              // 安全复制
              async function safeCopy(el) {
                // 方法1：现代Clipboard API（HTTPS/localhost）
                if (isSecureContext() && navigator.clipboard?.writeText) {
                  const text = el.value;
                  try {
                    await navigator.clipboard.writeText(text);
                    showToast('✓ 复制成功');
                    return;
                  } catch (error) {
                    console.warn('Clipboard API 失败:', error);
                  }
                }

                // 方法2：兼容方案（所有环境）
                try {
                  // 选中并复制
                  el.select();
                  // 兼容移动设备
                  el.setSelectionRange(0, 99999);
                  const success = document.execCommand('copy');

                  if (success) {
                    showToast('✓ 复制成功');
                  } else {
                    throw new Error('execCommand 复制失败');
                  }
                } catch (error) {
                  console.error('备用方案失败:', error);
                  showToast('❌ 复制失败，请手动复制', true);
                }
              }

              // 显示提示
              function showToast(message, isError = false) {
                const toast = document.createElement('div');
                toast.className = `toast \${isError ? 'error' : ''}`;
                toast.textContent = message;
                document.body.appendChild(toast);

                // 动画显示
                setTimeout(() => toast.classList.add('show'), 10);

                // 1秒后自动移除
                setTimeout(() => {
                  toast.classList.remove('show');
                  setTimeout(() => toast.remove(), 400);
                }, 1000);
              }

              // 检测安全上下文
              function isSecureContext() {
                return window.isSecureContext ||
                       location.protocol === 'https:' ||
                       location.hostname === 'localhost' ||
                       location.hostname === '127.0.0.1';
              }
            </script>

            MOMENTS;
        }
    }

    /**
     * 前端输出动态列表
     *
     * @param string $dom 目标容器选择器
     * @param array $config 配置参数
     * @access public
     * @return void
     */
    public static function output($dom = '#moments', $pageSize = null, $config = [])
    {
        $options = Helper::options();
        $pluginOptions = $options->plugin('Moments');

        $pageSize = $pageSize ?? $pluginOptions->pageSize;
        $assets = $options->pluginUrl . '/Moments/assets';

        $css = $config['css'] ?? $assets . '/moments.css?ver=' . $options->time;
        $js = $config['js'] ?? $assets . '/moments.js?ver=' . $options->time;

        unset($config['css'], $config['js']);

        // 使用插件配置中的豆瓣图片代理地址
        $config['doubanProxy'] = $pluginOptions->doubanProxy;
        $config = json_encode(
            $config,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        echo <<<MOMENTS
        <script type="module">
            import MomentsApp from '{$js}';

            const link = document.createElement('link');
            link.href = '{$css}';
            link.rel = 'stylesheet';
            document.head.appendChild(link);

            const initMoments = () => {
                window.momentsApp = new MomentsApp('{$dom}', {$pageSize}, {$config});
                window.momentsApp.init();
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initMoments, { once: true });
            } else {
                initMoments();
            }
        </script>

        MOMENTS;
    }
}
