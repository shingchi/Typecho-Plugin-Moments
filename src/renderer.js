import {
  generateNeteaseMusicBox,
  generateBilibiliVideoBox,
  generateDoubanCard,
} from './helper.js';

/**
 * Moments Renderer
 *
 * 负责页面 DOM 和 Markdown 内容渲染。
 */
export default class MomentRenderer {
  constructor({
    momentsContainer,
    loadMoreContainer,
    currentTagContainer,
    config = {},
  }) {
    this.momentsContainer = momentsContainer;
    this.loadMoreContainer = loadMoreContainer;
    this.currentTagContainer = currentTagContainer;
    this.config = config;

    // Markdown 解析缓存
    this.markdownCache = new Map();
    this.maxMarkdownCacheSize = 100;

    // Marked 实例及初始化状态
    this.marked = null;
    this.markedPromise = null;
  }

  /**
   * 初始化 Marked
   *
   * 动态导入 Marked，使其由构建工具拆分为独立文件。
   *
   * @returns {Promise<void>}
   */
  async init() {
    if (this.marked) {
      return;
    }

    if (!this.markedPromise) {
      this.markedPromise = import('marked')
        .then(({ marked }) => {
          this.marked = marked;
          this.initMarkedRenderer();
        })
        .catch((error) => {
          this.markedPromise = null;
          throw error;
        });
    }

    return this.markedPromise;
  }

  /**
   * 初始化 Marked Renderer
   */
  initMarkedRenderer() {
    const renderer = new this.marked.Renderer();
    const config = this.config;

    renderer.link = function (token) {
      // 网易云音乐
      if (
        token.href.includes('music.163.com') &&
        token.href.includes('id=')
      ) {
        const matchs = token.href.match(/(song|program)\?id=(\d+)/);

        if (matchs && matchs[1] && matchs[2]) {
          const type = matchs[1] === 'program' ? 3 : 2;

          return generateNeteaseMusicBox(
            type,
            matchs[2],
            config
          );
        }
      }

      // Bilibili 视频
      if (token.href.includes('bilibili.com/video/')) {
        const matchs = token.href.match(
          /\/video\/((?:av[\d]{1,10})|(?:BV[\w]{10}))/
        );

        if (matchs && matchs[1]) {
          return generateBilibiliVideoBox(matchs[1]);
        }
      }

      // 豆瓣卡片
      if (token.href.includes('douban.com')) {
        const matchs = token.href.match(
          /https?:\/\/(book|music|movie)\.douban\.com\/subject\/(\d+)\/?/
        );

        if (matchs && matchs[1] && matchs[2]) {
          const metadata = token.text.split('|');

          const defaultProxy = 'https://douban-proxy.deno.dev/?url=';
          const doubanProxy = config.doubanProxy ?? defaultProxy;

          const info = {
            id: matchs[2],
            type: matchs[1],
            title: metadata[0],
            author: metadata[4],
            rating: metadata[1],
            desc: metadata[2],
            cover: metadata[3]
              ? `${doubanProxy}${metadata[3]}`
              : `${doubanProxy}https://img3.doubanio.com/view/subject/s/public/s${matchs[2]}.jpg`,
            url: token.href,
          };

          return generateDoubanCard(info);
        }
      }

      // 让 Marked 链接解析逻辑支持图片链接嵌套
      const inner = token.tokens
        ? this.parser.parseInline(token.tokens)
        : token.text;

      return `<a href="${token.href}" target="_blank" rel="noopener noreferrer">${inner}</a>`;
    };

    this.marked.use({ renderer });
  }

  /**
   * 解析 Markdown
   *
   * 使用缓存避免重复解析相同内容。
   *
   * @param {string} content Markdown 内容
   * @returns {string} HTML 内容
   */
  parseMarkdown(content) {
    if (!this.marked) {
      throw new Error('Marked 尚未初始化');
    }

    const markdown = content || '';

    // 命中缓存时直接返回
    if (this.markdownCache.has(markdown)) {
      return this.markdownCache.get(markdown);
    }

    const html = this.marked.parse(markdown);

    // 缓存达到上限时，移除最早加入的内容
    if (this.markdownCache.size >= this.maxMarkdownCacheSize) {
      const firstKey = this.markdownCache.keys().next().value;

      this.markdownCache.delete(firstKey);
    }

    this.markdownCache.set(markdown, html);

    return html;
  }

