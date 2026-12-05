<?php

namespace TypechoPlugin\Moments;

include 'header.php';
include 'menu.php';

$moments = Widget::alloc();
?>

<main class="main">
    <div class="body container">
        <div class="typecho-page-title">
            <h2><?php _e('管理动态'); ?></h2>
        </div>

        <div class="row typecho-page-main" role="form">
            <div class="col-mb-12 col-tb-8 col-tb-offset-2">
                <div class="col-mb-12 typecho-post-area">
                    <h3><?php _e('发布动态'); ?></h3>

                    <?php $moments->form()->render(); ?>

                    <!-- Moments 图片上传区域：由 moments-upload.js 移动到当前编辑器下方 -->
                    <div id="upload-panel" class="p">
                        <div
                            id="moments-upload-area"
                            class="upload-area"
                        >
                            <?php _e(
                                '拖放图片到这里<br>或者 %s选择图片上传%s',
                                '<a href="###" class="upload-file">',
                                '</a>'
                            ); ?>
                        </div>

                        <input
                            type="file"
                            id="moments-file-input"
                            accept="image/*"
                            multiple
                            hidden
                        >

                        <ul id="file-list" aria-live="polite"></ul>
                    </div>
                </div><!-- post area -->

                <div class="col-mb-12 typecho-option">
                    <h3><?php _e('我的动态'); ?></h3>

                    <div class="typecho-table-wrap">
                        <form method="post" class="typecho-list-operate">
                            <div class="operate">
                                <label>
                                    <i class="sr-only"><?php _e('全选'); ?></i>
                                    <input type="checkbox" class="typecho-table-select-all" />
                                </label>

                                <div class="btn-group btn-drop">
                                    <button class="btn dropdown-toggle btn-s" type="button">
                                        <i class="sr-only"><?php _e('操作'); ?></i>
                                        <?php _e('选中项'); ?>
                                        <i class="i-caret-down"></i>
                                    </button>

                                    <ul class="dropdown-menu">
                                        <li>
                                            <a href="<?php $security->index('/action/moments-edit?do=public'); ?>">
                                                <?php _e('公开'); ?>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?php $security->index('/action/moments-edit?do=private'); ?>">
                                                <?php _e('隐藏'); ?>
                                            </a>
                                        </li>
                                        <li>
                                            <a
                                                lang="<?php _e('你确认要删除这些动态吗?'); ?>"
                                                href="<?php $security->index('/action/moments-edit?do=delete'); ?>"
                                            >
                                                <?php _e('删除'); ?>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </form>

                        <form method="post" name="manage_moments" class="operate-form">
                            <table class="typecho-list-table">
                                <colgroup>
                                    <col width="5%" class="kit-hidden-mb"/>
                                    <col width="95%"/>
                                </colgroup>

                                <tbody class="moments">
                                    <?php if ($moments->have()): ?>
                                        <?php while ($moments->next()): ?>
                                            <tr
                                                id="moment-<?php $moments->mid(); ?>"
                                                data-moment="<?php
                                                    $moment = [
                                                        'mid' => $moments->mid,
                                                        'content' => $moments->content,
                                                        'created' => $moments->created,
                                                        'uid' => $moments->uid,
                                                        'status' => $moments->status,
                                                        'ip' => $moments->ip,
                                                    ];

                                                    echo htmlspecialchars(json_encode($moment));
                                                ?>"
                                            >
                                                <td class="kit-hidden-mb">
                                                    <input
                                                        type="checkbox"
                                                        value="<?php $moments->mid(); ?>"
                                                        name="mid[]"
                                                    />
                                                </td>

                                                <td valign="top" class="comment-body">
                                                    <div class="comment-date">
                                                        <?php $moments->dateWord(); ?>
                                                        <?php $moments->ip(); ?>
                                                    </div>

                                                    <div class="comment-content">
                                                        <p><?php $moments->content(); ?></p>
                                                    </div>

                                                    <div class="comment-action">
                                                        <?php if (1 == $moments->status): ?>
                                                            <span class="weak"><?php _e('公开'); ?></span>
                                                        <?php else: ?>
                                                            <a
                                                                href="<?php $security->index('/action/moments-edit?do=public&mid=' . $moments->mid); ?>"
                                                                class="operate-public"
                                                            >
                                                                <?php _e('公开'); ?>
                                                            </a>
                                                        <?php endif; ?>

                                                        <?php if (0 == $moments->status): ?>
                                                            <span class="weak"><?php _e('隐藏'); ?></span>
                                                        <?php else: ?>
                                                            <a
                                                                href="<?php $security->index('/action/moments-edit?do=private&mid=' . $moments->mid); ?>"
                                                                class="operate-private"
                                                            >
                                                                <?php _e('隐藏'); ?>
                                                            </a>
                                                        <?php endif; ?>

                                                        <a
                                                            href="#moment-<?php $moments->mid(); ?>"
                                                            rel="<?php $security->index('/action/moments-edit?do=edit&mid=' . $moments->mid); ?>"
                                                            class="operate-edit"
                                                        >
                                                            <?php _e('编辑'); ?>
                                                        </a>

                                                        <a
                                                            lang="<?php _e('你确认要删除这条动态吗?'); ?>"
                                                            href="<?php $security->index('/action/moments-edit?do=delete&mid=' . $moments->mid); ?>"
                                                            class="operate-delete"
                                                        >
                                                            <?php _e('删除'); ?>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="2" class="none">
                                                <?php _e('没有动态'); ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </form>

                        <form method="get" class="typecho-list-operate">
                            <div class="operate">
                                <label>
                                    <i class="sr-only"><?php _e('全选'); ?></i>
                                    <input type="checkbox" class="typecho-table-select-all">
                                </label>

                                <div class="btn-group btn-drop">
                                    <button class="btn dropdown-toggle btn-s" type="button">
                                        <i class="sr-only"><?php _e('操作'); ?></i>
                                        <?php _e('选中项'); ?>
                                        <i class="i-caret-down"></i>
                                    </button>

                                    <ul class="dropdown-menu">
                                        <li>
                                            <a href="<?php $security->index('/action/moments-edit?do=public'); ?>">
                                                <?php _e('公开'); ?>
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?php $security->index('/action/moments-edit?do=private'); ?>">
                                                <?php _e('隐藏'); ?>
                                            </a>
                                        </li>
                                        <li>
                                            <a
                                                lang="<?php _e('你确认要删除这些动态吗?'); ?>"
                                                href="<?php $security->index('/action/moments-edit?do=delete'); ?>"
                                            >
                                                <?php _e('删除'); ?>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <ul class="typecho-pager">
                                <?php $moments->pageNav(); ?>
                            </ul>
                        </form>
                    </div>
                </div><!-- list area -->
            </div>
        </div>
    </div>
