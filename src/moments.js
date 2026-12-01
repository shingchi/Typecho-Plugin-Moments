
import './moments.css';
import { marked } from 'marked';

import {
  generateNeteaseMusicBox,
  generateBilibiliVideoBox,
  generateDoubanCard,
} from './helper.js';

export default class MomentsApp {
  constructor(domId = '#moments', pageSize = 10, config = {}) {
    this.config = config;
    this.pageSize = pageSize;

    this.state = {
      currentPage: 1,
      totalPages: 1,
      currentTag: null,
      isLoading: false,
      loadingPage: null,
    };

    // 用于防止旧请求覆盖新请求
    this.requestId = 0;
    this.abortController = null;

    const urlParams = new URLSearchParams(window.location.search);
    this.state.currentTag = urlParams.get('topic');

    this.appContainer = document.querySelector(domId);

    if (!this.appContainer) {
      throw new Error(`Moments 容器不存在: ${domId}`);
    }

    this.createBaseStructure();
    this.bindEvents();
    this.initMarkedRenderer();
  }

  /**
   * 创建页面基础结构
   */
  createBaseStructure() {
    const currentTagContainer = document.createElement('div');
    currentTagContainer.id = 'current-tag';
    currentTagContainer.className = 'current-tag';

    const momentsContainer = document.createElement('div');
    momentsContainer.id = 'moment-list';
    momentsContainer.className = 'moment-list';

    momentsContainer.innerHTML = `
      <div class="loading-spinner">...</div>
    `;

    const loadMoreContainer = document.createElement('div');
    loadMoreContainer.id = 'load-more';
    loadMoreContainer.className = 'load-more';

    loadMoreContainer.innerHTML = `
      <button
        type="button"
        class="load-more-btn"
        data-action="load-more"
        disabled
      >
        正在加载...
      </button>
    `;

    this.appContainer.appendChild(currentTagContainer);
    this.appContainer.appendChild(momentsContainer);
    this.appContainer.appendChild(loadMoreContainer);

    this.currentTagContainer = currentTagContainer;
    this.momentsContainer = momentsContainer;
    this.loadMoreContainer = loadMoreContainer;
  }

  /**
   * 初始化
   */
  init() {
    this.fetchMoments(1);
  }

  /**
   * 绑定事件
   *
   * 使用事件委托，避免按钮重新创建后事件丢失。
   */
  bindEvents() {
    // 加载更多、加载失败重试
    this.loadMoreContainer.addEventListener('click', (event) => {
      const button = event.target.closest('button[data-action]');

      if (!button || !this.loadMoreContainer.contains(button)) {
        return;
      }

      const action = button.dataset.action;

      if (action === 'load-more') {
        this.loadMore();
      } else if (action === 'retry') {
        const page = Number(button.dataset.page) || 1;
        this.fetchMoments(page);
      }
    });

    // 动态列表事件
    this.momentsContainer.addEventListener('click', (event) => {
      // 话题标签
      const hashtag = event.target.closest('.hashtag');

      if (hashtag && this.momentsContainer.contains(hashtag)) {
        event.preventDefault();

        const tag = hashtag.dataset.tag;

        if (tag) {
          this.filterByTag(tag);
        }

        return;
      }

      // 首次加载失败后的重试
      const retryButton = event.target.closest(
        'button[data-action="retry"]'
      );

      if (retryButton && this.momentsContainer.contains(retryButton)) {
        const page = Number(retryButton.dataset.page) || 1;
        this.fetchMoments(page);
      }
    });

    // 清除话题筛选
    this.currentTagContainer.addEventListener('click', (event) => {
      const clearButton = event.target.closest('[data-action="clear-tag"]');

      if (clearButton) {
        this.clearTagFilter();
      }
    });
  }

  /**
   * 加载下一页
   */
  loadMore() {
    if (this.state.isLoading) {
      return;
    }

    if (this.state.currentPage >= this.state.totalPages) {
      return;
    }

    this.fetchMoments(this.state.currentPage + 1);
  }

  /**
   * 根据话题筛选动态
   */
  filterByTag(tag) {
    if (!tag || tag === this.state.currentTag) {
      return;
    }

    const url = new URL(window.location.href);

    url.searchParams.set('topic', tag);

    window.history.replaceState(null, '', url.toString());

    this.state.currentTag = tag;
    this.state.currentPage = 1;

    this.fetchMoments(1);

    window.scrollTo({
      top: 0,
      behavior: 'smooth',
    });
  }

  /**
   * 清除话题筛选
   */
  clearTagFilter() {
    if (!this.state.currentTag) {
      return;
    }

    const url = new URL(window.location.href);

    url.searchParams.delete('topic');

    window.history.replaceState(null, '', url.toString());

    this.state.currentTag = null;
    this.state.currentPage = 1;

    this.fetchMoments(1);

    window.scrollTo({
      top: 0,
      behavior: 'smooth',
    });
  }

