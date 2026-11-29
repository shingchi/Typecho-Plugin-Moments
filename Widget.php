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

        if (!$this->user->pass('administrator', true)) {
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
            // 请求头要添加 Content-Type: application/json 才能取到 body 的传值
            $moment = $this->request->get('@json', []);

            if (empty($moment['content'])) {
                $this->response->throwJson([
                    'code' => 400,
                    'message' => _t('必须填写动态内容')
                ]);
            }

            $moment['uid'] = $moment['uid'] ?? 1;
        } else {
            /** 验证格式 */
            if (self::form()->validate()) {
                $this->response->goBack();
            }

            $moment = $this->request->from('content', 'created', 'uid', 'status', 'ip');
            $moment['uid'] = $moment['uid'] ?? $this->user->uid;
        }

        $moment['content'] = Utils::convertToLinks(Common::removeXSS($moment['content']), '/moments?topic=');
        $moment['created'] = $moment['created'] ?? $this->options->time;
        $moment['topics'] = Utils::parseHashtags($moment['content']);
        $moment['status'] = $moment['status'] ?? 1;
        $moment['ip'] = $moment['ip'] ?? $this->request->getIp();

        /** 插入数据 */
        $moment['mid'] = $this->db->query($this->db->insert('table.moments')->rows($moment));

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            /** 设置高亮 */
            Notice::alloc()->highlight('moment-' . $moment['mid']);
            /** 提示信息 */
            Notice::alloc()->set(_t('动态已经被增加'), 'success');
            /** 转向原页 */
            $this->response->redirect(Common::url('extending.php?panel=Moments/manage.php', $this->options->adminUrl));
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
        if ($this->request->isJson()) {
            $mid = $this->request->get('mid');
            $rows = $this->request->get('@json', []);
        } else {
            /** 验证格式 */
            if (self::form()->validate()) {
                $this->response->goBack();
            }

            $rows = $this->request->from('mid', 'content', 'created', 'uid', 'status', 'ip');
            $mid = $rows['mid'];
            unset($rows['mid']);
        }

        $updateCount = 0;

        if ($this->db->query($this->db->update('table.moments')->rows($rows)
            ->where('mid = ?', $mid))) {
            $updateCount++;
        }

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            /** 提示信息 */
            Notice::alloc()->set(
                $updateCount > 0 ? _t('动态已经被更新') : _t('没有动态被更新'),
                $updateCount > 0 ? 'success' : 'notice'
            );
            /** 转向原页 */
            $this->response->redirect(Common::url('extending.php?panel=Moments/manage.php', $this->options->adminUrl));
        } else {
            $this->response->throwJson([
                'code' => 200,
                'message' => $updateCount > 0 ? _t('动态已经被更新') : _t('没有动态被更新')
            ]);
        }
    }

    /**
     * 删除动态
     *
     * @throws Db\Exception
     */
    public function deleteMoment()
    {
        $mids = $this->request->filter('int')->getArray('mid');
        $deleteCount = 0;

        /** 删除数据 */
        if ($mids) {
            foreach ($mids as $mid) {
                if ($this->db->query($this->db->delete('table.moments')->where('mid = ?', $mid))) {
                    $deleteCount++;
                }
            }
        }

        if (!$this->request->isAjax() && !$this->request->isJson()) {
            /** 提示信息 */
            Notice::alloc()->set(
                $deleteCount > 0 ? _t('动态已经删除') : _t('没有动态被删除'),
                $deleteCount > 0 ? 'success' : 'notice'
            );
            /** 转向原页 */
            $this->response->redirect(Common::url('extending.php?panel=Moments/manage.php', $this->options->adminUrl));
        } else {
            $this->response->throwJson([
                'code' => 200,
                'message' => $deleteCount > 0 ? _t('动态已经删除') : _t('没有动态被删除')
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
        $moment = $moment ? $this->formatMoment($moment) : [];

        if (!$moment) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('动态不存在')
            ]);
        }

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
     */
    private function authenticate()
    {
        if (!$this->pluginOptions->isOpenApi) {
            $this->response->throwJson([
                'code' => 404,
                'status' => 0,
                'message' => _t('接口不存在')
            ]);
        }

        $token = $this->extractToken();

        if (!$token) {
            $this->response->throwJson([
                'code' => 401,
                'status' => 0,
                'message' => _t('缺少必要 Token')
            ]);
        }

        if ($token !== $this->pluginOptions->token) {
            $this->response->throwJson([
                'code' => 401,
                'status' => 0,
                'message' => _t('无效的 token')
            ]);
        }

        // $json = $this->request->get('@json', []);

        // if (empty($json['uid'])) {
        //     $this->response->throwJson([
        //         'code' => 401,
        //         'status' => 0,
        //         'message' => _t('没有指定发布动态的用户')
        //     ]);
        // }

        // $user = $this->db->fetchRow($this->db->select()->from('table.users')
        //     ->where('uid = ?', $json['uid']));

        // if (!$user) {
        //     $this->response->throwJson([
        //         'code' => 401,
        //         'status' => 0,
        //         'message' => _t('指定发布动态的用户不存在')
        //     ]);
        // }

        return $this;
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

        $content->addRule('required', _t('必须填写动态内容'));
        // $content->addRule('xssCheck', _t('请不要在动态内容中使用特殊字符'));

        return $form;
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
        $this->on($this->request->is('do=insert'))->insertMoment();
        $this->on($this->request->is('do=delete'))->deleteMoment();
        $this->on($this->request->is('do=edit'))->updateMoment();
        $this->on($this->request->is('do=public'))->publicMoment();
        $this->on($this->request->is('do=private'))->privateMoment();
    }
}