</main>

<?php
include 'copyright.php';
include 'common-js.php';
include 'table-js.php';
?>

<script>
window.MomentsConfig = {
    uploadUrl: '<?php $security->index('/action/moments-edit?do=uploadMedia'); ?>',
    mediaUrl: '<?php $security->index('/action/moments-edit?do=getMomentMedia'); ?>',
    deleteUrl: '<?php $security->index('/action/moments-edit?do=deleteMedia'); ?>',
    thumbnailSize: <?php echo (int) $options->plugin('Moments')->thumbnailSize ?: 200; ?>
};

(function () {
    $(document).ready(function () {
        // 记住滚动条
        function rememberScroll () {
            $(window).bind('beforeunload', function () {
                $.cookie('__typecho_moments_scroll', $('body').scrollTop());
            });
        }

        // 自动滚动
        (function () {
            var scroll = $.cookie('__typecho_moments_scroll');

            if (scroll) {
                $.cookie('__typecho_moments_scroll', null);
                $('html, body').scrollTop(scroll);
            }
        })();

        $('.operate-delete').click(function () {
            var t = $(this), href = t.attr('href'), tr = t.parents('tr');

            if (confirm(t.attr('lang'))) {
                tr.fadeOut(function () {
                    rememberScroll();
                    window.location.href = href;
                });
            }

            return false;
        });

        $('.operate-public, .operate-private').click(function () {
            rememberScroll();
            window.location.href = $(this).attr('href');
            return false;
        });

        // 编辑动态
        $('.operate-edit').click(function () {
            var tr = $(this).parents('tr'),
                t = $(this),
                id = tr.attr('id'),
                moment = tr.data('moment');

            tr.hide();

            var edit = $('<tr class="comment-edit"><td></td>'
                + '<td valign="top">'
                + '<form method="post" action="'
                + t.attr('rel')
                + '" class="moment-edit-content">'
                + '<input type="hidden" name="mid" value="'
                + Number(moment.mid)
                + '">'
                + '<input type="hidden" name="media_ids" value="[]">'
                + '<p><label for="'
                + id
                + '-content"><?php _e('内容'); ?></label>'
                + '<textarea name="content" id="'
                + id
                + '-content" rows="6" class="w-90 mono"></textarea></p>'
                + '<p><button type="submit" class="btn btn-s primary"><?php _e('提交'); ?></button> '
                + '<button type="button" class="btn btn-s cancel"><?php _e('取消'); ?></button></p>'
                + '</form></td></tr>')
                .data('id', id)
                .data('moment', moment)
                .insertAfter(tr);

            var textarea = $('textarea[name="content"]', edit);

            textarea.val(moment.content);

            // 激活当前编辑器，并加载这条动态的历史媒体。
            if (window.MomentsUpload) {
                window.MomentsUpload.activate(textarea[0], Number(moment.mid));
            }

            textarea.focus();

            // 取消编辑
            $('.cancel', edit).click(function () {
                var editRow = $(this).parents('tr');

                // 切回新建动态编辑器。
                var createTextarea = $('textarea[name="content"]').first();

                if (window.MomentsUpload && createTextarea.length) {
                    window.MomentsUpload.activate(createTextarea[0], 0);
                }

                $('#' + editRow.data('id')).show();
                editRow.remove();
            });

            // 保存编辑
            $('form', edit).submit(function () {
                var form = $(this),
                    editRow = form.parents('tr'),
                    oldTr = $('#' + editRow.data('id')),
                    moment = oldTr.data('moment');

                // 提交前同步当前媒体 ID。
                if (window.MomentsUpload) {
                    window.MomentsUpload.sync();
                }

                form.serializeArray().forEach(function (item) {
                    moment[item.name] = item.value;
                });

                var content = DOMPurify.sanitize(
                    moment.content,
                    {USE_PROFILES: {html: true}}
                );

                $('.comment-content', oldTr).html('<p>' + content + '</p>');
                oldTr.data('moment', moment);

                $.post(form.attr('action'), form.serialize(), function (result) {
                    if (result && Number(result.code) === 200) {
                        $('.comment-content', oldTr).effect('highlight');
                    } else {
                        alert(
                            result && result.message
                                ? result.message
                                : '动态更新失败'
                        );
                    }
                }, 'json').fail(function () {
                    alert('动态更新请求失败');
                });

                oldTr.show();

                // 保存后先切回新建动态编辑器。
                // activate() 会把唯一的上传面板移动回新建表单。
                var createTextarea = $('textarea[name="content"]').first();

                if (window.MomentsUpload && createTextarea.length) {
                    window.MomentsUpload.activate(createTextarea[0], 0);
                }

                // 最后才删除编辑行，避免上传面板跟着编辑行一起被删除。
                editRow.remove();

                return false;
            });

            return false;
        });
    });
})();
</script>

<script src="<?php $options->pluginUrl('Moments/assets/moments-upload.js'); ?>"></script>

<?php
include 'footer.php';
?>