  /**
   * 请求动态列表
   *
   * @param {number} page 请求页码
   */
  async fetchMoments(page = 1) {
    if (this.state.isLoading) {
      // 允许新的第一页请求替换正在进行的请求，
      // 但不允许重复触发同一个请求。
      if (page !== 1) {
        return;
      }
    }

    // 取消之前尚未完成的请求
    if (this.abortController) {
      this.abortController.abort();
    }

    const controller = new AbortController();
    this.abortController = controller;

    // 每次请求使用新的编号
    const requestId = ++this.requestId;

    this.state.isLoading = true;
    this.state.loadingPage = page;

    this.updateLoadingState();

    try {
      const params = new URLSearchParams({
        pageSize: String(this.pageSize),
        page: String(page),
      });

      if (this.state.currentTag) {
        params.set('topic', this.state.currentTag);
      }

      const response = await fetch(
        `/api/moments?${params.toString()}`,
        {
          signal: controller.signal,
        }
      );

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }

      const ret = await response.json();

      if (!ret || !ret.data || !ret.data.pagination) {
        throw new Error('动态接口返回的数据格式不正确');
      }

      // 如果当前请求已经过期，不再更新页面
      if (requestId !== this.requestId) {
        return;
      }

      const pagination = ret.data.pagination;
      const data = Array.isArray(ret.data.moments)
        ? ret.data.moments
        : [];

      const totalPages = Math.max(
        1,
        Number(pagination.pages) || 1
      );

      // 请求成功后才更新分页状态
      this.state.currentPage = page;
      this.state.totalPages = totalPages;

      // 第一页：清空旧动态
      if (page === 1) {
        this.momentsContainer.innerHTML = '';
      }

      // 没有找到动态
      if (data.length === 0) {
        if (page === 1) {
          this.showEmptyState();
        }

        this.updateCurrentTagDisplay();
        this.updateLoadMoreState();

        return;
      }

      // 渲染动态
      const fragment = document.createDocumentFragment();

      data.forEach((moment) => {
        fragment.appendChild(this.createMomentElement(moment));
      });

      this.momentsContainer.appendChild(fragment);

      this.updateCurrentTagDisplay();
      this.updateLoadMoreState();

    } catch (error) {
      // 请求被主动取消，不显示错误
      if (error.name === 'AbortError') {
        return;
      }

      // 过期请求不处理错误
      if (requestId !== this.requestId) {
        return;
      }

      console.error('加载动态失败:', error);

      this.showLoadError(page);

    } finally {
      // 只有当前请求可以修改加载状态
      if (requestId === this.requestId) {
        this.state.isLoading = false;
        this.state.loadingPage = null;
        this.abortController = null;

        this.updateLoadingState();
      }
    }
  }

  /**
   * 创建动态元素
   */
  createMomentElement(moment) {
    const element = document.createElement('div');

    element.className = 'moment-item';

    const card = document.createElement('div');
    card.className = 'moment-card';

    const content = document.createElement('div');
    content.className = 'moment-content';

    // 保留现有 Marked Markdown 解析行为
    content.innerHTML = marked.parse(moment.content || '');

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
   * 显示空状态
   */
  showEmptyState() {
    this.momentsContainer.innerHTML = `
      <div class="no-more">
        <p>没有找到相关动态</p>
      </div>
    `;
  }

  /**
   * 显示加载失败状态
   */
  showLoadError(page) {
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

    // 加载更多失败，不清除已经加载的动态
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
   * 更新加载状态
   */
  updateLoadingState() {
    const button = this.loadMoreContainer.querySelector(
      'button[data-action]'
    );

    if (!button) {
      return;
    }

    if (this.state.isLoading) {
      button.disabled = true;
      button.textContent = '努力加载中...';
    }
  }

  /**
   * 更新加载更多按钮
   */
  updateLoadMoreState() {
    if (this.state.currentPage >= this.state.totalPages) {
      this.loadMoreContainer.innerHTML = '';
      return;
    }

    this.loadMoreContainer.innerHTML = `
      <button
        type="button"
        class="load-more-btn"
        data-action="load-more"
      >
        加载更多 (${this.state.currentPage}/${this.state.totalPages})
      </button>
    `;
  }

  /**
   * 重置加载更多按钮
   */
  resetLoadMoreContainer() {
    this.updateLoadMoreState();
  }

  /**
   * 更新当前话题显示
   */
  updateCurrentTagDisplay() {
    this.currentTagContainer.innerHTML = '';

    if (!this.state.currentTag) {
      return;
    }

    const label = document.createElement('div');
    label.className = 'tag-label';
    label.textContent = '当前话题:';

    const tagPill = document.createElement('div');
    tagPill.className = 'tag-pill';

    const tagText = document.createTextNode(this.state.currentTag);

    const clearButton = document.createElement('span');
    clearButton.className = 'close';
    clearButton.dataset.action = 'clear-tag';
    clearButton.textContent = '×';

    tagPill.appendChild(tagText);
    tagPill.appendChild(clearButton);

    this.currentTagContainer.appendChild(label);
    this.currentTagContainer.appendChild(tagPill);
  }

  /**
   * 初始化 Marked Renderer
   */
  initMarkedRenderer() {
    const renderer = new marked.Renderer();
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

      // 保留已经验证正常的 Marked 链接解析逻辑
      const inner = token.tokens
        ? this.parser.parseInline(token.tokens)
        : token.text;

      return `<a href="${token.href}" target="_blank" rel="noopener noreferrer">${inner}</a>`;
    };

    marked.use({ renderer });
  }
}
