<?php

namespace TypechoPlugin\Moments;

use Typecho\Common;
use Typecho\Db;
use Typecho\Db\Query;
use Typecho\Widget as TypechoWidget;
use Typecho\Widget\Exception;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\PageNavigator\Box;
use Widget\ActionInterface;
use Widget\Notice;
use Widget\Options;
use Widget\User;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class Widget extends TypechoWidget implements ActionInterface
{
    /**
     * 分页计算对象
     *
     * @access private
     * @var Query
     */
    private Query $countSql;

    /**
     * 当前页
     *
     * @access private
     * @var integer
     */
    private int $currentPage;

    /**
     * 分页大小
     *
     * @access private
     * @var integer
     */
    private int $pageSize;

    /**
     * 所有动态个数
     *
     * @access private
     * @var integer|null
     */
    private ?int $total;

    /**
     * 动态列表
     *
     * @access private
     * @var array
     */
    private array $moments = [];

    /**
     * 数据库对象
     *
     * @access private
     * @var Db
     */
    private Db $db;

    /**
     * 当前用户
     *
     * @access private
     * @var User
     */
    private User $user;

    /**
     * 全局选项
     *
     * @access private
     * @var Options
     */
    private Options $options;

    /**
     * 插件选项
     */
    public $pluginOptions;

    /**
     * 构造函数
     */
    public function __construct($request, $response, $params = null)
    {
        parent::__construct($request, $response, $params);
        // 可做其他初始设置
        $this->db = Db::get();
        $this->user = User::alloc();
        $this->options = Options::alloc();
        $this->pluginOptions = $this->options->plugin('Moments');
    }

    /**
     * 执行函数
     *
     * @throws Db\Exception
     */
    public function execute()
    {
        $select = $this->db->select()->from('table.moments');
        $this->pageSize = $this->request->filter('int')->get('pageSize', $this->pluginOptions->pageSize);
        $this->currentPage = $this->request->filter('int')->get('page', 1);

        /** 过滤标题 */
        if (null != ($topic = $this->request->filter('xss')->get('topic'))) {
            $select->where('table.moments.topics LIKE ?', '%,' . $topic . ',%');
        }

        if (
            !$this->user->pass('administrator', true)
            && !$this->authenticate(false)
        ) {
            $select->where('table.moments.status = ?', 1);
        }

        $this->countSql = clone $select;
        $this->total = $this->db->fetchObject($this->countSql->select(['COUNT(mid)' => 'num'])->from('table.moments'))->num;
        $select->order('table.moments.created', Db::SORT_DESC)
            ->page($this->currentPage, $this->pageSize);

        // 等同下面两步
        // $this->moments = $this->db->fetchAll($select, [$this, 'push']);
        // 1.执行查询
        $result = $this->db->fetchAll($this->db->query($select));

        // 格式化数据
        $moments = array_map([$this, 'formatMoment'], $result);

        // 2.处理查询结果, 推入栈堆, 给后台用$this用
        $this->moments = array_map([$this, 'push'], $moments);
    }

    /**
     * 输出分页
     *
     * @throws Exception|Db\Exception
     */
    public function pageNav()
    {
        $query = $this->request->makeUriByRequest('page={page}');

        /** 使用盒状分页 */
        $nav = new Box(
            $this->total ?? $this->size($this->countSql),
            $this->currentPage,
            $this->pageSize,
            $query
        );
        $nav->render(_t('&laquo;'), _t('&raquo;'));
    }

    /**
     * 获取动态列表
     */
    public function getMoments()
    {
        $this->response->throwJson([
            'code' => 200,
            'message' => 'Success',
            'data' => [
                'moments' => $this->moments,
                'pagination' => [
                    'page' => $this->currentPage,
                    'pageSize' => $this->pageSize,
                    'total' => $this->total,
                    'pages' => ceil($this->total / $this->pageSize)
                ]
            ]
        ]);
    }

    /**
     * 插入动态
     *
     * @throws Db\Exception
     */
    public function insertMoment()
    {
        if ($this->request->isJson()) {
            $moment = $this->request->get('@json', []);

            if (empty($moment['content'])) {
                $this->response->throwJson([
                    'code' => 400,
                    'message' => _t('必须填写动态内容')
                ]);
            }

            // 取出媒体 ID，不能将它写入 moments 表。
            $mediaIds = $this->normalizeMediaIds($moment['media_ids'] ?? []);
            unset($moment['media_ids']);

            $moment['uid'] = $moment['uid'] ?? 1;
        } else {
            if (self::form()->validate()) {
                $this->response->goBack();
            }

            $moment = $this->request->from(
                'content',
                'created',
                'uid',
                'status',
                'ip'
            );

            $mediaIds = $this->normalizeMediaIds(
                $this->request->get('media_ids', '[]')
            );

            $moment['uid'] = $moment['uid'] ?? $this->user->uid;
        }

        $moment['content'] = Utils::convertToLinks(
            Common::removeXSS($moment['content']),
            '/moments?topic='
        );

        $moment['created'] = $moment['created'] ?? $this->options->time;
        $moment['topics'] = Utils::parseHashtags($moment['content']);
        $moment['status'] = $moment['status'] ?? 1;
        $moment['ip'] = $moment['ip'] ?? $this->request->getIp();

        // 插入动态，取得新生成的 mid。
        $moment['mid'] = $this->db->query(
            $this->db->insert('table.moments')->rows($moment)
        );

        if (!$moment['mid']) {
            throw new \RuntimeException(_t('动态发布失败'));
        }

        // 动态创建成功后，再建立媒体关联。
        $this->syncMomentMedia((int) $moment['mid'], $mediaIds);

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            Notice::alloc()->highlight('moment-' . $moment['mid']);
            Notice::alloc()->set(_t('动态已经被增加'), 'success');

            $this->response->redirect(
                Common::url(
                    'extending.php?panel=Moments/manage.php',
                    $this->options->adminUrl
                )
            );
        } else {
            $this->response->throwJson([
                'code' => 200,
                'message' => 'Success',
                'data' => $moment
            ]);
        }
    }

    /**
     * 更新动态
     *
     * @throws Db\Exception
     */
    public function updateMoment()
    {
        $isJson = $this->request->isJson();

        $hasMediaIds = false;
        $mediaIds = [];

        if ($isJson) {
            // JSON 请求：动态 ID 单独获取。
            $mid = (int) $this->request->get('mid');

            $rows = $this->request->get('@json', []);

            if (!is_array($rows)) {
                throw new \InvalidArgumentException(
                    _t('无效的动态更新数据')
                );
            }

            // 判断请求是否明确提交了附件列表。
            $hasMediaIds = array_key_exists('media_ids', $rows);

            if ($hasMediaIds) {
                $mediaIds = $this->normalizeMediaIds(
                    $rows['media_ids']
                );
            }

            // 附件关联字段不能写入动态主表。
            unset($rows['media_ids'], $rows['mid']);

            // 过滤 NULL，避免覆盖数据库中的非空字段。
            $rows = array_filter(
                $rows,
                static function ($value) {
                    return $value !== null;
                }
            );
        } else {
            /** 验证格式 */
            if (self::form()->validate()) {
                $this->response->goBack();
            }

            $mid = (int) $this->request->get('mid');

            // 编辑表单只更新正文，不覆盖 created、uid、status、ip。
            $rows = $this->request->from('content');

            // 判断是否提交了附件列表。
            $mediaIdsValue = $this->request->get('media_ids', null);

            $hasMediaIds = $mediaIdsValue !== null;

            if ($hasMediaIds) {
                $mediaIds = $this->normalizeMediaIds(
                    $mediaIdsValue
                );
            }
        }

        if ($mid <= 0) {
            throw new \InvalidArgumentException(
                _t('无效的动态 ID')
            );
        }

        // 确认动态存在。
        $moment = $this->db->fetchRow(
            $this->db->select('mid')
                ->from('table.moments')
                ->where('mid = ?', $mid)
        );

        if (!$moment) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('动态不存在')
            ]);
        }

        // 更新正文时同步处理链接和话题。
        if (array_key_exists('content', $rows)) {
            $rows['content'] = Utils::convertToLinks(
                Common::removeXSS($rows['content']),
                '/moments?topic='
            );

            $rows['topics'] = Utils::parseHashtags(
                $rows['content']
            );
        }

        $updated = false;

        // 更新动态主表。
        if ($rows) {
            $this->db->query(
                $this->db->update('table.moments')
                    ->rows($rows)
                    ->where('mid = ?', $mid)
            );

            $updated = true;
        }

        // 只有明确提交了 media_ids，才同步附件关联。
        if ($hasMediaIds) {
            $this->syncMomentMedia($mid, $mediaIds);

            $updated = true;
        }

        if (!$this->request->isAjax() && !$isJson) {
            /** 提示信息 */
            Notice::alloc()->set(
                $updated
                    ? _t('动态已经被更新')
                    : _t('没有动态被更新'),
                $updated ? 'success' : 'notice'
            );

            /** 转向原页 */
            $this->response->redirect(
                Common::url(
                    'extending.php?panel=Moments/manage.php',
                    $this->options->adminUrl
                )
            );
        } else {
            $this->response->throwJson([
                'code' => 200,
                'message' => $updated
                    ? _t('动态已经被更新')
                    : _t('没有动态被更新')
            ]);
        }
    }

    /**
     * 删除动态及其关联附件。
     *
     * 删除顺序：
     * 1. 查询动态关联的媒体
     * 2. 逐个删除实际文件
     * 3. 删除媒体关联记录
     * 4. 删除媒体记录
     * 5. 删除动态
     *
     * 如果某个附件删除失败，则保留该附件及当前动态，
     * 并停止处理当前动态。批量删除时继续处理其他动态。
     *
     * @throws Db\Exception
     */
    public function deleteMoment()
    {
        $mids = $this->request->filter('int')->getArray('mid');

        $deleteCount = 0;
        $deleteErrors = [];

        if ($mids) {
            foreach (array_unique($mids) as $mid) {
                $mid = (int) $mid;

                if ($mid <= 0) {
                    continue;
                }

                // 确认动态存在。
                $moment = $this->db->fetchRow(
                    $this->db->select('mid')
                        ->from('table.moments')
                        ->where('mid = ?', $mid)
                );

                if (!$moment) {
                    continue;
                }

                // 获取当前动态关联的媒体 ID。
                $relations = $this->db->fetchAll(
                    $this->db->select('media_id')
                        ->from('table.moments_media_rel')
                        ->where('mid = ?', $mid)
                );

                $mediaIds = array_unique(array_map(
                    static function ($row) {
                        return (int) $row['media_id'];
                    },
                    $relations
                ));

                $failed = false;

                foreach ($mediaIds as $mediaId) {
                    if ($mediaId <= 0) {
                        continue;
                    }

                    try {
                        // 获取媒体记录。
                        $media = $this->db->fetchRow(
                            $this->db->select()
                                ->from('table.moments_media')
                                ->where('id = ?', $mediaId)
                        );

                        // 媒体记录已经不存在，只清理残留关联。
                        if (!$media) {
                            $this->db->query(
                                $this->db->delete('table.moments_media_rel')
                                    ->where('media_id = ?', $mediaId)
                            );

                            continue;
                        }

                        // 先删除实际文件。
                        Storage\StorageManager::deleteImage($media);

                        // 实际文件删除成功后，删除该媒体的所有关联记录。
                        $this->db->query(
                            $this->db->delete('table.moments_media_rel')
                                ->where('media_id = ?', $mediaId)
                        );

                        // 最后删除媒体记录。
                        $result = $this->db->query(
                            $this->db->delete('table.moments_media')
                                ->where('id = ?', $mediaId)
                        );

                        if (!$result) {
                            throw new \RuntimeException(
                                '媒体记录删除失败，媒体 ID：' . $mediaId
                            );
                        }
                    } catch (\Throwable $e) {
                        $failed = true;

                        $message = sprintf(
                            '删除动态 %d 的媒体 %d 失败：%s',
                            $mid,
                            $mediaId,
                            $e->getMessage()
                        );

                        $deleteErrors[] = $message;

                        error_log('[Moments] ' . $message);

                        // 当前动态停止清理，保留剩余关联及动态记录。
                        break;
                    }
                }

                if ($failed) {
                    continue;
                }

                // 清理可能残留的当前动态关联记录。
                $this->db->query(
                    $this->db->delete('table.moments_media_rel')
                        ->where('mid = ?', $mid)
                );

                // 所有关联附件清理成功后，删除动态。
                $result = $this->db->query(
                    $this->db->delete('table.moments')
                        ->where('mid = ?', $mid)
                );

                if ($result) {
                    $deleteCount++;
                }
            }
        }

        // 生成提示信息。
        if ($deleteErrors) {
            $message = $deleteCount > 0
                ? _t('部分动态已经删除，部分动态删除失败')
                : _t('动态删除失败，请检查错误日志');
        } else {
            $message = $deleteCount > 0
                ? _t('动态已经删除')
                : _t('没有动态被删除');
        }

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            Notice::alloc()->set(
                $message,
                $deleteCount > 0 ? 'success' : 'notice'
            );

            $this->response->redirect(
                Common::url(
                    'extending.php?panel=Moments/manage.php',
                    $this->options->adminUrl
                )
            );
        } else {
            $this->response->throwJson([
                'code' => $deleteErrors ? 400 : 200,
                'status' => $deleteErrors ? 0 : 1,
                'message' => $message,
                'data' => [
                    'deleted' => $deleteCount,
                    'errors' => $deleteErrors
                ]
            ]);
        }
    }

    /**
     * 获取单条动态
     */
    public function getMoment()
    {
        $mid = $this->request->filter('int')->get('mid');
        $query = $this->db->query($this->db->select()->from('table.moments')->where('mid = ?', $mid));
        $moment = $this->db->fetchRow($query);

        // 动态不存在
        if (!$moment) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('动态不存在')
            ]);
        }

        // 隐藏动态只允许管理员或有效 API Token 访问
        if (
            (int) $moment['status'] !== 1
            && !$this->user->pass('administrator', true)
            && !$this->authenticate(false)
        ) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('动态不存在')
            ]);
        }

        $moment = $this->formatMoment($moment);

        $this->response->throwJson([
            'code' => 200,
            'message' => 'Success',
            'data' => $moment
        ]);
    }

    /**
     * 公开动态
     */
    public function publicMoment()
    {
        $this->updateStatus(1, '公开');
    }

    /**
     * 隐藏动态
     */
    public function privateMoment()
    {
        $this->updateStatus(0, '隐藏');
    }

    /**
     * 更新动态状态
     *
     * @throws Db\Exception
     */
    private function updateStatus($status, $word)
    {
        $mids = $this->request->filter('int')->getArray('mid');
        $updateCount = 0;

        if ($mids) {
            foreach ($mids as $mid) {
                if ($this->db->query($this->db->update('table.moments')->rows(['status' => $status])
                    ->where('mid = ?', $mid))) {
                    $updateCount++;
                }
            }
        }

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            /** 提示信息 */
            Notice::alloc()->set(
                $updateCount > 0 ? _t('动态已经被' . $word) : _t('没有动态被' . $word),
                $updateCount > 0 ? 'success' : 'notice'
            );
            /** 转向原页 */
            $this->response->redirect(Common::url('extending.php?panel=Moments/manage.php', $this->options->adminUrl));
        } else {
            $this->response->throwJson([
                'code' => 200,
                'message' => $updateCount > 0 ? _t('动态已经被' . $word) : _t('没有动态被' . $word)
            ]);
        }
    }

    /**
     * 规范化媒体 ID 列表。
     *
     * 支持 PHP 数组和 JSON 数组字符串。
     *
     * @param mixed $mediaIds
     * @return array
     */
    private function normalizeMediaIds($mediaIds): array
    {
        if (is_string($mediaIds)) {
            $mediaIds = json_decode($mediaIds, true);

            if (!is_array($mediaIds)) {
                throw new \InvalidArgumentException('媒体 ID 列表格式不正确');
            }
        }

        if (!is_array($mediaIds)) {
            throw new \InvalidArgumentException('媒体 ID 列表必须是数组');
        }

        $ids = [];

        foreach ($mediaIds as $id) {
            if (
                !is_scalar($id)
                || !ctype_digit((string) $id)
                || (int) $id <= 0
            ) {
                throw new \InvalidArgumentException('存在无效的媒体 ID');
            }

            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * 验证媒体记录是否存在。
     *
     * @param array $mediaIds
     * @return void
     */
    private function validateMediaIds(array $mediaIds): void
    {
        foreach ($mediaIds as $mediaId) {
            $media = $this->db->fetchRow(
                $this->db->select('id')
                    ->from('table.moments_media')
                    ->where('id = ?', $mediaId)
            );

            if (!$media) {
                throw new \RuntimeException(
                    '媒体记录不存在，ID：' . $mediaId
                );
            }
        }
    }

    /**
     * 同步动态与媒体的关联关系。
     *
     * 先增加新关联，再删除不再使用的旧关联，
     * 避免删除旧关联后新增关联失败导致原有关系丢失。
     *
     * @param int $mid 动态 ID
     * @param array $mediaIds 最终媒体 ID 列表
     * @return void
     */
    private function syncMomentMedia(int $mid, array $mediaIds): void
    {
        if ($mid <= 0) {
            throw new \InvalidArgumentException('无效的动态 ID');
        }

        $mediaIds = $this->normalizeMediaIds($mediaIds);

        // 在修改关联表之前，先验证所有媒体记录。
        $this->validateMediaIds($mediaIds);

        // 获取当前关联。
        $rows = $this->db->fetchAll(
            $this->db->select('media_id')
                ->from('table.moments_media_rel')
                ->where('mid = ?', $mid)
        );

        $currentIds = array_map(
            static function ($row) {
                return (int) $row['media_id'];
            },
            $rows
        );

        $toAdd = array_values(array_diff($mediaIds, $currentIds));
        $toRemove = array_values(array_diff($currentIds, $mediaIds));

        // 先新增关联。
        foreach ($toAdd as $mediaId) {
            $this->db->query(
                $this->db->insert('table.moments_media_rel')->rows([
                    'mid' => $mid,
                    'media_id' => $mediaId
                ])
            );
        }

        // 再删除已经不需要的关联。
        foreach ($toRemove as $mediaId) {
            $this->db->query(
                $this->db->delete('table.moments_media_rel')
                    ->where('mid = ?', $mid)
                    ->where('media_id = ?', $mediaId)
            );
        }
    }

    /**
     * 格式化动态
     *
     * @param array $moment 动态数据
     * @return array 格式化后的动态数据
     */
    private function formatMoment($moment)
    {
        $moment['dateWord'] = (new \Typecho\Date($moment['created']))->word();
        return $moment;
    }

    /**
     * API 鉴权
     *
     * @param bool $required 是否强制要求有效 Token
     * @return $this|false
     */
    private function authenticate(bool $required = true)
    {
        // API 未开启
        if (!$this->pluginOptions->isOpenApi) {
            if ($required) {
                $this->response->throwJson([
                    'code' => 404,
                    'status' => 0,
                    'message' => _t('接口不存在')
                ]);
            }

            return false;
        }

        $token = $this->extractToken();

        // Token 有效
        if ($token && $token === $this->pluginOptions->token) {
            return $this;
        }

        // 非强制认证模式：只返回认证结果
        if (!$required) {
            return false;
        }

        // 强制认证模式：返回对应错误
        $this->response->throwJson([
            'code' => 401,
            'status' => 0,
            'message' => $token
                ? _t('无效的 token')
                : _t('缺少必要 Token')
        ]);
    }

    /**
     * 从请求中提取 Token
     */
    private function extractToken()
    {
        // 1. 从Authorization头获取
        $authHeader = $this->request->getHeader('Authorization', $this->request->getServer('HTTP_AUTHORIZATION'));
        if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            return $matches[1];
        }

        // 2. 从查询参数获取
        $token = $this->request->get('access_token');
        if ($token) {
            return $token;
        }

        return null;
    }

    /**
     * 生成表单
     */
    public function form(): Form
    {
        /** 构建表格 */
        $form = new Form(Helper::security()->getIndex('/action/moments-edit'), Form::POST_METHOD);

        /** 动态内容 */
        $content = new Form\Element\Textarea('content', null, null, '');
        $content->input->setAttribute('class', 'w-100');
        $content->input->setAttribute('style', 'height: 142px;');
        $content->input->setAttribute('placeholder', _t('内容支持markdown语法，还支持一些特殊的标记，比如:
网易云音乐 / B站视频: 直接将链接复制进来
示例: https://www.bilibili.com/video/BV1u1jsz2E6f
豆瓣卡片格式: [标题|评分|简介|封面图(可选)|作者(可选)](豆瓣链接)
示例: [七日世界|5.2|简介|https://img1.doubanio.com/lpic/s36104107.jpg](https://book.douban.com/subject/36104107)'));
        $form->addInput($content);

        $submit = new Form\Element\Submit('submit', null, _t('发布动态'));
        $submit->input->setAttribute('class', 'btn primary');
        $submit->setAttribute('style', 'text-align: right;');
        $form->addItem($submit);

        /** 用户动作 */
        $do = new Form\Element\Hidden('do', null, 'insert');
        $form->addInput($do);

        $mediaIds = new Form\Element\Hidden('media_ids', null, '[]');
        $form->addInput($mediaIds);

        $content->addRule('required', _t('必须填写动态内容'));
        // $content->addRule('xssCheck', _t('请不要在动态内容中使用特殊字符'));

        return $form;
    }

    /**
     * 上传图片并登记到 Moments 媒体库。
     *
     * 编辑已有动态时，上传成功后立即建立媒体关联。
     * 新建动态则等 insertMoment() 时再建立关联。
     *
     * @return void
     */
    public function uploadMedia(): void
    {
        $file = $_FILES['file'] ?? null;

        if (!is_array($file)) {
            $this->response->throwJson([
                'code' => 400,
                'status' => 0,
                'message' => _t('请选择要上传的图片')
            ]);
        }

        try {
            // 编辑已有动态时，前端会提交 mid。
            $mid = (int) $this->request->filter('int')->get('mid', 0);

            if ($mid > 0) {
                $moment = $this->db->fetchRow(
                    $this->db->select('mid')
                        ->from('table.moments')
                        ->where('mid = ?', $mid)
                );

                if (!$moment) {
                    throw new \RuntimeException(_t('要关联的动态不存在'));
                }
            }

            // 统一经过 Typecho Upload。
            $media = Storage\StorageManager::uploadImage($file);
            $media['created'] = (int) $this->options->time;

            // 仅写入 Moments 媒体表。
            $mediaId = $this->db->query(
                $this->db->insert('table.moments_media')->rows($media)
            );

            if (!$mediaId) {
                throw new \RuntimeException(
                    _t('图片已上传，但媒体记录保存失败')
                );
            }

            // 编辑已有动态时，上传完成立即建立关联。
            if ($mid > 0) {
                $rows = $this->db->fetchAll(
                    $this->db->select('media_id')
                        ->from('table.moments_media_rel')
                        ->where('mid = ?', $mid)
                );

                $mediaIds = array_map(
                    static function ($row) {
                        return (int) $row['media_id'];
                    },
                    $rows
                );

                $mediaIds[] = (int) $mediaId;

                $this->syncMomentMedia($mid, $mediaIds);
            }

            $this->response->throwJson([
                'code' => 200,
                'status' => 1,
                'message' => _t('图片上传成功'),
                'data' => [
                    'id' => (int) $mediaId,
                    'type' => $media['type'],
                    'name' => $media['name'],
                    'url' => $media['url'],
                    'mime' => $media['mime'],
                    'size' => $media['size'],
                    'created' => $media['created']
                ]
            ]);
        } catch (\Throwable $e) {
            $this->response->throwJson([
                'code' => 400,
                'status' => 0,
                'message' => $e->getMessage() ?: _t('图片上传失败')
            ]);
        }
    }

    /**
     * 获取动态已关联的媒体列表。
     *
     * 供 Moments 后台编辑页面初始化附件列表使用。
     *
     * @return void
     */
    public function getMomentMedia(): void
    {
        $mid = (int) $this->request->get('mid', 0);

        if ($mid <= 0) {
            $this->response->throwJson([
                'code' => 400,
                'status' => 0,
                'message' => _t('无效的动态 ID')
            ]);
        }

        // 确认动态存在。
        $moment = $this->db->fetchRow(
            $this->db->select('mid')
                ->from('table.moments')
                ->where('mid = ?', $mid)
        );

        if (!$moment) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('动态不存在')
            ]);
        }

        // 按关联表中的顺序读取媒体 ID。
        $relations = $this->db->fetchAll(
            $this->db->select('media_id')
                ->from('table.moments_media_rel')
                ->where('mid = ?', $mid)
        );

        $mediaList = [];

        foreach ($relations as $relation) {
            $mediaId = (int) $relation['media_id'];

            if ($mediaId <= 0) {
                continue;
            }

            $media = $this->db->fetchRow(
                $this->db->select(
                    'id',
                    'type',
                    'name',
                    'file_id',
                    'url',
                    'mime',
                    'size',
                    'created'
                )
                    ->from('table.moments_media')
                    ->where('id = ?', $mediaId)
            );

            // 关联记录对应的媒体不存在时跳过。
            if (!$media) {
                continue;
            }

            $mediaList[] = [
                'id' => (int) $media['id'],
                'type' => $media['type'],
                'name' => $media['name'],
                'file_id' => $media['file_id'],
                'url' => $media['url'],
                'mime' => $media['mime'],
                'size' => (int) $media['size'],
                'created' => (int) $media['created']
            ];
        }

        $this->response->throwJson([
            'code' => 200,
            'status' => 1,
            'message' => 'Success',
            'data' => $mediaList
        ]);
    }

    /**
     * 删除单张媒体及其所有关联。
     *
     * 删除顺序：
     * 1. 删除实际文件
     * 2. 删除媒体关联记录
     * 3. 删除媒体记录
     *
     * @return void
     */
    public function deleteMedia(): void
    {
        $mediaId = (int) $this->request->filter('int')->get('media_id', 0);

        if ($mediaId <= 0) {
            $this->response->throwJson([
                'code' => 400,
                'status' => 0,
                'message' => _t('无效的媒体 ID')
            ]);
        }

        try {
            // 获取媒体记录。
            $media = $this->db->fetchRow(
                $this->db->select()
                    ->from('table.moments_media')
                    ->where('id = ?', $mediaId)
            );

            if (!$media) {
                throw new \RuntimeException(_t('媒体记录不存在'));
            }

            // 先删除实际文件。
            Storage\StorageManager::deleteImage($media);

            // 实际文件删除成功后，删除该媒体的所有关联记录。
            $this->db->query(
                $this->db->delete('table.moments_media_rel')
                    ->where('media_id = ?', $mediaId)
            );

            // 最后删除媒体记录。
            $result = $this->db->query(
                $this->db->delete('table.moments_media')
                    ->where('id = ?', $mediaId)
            );

            if (!$result) {
                throw new \RuntimeException(_t('媒体记录删除失败'));
            }

            $this->response->throwJson([
                'code' => 200,
                'status' => 1,
                'message' => _t('图片已经删除')
            ]);
        } catch (\Throwable $e) {
            $this->response->throwJson([
                'code' => 400,
                'status' => 0,
                'message' => $e->getMessage() ?: _t('图片删除失败')
            ]);
        }
    }

    /**
     * 开放 API：上传媒体。
     *
     * POST /api/moments/media
     * 必须通过 API Token 认证。
     *
     * @return void
     */
    public function dispatchMediaUpload(): void
    {
        $this->on($this->request->isPost())
            ->authenticate()
            ->uploadMedia();
    }

    /**
     * 开放 API：获取动态关联的媒体。
     *
     * GET /api/moments/{mid}/media
     * 必须通过 API Token 认证。
     *
     * @return void
     */
    public function dispatchMomentMedia(): void
    {
        $this->on($this->request->isGet())
            ->authenticate()
            ->getMomentMedia();
    }

    /**
     * 开放 API：删除媒体。
     *
     * DELETE /api/moments/media/{media_id}
     * 必须通过 API Token 认证。
     *
     * @return void
     */
    public function dispatchMediaDelete(): void
    {
        $this->on('DELETE' === $this->request->getServer('REQUEST_METHOD'))
            ->authenticate()
            ->deleteMedia();
    }

    /**
     * API 请求分发
     */
    public function dispatch()
    {
        // 传统传参非 body 参数
        if ($this->request->get('mid')) {
            $this->on($this->request->isGet())->getMoment();
            $this->on($this->request->isPut())->authenticate()->updateMoment();
            $this->on('DELETE' == $this->request->getServer('REQUEST_METHOD'))->authenticate()->deleteMoment();
        } else {
            $this->on($this->request->isPost())->authenticate()->insertMoment();
            $this->on($this->request->isGet())->getMoments();
        }
    }

    /**
     * 绑定动作
     *
     * @access public
     * @return void
     * @throws Exception
     */
    public function action()
    {
        Helper::security()->protect();
        $this->user->pass('administrator');
        $this->on($this->request->is('do=uploadMedia'))->uploadMedia();
        $this->on($this->request->is('do=getMomentMedia'))->getMomentMedia();
        $this->on($this->request->is('do=deleteMedia'))->deleteMedia();
        $this->on($this->request->is('do=insert'))->insertMoment();
        $this->on($this->request->is('do=delete'))->deleteMoment();
        $this->on($this->request->is('do=edit'))->updateMoment();
        $this->on($this->request->is('do=public'))->publicMoment();
        $this->on($this->request->is('do=private'))->privateMoment();
    }
}
