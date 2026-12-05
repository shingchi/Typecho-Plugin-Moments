(function ($) {
  'use strict';

  $(document).ready(function () {
    const uploadArea = $('#moments-upload-area');
    const uploadPanel = $('#upload-panel');
    const uploadButton = $('.upload-file', uploadArea);
    const fileInput = $('#moments-file-input');
    const fileList = $('#file-list');

    if (
      !uploadArea.length ||
      !uploadPanel.length ||
      !uploadButton.length ||
      !fileInput.length ||
      !fileList.length
    ) {
      return;
    }

    const config = window.MomentsConfig || {};

    const uploadUrl = config.uploadUrl;
    const mediaUrl = config.mediaUrl;
    const deleteUrl = config.deleteUrl;

    const thumbnailSize = Math.max(
      1,
      parseInt(config.thumbnailSize, 10) || 500
    );

    if (!uploadUrl) {
      console.error('[Moments] 未配置图片上传地址');
      return;
    }

    if (!mediaUrl) {
      console.warn('[Moments] 未配置历史附件地址');
    }

    if (!deleteUrl) {
      console.error('[Moments] 未配置图片删除地址');
    }

    // 上传队列
    const queue = [];

    // 是否正在处理队列
    let uploading = false;

    // 当前页面上传成功的媒体
    const uploadedMedia = [];

    // 当前编辑器
    let activeTextarea = null;
    let activeForm = null;
    let activeMid = 0;

    // 历史媒体加载状态
    let loadingMedia = false;
    let mediaRequestVersion = 0;

    // 暴露当前媒体列表
    window.momentsUploadedMedia = uploadedMedia;

    /**
     * 获取当前表单
     */
    function getForm(textarea) {
      if (!textarea) {
        return null;
      }

      return $(textarea).closest('form');
    }

    /**
     * 将上传面板移动到当前编辑器下方。
     */
    function moveUploadPanel(textarea) {
      const textareaParagraph = $(textarea).closest('p');

      if (textareaParagraph.length) {
        textareaParagraph.after(uploadPanel);
      } else {
        activeForm.append(uploadPanel);
      }
    }

    /**
     * 获取媒体 ID 输入框
     */
    function getMediaIdsInput() {
      if (!activeForm || !activeForm.length) {
        return $();
      }

      let input = activeForm.find('input[name="media_ids"]');

      if (!input.length) {
        input = $('<input>', {
          type: 'hidden',
          name: 'media_ids',
          value: '[]'
        });

        activeForm.append(input);
      }

      return input;
    }

    /**
     * 同步当前媒体 ID
     */
    function syncMediaIds() {
      const ids = uploadedMedia
        .map(function (media) {
          return Number(media.id);
        })
        .filter(function (id) {
          return Number.isInteger(id) && id > 0;
        });

      const input = getMediaIdsInput();

      if (input.length) {
        input.val(JSON.stringify(ids));
      }

      return ids;
    }

    /**
     * 格式化文件大小
     */
    function formatFileSize(size) {
      return Math.ceil(Number(size) / 1024) + ' Kb';
    }

    /**
     * 创建官方风格的图标
     */
    function createIcon(className) {
      const icon = document.createElement('i');
      icon.className = className;

      return icon;
    }

    /**
     * 创建图片链接弹窗
     */
    function openLinkDialog(url) {
      const overlay = document.createElement('div');
      overlay.className = 'moments-link-modal';

      const dialog = document.createElement('div');
      dialog.className = 'moments-link-dialog';

      const title = document.createElement('h3');
      title.textContent = '图片链接';

      const input = document.createElement('input');
      input.type = 'text';
      input.className = 'text';
      input.readOnly = true;
      input.value = url;

      const actions = document.createElement('div');
      actions.className = 'moments-link-dialog-actions';

      const openButton = document.createElement('a');
      openButton.className = 'btn';
      openButton.href = url;
      openButton.target = '_blank';
      openButton.rel = 'noopener noreferrer';
      openButton.textContent = '打开图片';

      const copyButton = document.createElement('button');
      copyButton.type = 'button';
      copyButton.className = 'btn primary';
      copyButton.textContent = '复制链接';

      const closeButton = document.createElement('button');
      closeButton.type = 'button';
      closeButton.className = 'btn';
      closeButton.textContent = '关闭';

      function closeDialog() {
        overlay.remove();
      }

      copyButton.addEventListener('click', async function () {
        try {
          if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(url);
          } else {
            input.focus();
            input.select();

            if (!document.execCommand('copy')) {
              throw new Error('复制失败');
            }
          }

          copyButton.textContent = '已复制';
        } catch (error) {
          input.focus();
          input.select();
          copyButton.textContent = '请手动复制';
        }
      });

      closeButton.addEventListener('click', closeDialog);

      overlay.addEventListener('click', function (event) {
        if (event.target === overlay) {
          closeDialog();
        }
      });

      actions.append(
        openButton,
        copyButton,
        closeButton
      );

      dialog.append(
        title,
        input,
        actions
      );

      overlay.appendChild(dialog);
      document.body.appendChild(overlay);

      input.focus();
      input.select();
    }

    /**
     * 获取缩略图地址
     *
     * 不再依赖 file_id。
     * 只要媒体有 URL，就尝试添加缩略图转换参数。
     */
    function getThumbnailUrl(media) {
      if (!media || !media.url) {
        return '';
      }

      try {
        const url = new URL(media.url, window.location.href);
        url.searchParams.set('tr', 'w-' + thumbnailSize);

        return url.toString();
      } catch (error) {
        console.warn('[Moments] 无法生成缩略图地址：', error);
        return media.url;
      }
    }

    /**
     * 转义 Markdown 图片名称
     */
    function escapeMarkdownText(value) {
      return String(value || '')
        .replace(/\\/g, '\\\\')
        .replace(/\[/g, '\\[')
        .replace(/\]/g, '\\]');
    }

    /**
     * 转义 Markdown 链接地址
     */
    function escapeMarkdownUrl(value) {
      return String(value || '')
        .replace(/\\/g, '%5C')
        .replace(/\(/g, '%28')
        .replace(/\)/g, '%29')
        .replace(/\s/g, '%20');
    }

    /**
     * 生成 Markdown 图片
     *
     * thumbnail：缩略图链接，点击打开原图
     * image：普通图片，直接显示原图
     */
    function buildImageMarkdown(media, mode) {
      const name = escapeMarkdownText(media.name);
      const originalUrl = escapeMarkdownUrl(media.url);

      if (mode === 'image') {
        return '![' + name + '](' + originalUrl + ')';
      }

      const thumbnailUrl = escapeMarkdownUrl(
        getThumbnailUrl(media)
      );

      return '[![' + name + '](' + thumbnailUrl + ')](' +
        originalUrl +
        ')';
    }

    /**
     * 在当前编辑器光标位置插入 Markdown
     */
    function insertMarkdownAtCursor(textarea, markdown, selection) {
      if (!textarea || !markdown) {
        return;
      }

      const start = selection
        ? selection.start
        : textarea.selectionStart;

      const end = selection
        ? selection.end
        : textarea.selectionEnd;

      const value = textarea.value;

      textarea.value =
        value.substring(0, start) +
        markdown +
        value.substring(end);

      const cursor = start + markdown.length;

      textarea.focus();
      textarea.setSelectionRange(cursor, cursor);

      $(textarea).trigger('input');
    }

    /**
     * 打开图片插入方式选择弹窗
     */
    function openInsertDialog(media) {
      if (!activeTextarea) {
        alert('请先选择要插入图片的编辑框');
        return;
      }

      if (!media || !media.url) {
        alert('图片地址无效，无法插入');
        return;
      }

      const textarea = activeTextarea;

      // 必须在打开弹窗之前保存光标位置。
      // 否则弹窗获得焦点后，原编辑器的选区可能丢失。
      const selection = {
        start: textarea.selectionStart,
        end: textarea.selectionEnd
      };

      const storageKey = 'moments-image-insert-mode';

      let previousMode = 'thumbnail';

      try {
        const savedMode = window.localStorage.getItem(storageKey);

        if (
          savedMode === 'thumbnail' ||
          savedMode === 'image'
        ) {
          previousMode = savedMode;
        }
      } catch (error) {
        // 浏览器禁用 localStorage 时使用默认选项。
      }

      const overlay = document.createElement('div');

      overlay.className = 'moments-insert-modal';

      // 遮罩只负责定位和背景，按钮等仍使用 Typecho 原生样式。
      Object.assign(overlay.style, {
        position: 'fixed',
        inset: '0',
        zIndex: '100000',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '20px',
        boxSizing: 'border-box',
        background: 'rgba(0, 0, 0, .45)'
      });

      const dialog = document.createElement('div');

      dialog.className = 'typecho-option moments-insert-dialog';

      Object.assign(dialog.style, {
        width: '100%',
        maxWidth: '440px',
        maxHeight: '90vh',
        overflowY: 'auto',
        boxSizing: 'border-box',
        padding: '20px',
        background: '#fff',
        borderRadius: '4px',
        boxShadow: '0 8px 32px rgba(0, 0, 0, .2)'
      });

      dialog.setAttribute('role', 'dialog');
      dialog.setAttribute('aria-modal', 'true');

      const title = document.createElement('h3');
      title.textContent = '插入图片';
      title.style.marginTop = '0';

      // 图片预览
      const preview = document.createElement('div');

      Object.assign(preview.style, {
        display: 'flex',
        alignItems: 'center',
        gap: '12px',
        minWidth: '0',
        margin: '16px 0',
        padding: '10px',
        background: '#f6f6f6',
        borderRadius: '3px'
      });

      const image = document.createElement('img');

      image.src = getThumbnailUrl(media);
      image.alt = media.name;

      Object.assign(image.style, {
        display: 'block',
        width: '64px',
        height: '64px',
        flex: '0 0 64px',
        objectFit: 'cover',
        borderRadius: '3px',
        background: '#eee'
      });

      const filename = document.createElement('span');

      filename.textContent = media.name;

      Object.assign(filename.style, {
        minWidth: '0',
        overflow: 'hidden',
        textOverflow: 'ellipsis',
        whiteSpace: 'nowrap',
        fontSize: '13px'
      });

      preview.append(image, filename);

      // 插入方式
      const options = document.createElement('div');

      Object.assign(options.style, {
        display: 'flex',
        flexDirection: 'column',
        gap: '10px'
      });

      function createOption(value, label, description) {
        const wrapper = document.createElement('label');

        Object.assign(wrapper.style, {
          display: 'flex',
          alignItems: 'flex-start',
          gap: '9px',
          padding: '12px',
          border: '1px solid #ddd',
          borderRadius: '3px',
          cursor: 'pointer'
        });

        const radio = document.createElement('input');

        radio.type = 'radio';
        radio.name = 'moments-image-insert-mode';
        radio.value = value;
        radio.checked = previousMode === value;
        radio.style.marginTop = '3px';

        const content = document.createElement('span');

        Object.assign(content.style, {
          display: 'flex',
          flexDirection: 'column',
          gap: '5px',
          minWidth: '0'
        });

        const strong = document.createElement('strong');
        strong.textContent = label;

        const small = document.createElement('small');
        small.textContent = description;

        Object.assign(small.style, {
          color: '#888',
          fontSize: '12px',
          lineHeight: '1.5'
        });

        content.append(strong, small);
        wrapper.append(radio, content);

        return wrapper;
      }

      const thumbnailOption = createOption(
        'thumbnail',
        '缩略图链接',
        '正文显示缩略图，点击图片可以打开原图。'
      );

      const imageOption = createOption(
        'image',
        '普通图片',
        '正文直接显示原图，不添加外层链接。'
      );

      options.append(
        thumbnailOption,
        imageOption
      );

      // 操作按钮
      const actions = document.createElement('div');

      Object.assign(actions.style, {
        display: 'flex',
        justifyContent: 'flex-end',
        gap: '8px',
        marginTop: '20px'
      });

      const cancelButton = document.createElement('button');

      cancelButton.type = 'button';
      cancelButton.className = 'btn btn-s';
      cancelButton.textContent = '取消';

      const insertButton = document.createElement('button');

      insertButton.type = 'button';
      insertButton.className = 'btn btn-s primary';
      insertButton.textContent = '插入图片';

      function closeDialog() {
        if (overlay.isConnected) {
          overlay.remove();
        }

        document.removeEventListener('keydown', handleKeydown);
      }

      function handleKeydown(event) {
        if (event.key === 'Escape') {
          closeDialog();
        }
      }

      cancelButton.addEventListener('click', closeDialog);

      insertButton.addEventListener('click', function () {
        const selected = dialog.querySelector(
          'input[name="moments-image-insert-mode"]:checked'
        );

        const mode = selected
          ? selected.value
          : 'thumbnail';

        const markdown = buildImageMarkdown(media, mode);

        insertMarkdownAtCursor(
          textarea,
          markdown,
          selection
        );

        try {
          window.localStorage.setItem(storageKey, mode);
        } catch (error) {
          // 不影响图片插入。
        }

        closeDialog();
      });

      overlay.addEventListener('click', function (event) {
        if (event.target === overlay) {
          closeDialog();
        }
      });

      actions.append(
        cancelButton,
        insertButton
      );

      dialog.append(
        title,
        preview,
        options,
        actions
      );

      overlay.appendChild(dialog);
      document.body.appendChild(overlay);

      document.addEventListener('keydown', handleKeydown);

      insertButton.focus();
    }

    /**
     * 创建上传列表项
     */
    function createFileItem(file) {
      const item = document.createElement('li');
      item.className = 'loading';

      item.textContent = file.name;

      fileList.append(item);

      return {
        element: item,
        file: file,
        status: 'waiting',
        media: null,
        retryButton: null
      };
    }

    /**
     * 更新上传状态
     */
    function updateStatus(task, message, status) {
      task.status = status;

      task.element.classList.toggle(
        'loading',
        status === 'uploading'
      );

      task.element.classList.toggle(
        'success',
        status === 'success'
      );

      task.element.classList.toggle(
        'error',
        status === 'error'
      );

      if (status === 'error') {
        task.element.textContent = '';

        const name = document.createElement('span');
        name.textContent = task.file.name;

        const error = document.createElement('span');
        error.className = 'moments-upload-error';
        error.textContent = ' · ' + message;

        task.element.append(name, error);
      }
    }

    /**
     * 创建官方风格的附件条目
     */
    function renderFileItem(task) {
      const media = task.media;
      const item = task.element;

      // 文件名：新窗口打开原图
      const name = document.createElement('a');

      name.className = 'insert';
      name.href = media.url;
      name.target = '_blank';
      name.rel = 'noopener noreferrer';
      name.title = '点击查看原图';
      name.textContent = media.name;

      // 附件信息
      const info = document.createElement('div');
      info.className = 'info';

      info.appendChild(
        document.createTextNode(formatFileSize(media.size) + ' ')
      );

      // 插入图片
      const insertLink = document.createElement('a');

      insertLink.className = 'file';
      insertLink.href = '###';
      insertLink.title = '插入图片';

      insertLink.appendChild(
        createIcon('i-edit')
      );

      insertLink.addEventListener('click', function (event) {
        event.preventDefault();

        openInsertDialog(media);
      });

      // 删除附件
      const deleteLink = document.createElement('a');

      deleteLink.className = 'delete';
      deleteLink.href = '###';
      deleteLink.title = '删除附件';

      deleteLink.appendChild(
        createIcon('i-delete')
      );

      let deleting = false;

      deleteLink.addEventListener('click', async function (event) {
        event.preventDefault();

        if (deleting) {
          return;
        }

        if (!deleteUrl) {
          alert('未配置附件删除地址');
          return;
        }

        if (!confirm('确定要删除这张图片吗？删除后无法恢复。')) {
          return;
        }

        deleting = true;

        deleteLink.style.pointerEvents = 'none';
        deleteLink.style.opacity = '0.5';

        try {
          const formData = new FormData();

          formData.append('media_id', String(media.id));

          const response = await fetch(deleteUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
          });

          let result;

          try {
            result = await response.json();
          } catch (error) {
            throw new Error('服务器返回了无效响应');
          }

          if (
            !response.ok ||
            !result ||
            Number(result.code) !== 200 ||
            Number(result.status) !== 1
          ) {
            throw new Error(
              result && result.message
                ? result.message
                : '附件删除失败'
            );
          }

          const index = uploadedMedia.findIndex(function (item) {
            return Number(item.id) === Number(media.id);
          });

          if (index !== -1) {
            uploadedMedia.splice(index, 1);
          }

          syncMediaIds();

          item.remove();

        } catch (error) {
          console.error(
            '[Moments] 附件删除失败：',
            media.id,
            error
          );

          alert(error.message || '附件删除失败');

        } finally {
          deleting = false;

          if (deleteLink.isConnected) {
            deleteLink.style.pointerEvents = '';
            deleteLink.style.opacity = '';
          }
        }
      });

      info.append(
        insertLink,
        document.createTextNode(' '),
        deleteLink
      );

      // 保留官方附件列表结构
      item.replaceChildren(name, info);

      item.classList.remove('loading', 'error', 'success');

      // 上传成功后短暂高亮
      if (typeof $(item).effect === 'function') {
        $(item).effect('highlight', 1000);
      }

      item.dataset.mediaId = String(media.id);
      item.dataset.url = media.url;
      item.dataset.mime = media.mime || '';
    }

    /**
     * 添加重试按钮
     */
    function addRetryButton(task) {
      if (task.retryButton) {
        return;
      }

      const retryButton = document.createElement('button');

      retryButton.type = 'button';
      retryButton.className = 'btn btn-xs';
      retryButton.textContent = '重试';

      retryButton.addEventListener('click', function () {
        if (task.status !== 'error') {
          return;
        }

        retryButton.remove();
        task.retryButton = null;

        enqueue(task.file, task);
        processQueue();
      });

      task.retryButton = retryButton;
      task.element.appendChild(retryButton);
    }

    /**
     * 规范化服务端媒体数据
     */
    function normalizeMedia(data) {
      if (!data) {
        return null;
      }

      const media = {
        id: Number(data.id),
        type: data.type || 'image',
        name: String(data.name || ''),
        file_id: data.file_id || null,
        url: String(data.url || ''),
        mime: data.mime || '',
        size: Number(data.size),
        created: Number(data.created || 0)
      };

      if (
        !media.id ||
        !media.name ||
        !media.url ||
        !Number.isFinite(media.size)
      ) {
        return null;
      }

      return media;
    }

    /**
     * 添加媒体到当前列表
     */
    function addMedia(media, element) {
      const exists = uploadedMedia.some(function (item) {
        return Number(item.id) === Number(media.id);
      });

      if (exists) {
        return;
      }

      uploadedMedia.push(media);

      if (element) {
        element.media = media;
        renderFileItem(element);
      } else {
        createExistingMediaItem(media);
      }

      syncMediaIds();
    }

    /**
     * 创建历史附件列表项
     */
    function createExistingMediaItem(media) {
      const item = document.createElement('li');

      item.className = '';

      const task = {
        element: item,
        file: null,
        status: 'success',
        media: media,
        retryButton: null
      };

      fileList.append(item);
      renderFileItem(task);
    }

    /**
     * 清空当前媒体列表
     */
    function clearMediaList() {
      uploadedMedia.splice(0, uploadedMedia.length);
      fileList.empty();

      syncMediaIds();
    }

    /**
     * 加载动态已有附件
     */
    async function loadExistingMedia(mid, version) {
      if (!mid || !mediaUrl) {
        loadingMedia = false;
        syncMediaIds();
        return;
      }

      loadingMedia = true;

      try {
        const url = new URL(mediaUrl, window.location.href);
        url.searchParams.set('mid', String(mid));

        const response = await fetch(url.toString(), {
          method: 'GET',
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });

        let result;

        try {
          result = await response.json();
        } catch (error) {
          throw new Error('服务器返回了无效响应');
        }

        if (
          !response.ok ||
          !result ||
          Number(result.code) !== 200 ||
          Number(result.status) !== 1 ||
          !Array.isArray(result.data)
        ) {
          throw new Error(
            result && result.message
              ? result.message
              : '获取历史附件失败'
          );
        }

        // 忽略已经切换编辑对象的旧请求
        if (version !== mediaRequestVersion) {
          return;
        }

        result.data.forEach(function (data) {
          const media = normalizeMedia(data);

          if (media) {
            addMedia(media);
          }
        });

      } catch (error) {
        if (version === mediaRequestVersion) {
          console.error(
            '[Moments] 获取历史附件失败：',
            error
          );

          alert(error.message || '获取历史附件失败');
        }
      } finally {
        if (version === mediaRequestVersion) {
          loadingMedia = false;
          syncMediaIds();
        }
      }
    }

    /**
     * 激活编辑器
     *
     * mid = 0 表示新建动态。
     */
    function activate(textarea, mid) {
      if (!textarea) {
        return false;
      }

      if (uploading || queue.length > 0) {
        alert('图片正在上传，请等待上传完成后再切换编辑器');
        return false;
      }

      const nextMid = Number(mid) || 0;
      const nextForm = getForm(textarea);

      if (!nextForm.length) {
        return false;
      }

      if (
        activeTextarea === textarea &&
        activeMid === nextMid
      ) {
        return true;
      }

      mediaRequestVersion++;

      activeTextarea = textarea;
      activeForm = nextForm;
      activeMid = nextMid;

      loadingMedia = false;

      // 将整个上传面板移动到当前编辑表单。
      moveUploadPanel(textarea);

      // 清空上一个编辑器的附件列表。
      clearMediaList();

      // 编辑已有动态时加载历史附件。
      if (nextMid > 0) {
        loadExistingMedia(nextMid, mediaRequestVersion);
      }

      return true;
    }

    /**
     * 上传单张图片
     */
    async function uploadFile(task) {
      updateStatus(task, '正在上传', 'uploading');

      const formData = new FormData();
      formData.append('file', task.file);

      try {
        const response = await fetch(uploadUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: formData
        });

        let result;

        try {
          result = await response.json();
        } catch (error) {
          throw new Error('服务器返回了无效响应');
        }

        if (
          !response.ok ||
          !result ||
          Number(result.code) !== 200 ||
          Number(result.status) !== 1 ||
          !result.data
        ) {
          throw new Error(
            result && result.message
              ? result.message
              : '图片上传失败'
          );
        }

        const media = normalizeMedia(result.data);

        if (!media) {
          throw new Error('服务器返回的媒体信息不完整');
        }

        // 保存成功的媒体信息
        task.media = media;

        addMedia(media, task);

        updateStatus(task, '', 'success');

      } catch (error) {
        console.error(
          '[Moments] 图片上传失败：',
          task.file.name,
          error
        );

        updateStatus(
          task,
          error.message || '上传失败',
          'error'
        );

        addRetryButton(task);
      }
    }

    /**
     * 添加到上传队列
     */
    function enqueue(file, existingTask) {
      const task = existingTask || createFileItem(file);

      queue.push(task);
    }

    /**
     * 处理上传队列
     *
     * 一次只上传一张，按顺序执行。
     */
    async function processQueue() {
      if (uploading) {
        return;
      }

      uploading = true;

      try {
        while (queue.length > 0) {
          const task = queue.shift();

          await uploadFile(task);
        }
      } finally {
        uploading = false;
      }
    }

    /**
     * 批量添加文件
     */
    function addFiles(files) {
      if (!files || files.length === 0) {
        return;
      }

      Array.from(files).forEach(function (file) {
        enqueue(file);
      });

      processQueue();
    }

    /**
     * 选择文件
     */
    uploadButton.on('click', function (event) {
      event.preventDefault();
      fileInput[0].click();
    });

    fileInput.on('change', function () {
      addFiles(this.files);

      // 允许再次选择相同文件
      this.value = '';
    });

    /**
     * 拖放上传
     */
    uploadArea.on('dragenter dragover', function (event) {
      event.preventDefault();
      event.stopPropagation();

      uploadPanel.addClass('drag');
    });

    uploadArea.on('dragleave', function (event) {
      event.preventDefault();
      event.stopPropagation();

      if (
        event.relatedTarget &&
        uploadArea[0].contains(event.relatedTarget)
      ) {
        return;
      }

      uploadPanel.removeClass('drag');
    });

    uploadArea.on('drop', function (event) {
      event.preventDefault();
      event.stopPropagation();

      uploadPanel.removeClass('drag');

      const originalEvent = event.originalEvent;
      const files = originalEvent.dataTransfer
        ? originalEvent.dataTransfer.files
        : [];

      addFiles(files);
    });

    /**
     * 防止文件拖到其他区域时被浏览器直接打开
     */
    $(document).on('dragover drop', function (event) {
      if (!uploadPanel[0].contains(event.target)) {
        event.preventDefault();
      }
    });

    /**
     * 自动跟踪当前获得焦点的编辑器
     */
    $(document).on('focusin', 'textarea[name="content"]', function () {
      if (
        activeTextarea === this &&
        activeForm &&
        activeForm[0] === getForm(this)[0]
      ) {
        return;
      }

      // 动态编辑表单必须显式调用 activate(textarea, mid)，
      // 避免仅凭焦点切换时丢失动态 ID。
      if (!activeTextarea) {
        activate(this, 0);
      }
    });

    /**
     * 提交前同步媒体 ID
     */
    $(document).on('submit', 'form', function (event) {
      if (!activeForm || activeForm[0] !== this) {
        return;
      }

      if (loadingMedia) {
        event.preventDefault();
        alert('正在加载动态附件，请稍后再保存');
        return false;
      }

      syncMediaIds();
    });

    /**
     * 对外提供编辑器激活和同步接口
     */
    window.MomentsUpload = {
      activate: activate,
      sync: syncMediaIds,
      getMedia: function () {
        return uploadedMedia.slice();
      },
      isLoading: function () {
        return loadingMedia;
      }
    };

    // 初始化新建动态编辑器
    const initialTextarea = $('textarea[name="content"]').first();

    if (initialTextarea.length) {
      activate(initialTextarea[0], 0);
    }
  });
})(jQuery);