  /**
   * 渲染动态列表
   *
   * @param {Array} moments 动态数据
   * @param {boolean} append 是否追加
   */
  renderMoments(moments, append = false) {
    if (!append) {
      this.momentsContainer.innerHTML = '';
    }

    const fragment = document.createDocumentFragment();

    moments.forEach((moment) => {
      fragment.appendChild(this.createMomentElement(moment));
    });

    this.momentsContainer.appendChild(fragment);
  }

  /**
   * 创建单条动态
   */
  createMomentElement(moment) {
    const element = document.createElement('div');
    element.className = 'moment-item';

    const card = document.createElement('div');
    card.className = 'moment-card';

    const content = document.createElement('div');
    content.className = 'moment-content';

    content.innerHTML = this.parseMarkdown(moment.content || '');

    card.appendChild(content);

    const meta = document.createElement('div');
    meta.className = 'moment-meta';

    const time = document.createElement('span');
    time.className = 'moment-time';
    time.textContent = moment.dateWord || '';

    meta.appendChild(time);

    element.appendChild(card);
    element.appendChild(meta);

    return element;
  }

  /**
   * 显示首次加载状态
   */
  showInitialLoading() {
    this.momentsContainer.innerHTML = `
      <div class="loading-spinner">...</div>
    `;

    this.loadMoreContainer.innerHTML = '';
  }

  /**
   * 显示空状态
   */
  showEmptyState() {
    this.momentsContainer.innerHTML = `
      <div class="no-more">
        <p>没有找到相关动态</p>
      </div>
    `;

    this.loadMoreContainer.innerHTML = '';
  }

  /**
   * 显示加载失败
   *
   * @param {number} page 失败页码
   */
  showError(page) {
    if (page === 1) {
      this.momentsContainer.innerHTML = `
        <div class="error-message">
          <p>加载动态失败，请稍后再试</p>
          <button
            type="button"
            class="load-more-btn"
            data-action="retry"
            data-page="1"
          >
            重新加载
          </button>
        </div>
      `;

      this.loadMoreContainer.innerHTML = '';
      return;
    }

    this.loadMoreContainer.innerHTML = `
      <button
        type="button"
        class="load-more-btn"
        data-action="retry"
        data-page="${page}"
      >
        加载失败，点击重试
      </button>
    `;
  }

  /**
   * 更新加载更多按钮
   */
  updateLoadMore(currentPage, totalPages) {
    if (currentPage >= totalPages) {
      this.loadMoreContainer.innerHTML = '';
      return;
    }

    this.loadMoreContainer.innerHTML = `
      <button
        type="button"
        class="load-more-btn"
        data-action="load-more"
      >
        加载更多 (${currentPage}/${totalPages})
      </button>
    `;
  }

  /**
   * 显示加载更多中的状态
   */
  showLoadingMore() {
    const button = this.loadMoreContainer.querySelector(
      'button[data-action]'
    );

    if (!button) {
      return;
    }

    button.disabled = true;
    button.textContent = '努力加载中...';
  }

  /**
   * 更新当前话题
   */
  updateCurrentTag(tag) {
    this.currentTagContainer.innerHTML = '';

    if (!tag) {
      return;
    }

    const label = document.createElement('div');
    label.className = 'tag-label';
    label.textContent = '当前话题:';

    const tagPill = document.createElement('div');
    tagPill.className = 'tag-pill';

    tagPill.appendChild(document.createTextNode(tag));

    const clearButton = document.createElement('span');
    clearButton.className = 'close';
    clearButton.dataset.action = 'clear-tag';
    clearButton.textContent = '×';

    tagPill.appendChild(clearButton);

    this.currentTagContainer.appendChild(label);
    this.currentTagContainer.appendChild(tagPill);
  }
}
